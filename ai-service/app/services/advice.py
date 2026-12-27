"""Diagnóstico financiero determinista que sustenta los consejos del chat.

Todo se calcula en Python con Decimal; el modelo solo lo redacta. Definiciones (iguales
a las de la app, ver useUser.ts):
- free_money = cuentas líquidas − total en cajas (el dinero de las cajas ya está dentro
  del saldo de las cuentas).
- debt = saldo (valor absoluto) de cuentas de crédito/préstamo + deuda declarada.
- monthly_surplus = ingreso mensual − gasto mensual promedio.
- emergency_months = cuentas líquidas / gasto mensual promedio.
"""

from __future__ import annotations

from dataclasses import dataclass
from decimal import ROUND_HALF_UP, Decimal

from app.schemas.context import FinancialContext
from app.services.purchase.metrics import INACTIVE_STATUSES, NON_LIQUID_ACCOUNT_TYPES

CENT = Decimal("0.01")
TENTH = Decimal("0.1")
DEBT_ACCOUNT_TYPES = NON_LIQUID_ACCOUNT_TYPES - {"investment"}

EMERGENCY_MONTHS_TARGET = Decimal(3)
HIGH_WITHDRAWALS_INCOME_SHARE = Decimal("0.3")

YEARLY_CYCLES = frozenset({"yearly", "annual", "anual"})


@dataclass(frozen=True)
class FinancialAnalysis:
    liquid_balance: Decimal | None
    funds_total: Decimal
    free_money: Decimal | None
    debt: Decimal
    monthly_income: Decimal | None
    monthly_expenses: Decimal | None
    monthly_surplus: Decimal | None
    monthly_subscriptions: Decimal
    withdrawals: Decimal | None
    emergency_months: Decimal | None
    emergency_target: Decimal | None
    signals: tuple[str, ...]
    priority: str
    missing: tuple[str, ...]


def _q(value: Decimal) -> Decimal:
    return value.quantize(CENT, rounding=ROUND_HALF_UP)


def analyze(ctx: FinancialContext) -> FinancialAnalysis:
    liquid_accounts = [a for a in ctx.accounts if (a.type or "").lower() not in NON_LIQUID_ACCOUNT_TYPES]
    liquid = _q(sum((a.balance for a in liquid_accounts), Decimal(0))) if liquid_accounts else None
    funds_total = _q(sum((f.balance for f in ctx.funds), Decimal(0)))
    free = _q(liquid - funds_total) if liquid is not None else None

    debt = sum(
        (abs(a.balance) for a in ctx.accounts if (a.type or "").lower() in DEBT_ACCOUNT_TYPES), Decimal(0)
    )
    debt = _q(debt + (ctx.declared_debt or Decimal(0)))

    income = ctx.monthly_income if ctx.monthly_income and ctx.monthly_income > 0 else None
    expenses = ctx.average_month_expenses
    if expenses is None:
        expenses = ctx.month_expenses
    if expenses is not None and expenses <= 0:
        expenses = None  # sin gastos registrados no se puede afirmar que no gasta
    surplus = _q(income - expenses) if income is not None and expenses is not None else None

    subscriptions = Decimal(0)
    for s in ctx.subscriptions:
        if (s.status or "").lower() in INACTIVE_STATUSES:
            continue
        yearly = (s.billing_cycle or "").lower() in YEARLY_CYCLES
        subscriptions += s.amount / 12 if yearly else s.amount

    months = (liquid / expenses).quantize(TENTH, rounding=ROUND_HALF_UP) if liquid is not None and expenses else None
    target = _q(expenses * EMERGENCY_MONTHS_TARGET) if expenses else None
    withdrawals = _q(ctx.withdrawals_30d) if ctx.withdrawals_30d else None

    signals: list[str] = []
    if free is not None and free < 0:
        signals.append("overcommitted")
    if surplus is not None and surplus < 0:
        signals.append("spending_over_income")
    if debt > 0:
        signals.append("has_debt")
    if withdrawals and income and withdrawals > income * HIGH_WITHDRAWALS_INCOME_SHARE:
        signals.append("high_withdrawals")
    if months is not None and months < EMERGENCY_MONTHS_TARGET:
        signals.append("low_emergency_fund")

    missing = tuple(
        key
        for key, value in (("monthly_income", income), ("accounts", liquid), ("expenses", expenses))
        if value is None
    )

    # Orden fijo de prioridades: equilibrar el mes -> deuda -> emergencia -> invertir.
    if "spending_over_income" in signals or "overcommitted" in signals:
        priority = "balance"
    elif "has_debt" in signals:
        priority = "debt"
    elif missing:
        priority = "missing"
    elif "low_emergency_fund" in signals:
        priority = "emergency"
    else:
        priority = "ready"

    return FinancialAnalysis(
        liquid_balance=liquid,
        funds_total=funds_total,
        free_money=free,
        debt=debt,
        monthly_income=_q(income) if income else None,
        monthly_expenses=_q(expenses) if expenses else None,
        monthly_surplus=surplus,
        monthly_subscriptions=_q(subscriptions),
        withdrawals=withdrawals,
        emergency_months=months,
        emergency_target=target,
        signals=tuple(signals),
        priority=priority,
        missing=missing,
    )
