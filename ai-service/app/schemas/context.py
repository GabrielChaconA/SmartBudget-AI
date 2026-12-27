"""Contexto financiero que arma Laravel (FinancialContextBuilder, SBI-10) y envía
en cada petición. El servicio no consulta la base de datos.

Los montos aceptan número o string ("18217.65", como los devuelve PostgreSQL) y se
manejan como Decimal. Se permiten campos extra para no romper si SBI-10 agrega datos.
"""

import re
from datetime import date, datetime
from decimal import Decimal
from typing import Annotated, Literal

from pydantic import BaseModel, BeforeValidator, ConfigDict, Field, PlainSerializer

Language = Literal["es", "en"]

MAX_LABEL_LENGTH = 120


def clean_label(value: object) -> object:
    """Texto escrito por el usuario (cajas, movimientos...): una sola línea, sin marcas y corto,
    para que no pueda hacerse pasar por secciones o instrucciones del prompt."""
    if not isinstance(value, str):
        return value
    value = "".join(ch if ch.isprintable() else " " for ch in value)
    value = re.sub(r"[`#<>{}\[\]|*]+", " ", value)
    return re.sub(r"\s+", " ", value).strip()[:MAX_LABEL_LENGTH]


Label = Annotated[str, BeforeValidator(clean_label)]

Money = Annotated[Decimal, PlainSerializer(float, return_type=float, when_used="json")]


class _Item(BaseModel):
    model_config = ConfigDict(extra="allow")


class Account(_Item):
    name: Label
    type: Label | None = Field(None, examples=["bank", "cash", "credit"])
    balance: Money
    currency: Label | None = None


class Fund(_Item):
    name: Label
    balance: Money
    categories: list[Label] = Field(default_factory=list)


class Subscription(_Item):
    name: Label
    amount: Money
    billing_cycle: Label | None = Field(None, examples=["monthly", "yearly"])
    next_billing_date: date | None = None
    status: Label | None = None


class Budget(_Item):
    category: Label
    amount: Money = Field(description="Límite del mes")
    spent: Money | None = Field(None, description="Gastado en el mes")


class Goal(_Item):
    name: Label
    target_amount: Money
    current_amount: Money = Decimal("0")
    deadline: date | None = None
    status: Label | None = "active"


class Investment(_Item):
    symbol: Label
    type: Label | None = None
    quantity: Decimal
    average_price: Money
    current_price: Money | None = None
    currency: Label | None = None


class Transaction(_Item):
    date: datetime | date
    type: Label = Field(examples=["income", "expense"])
    amount: Money
    category: Label | None = None
    description: Label | None = None


class FundMovement(_Item):
    """Depósitos y retiros de cajas (historial de notificaciones de la app)."""

    date: datetime | date
    type: Literal["deposit", "withdrawal"]
    amount: Money
    fund: Label | None = None


class FinancialContext(_Item):
    as_of: date | None = Field(None, description="Fecha de referencia; por defecto, hoy")
    currency: Label = "MXN"
    monthly_income: Money | None = None
    payday: int | None = Field(None, ge=1, le=31, description="Día del mes en que cobra")
    month_income: Money | None = None
    month_expenses: Money | None = None
    average_month_expenses: Money | None = Field(None, description="Promedio de los últimos meses con gastos")
    declared_debt: Money | None = Field(None, ge=0, description="Deuda pendiente que declaró el usuario")
    withdrawals_30d: Money | None = Field(None, ge=0, description="Retiros de dinero libre y de cajas, 30 días")
    accounts: list[Account] = Field(default_factory=list)
    funds: list[Fund] = Field(default_factory=list)
    subscriptions: list[Subscription] = Field(default_factory=list)
    budgets: list[Budget] = Field(default_factory=list)
    goals: list[Goal] = Field(default_factory=list)
    investments: list[Investment] = Field(default_factory=list)
    recent_transactions: list[Transaction] = Field(default_factory=list)
    fund_movements: list[FundMovement] = Field(default_factory=list)

    def is_empty(self) -> bool:
        """True si no hay ningún dato financiero con el que responder."""
        has_income = bool(self.monthly_income) or bool(self.month_income) or bool(self.declared_debt)
        lists = (
            self.accounts, self.funds, self.subscriptions, self.budgets,
            self.goals, self.investments, self.recent_transactions,
        )
        return not has_income and not any(lists) and not self.month_expenses

    def for_prompt(self) -> dict:
        return self.model_dump(mode="json")
