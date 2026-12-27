"""Casos de uso de chat e insights. Sin estado y sin acceso a base de datos:
todo llega en la petición (contexto armado por Laravel)."""

from __future__ import annotations

import logging
from dataclasses import asdict, dataclass
from decimal import Decimal
from typing import Any

from app.config import Settings
from app.schemas.common import Usage
from app.schemas.market import MarketData
from app.schemas.inference import (
    ChatModelOutput,
    ChatRequest,
    ChatResponse,
    InsightsModelOutput,
    InsightsRequest,
    InsightsResponse,
)
from app.services.advice import FinancialAnalysis, analyze
from app.services.exceptions import InvalidModelOutput, ModelTimeout
from app.services.guards import (
    asked_kinds,
    asks_history,
    asks_investment_result,
    asks_opinion,
    asks_today,
    asks_what_to_buy,
    mentions_investing,
    mentions_portfolio,
    result_ranking,
    violations,
    without_unit_counts,
)
from app.services.market_reply import data_lines
from app.services.ollama_client import OllamaClient
from app.services.prompt_loader import PromptRegistry, money
from app.services.purchase.amounts import detect_purchase_intent
from app.services.purchase.service import evaluate_purchase

logger = logging.getLogger("app.chat")

# Respuesta del modelo + un reintento si no pasa los filtros de guards.py.
REPLY_ATTEMPTS = 2


def _advice_values(a: FinancialAnalysis, currency: str) -> dict[str, str]:
    return {
        "debt": money(a.debt, currency),
        "income": money(a.monthly_income, currency),
        "expenses": money(a.monthly_expenses, currency),
        "withdrawals": money(a.withdrawals, currency),
        "months": str(a.emergency_months) if a.emergency_months is not None else "—",
        "target": money(a.emergency_target, currency),
    }


def _signal_lines(a: FinancialAnalysis, currency: str, prompts: PromptRegistry, language: str) -> list[str]:
    values = _advice_values(a, currency)
    return [prompts.text("chat", language, f"advice.signals.{s}", **values) for s in a.signals]


def _priority_line(a: FinancialAnalysis, prompts: PromptRegistry, language: str) -> str:
    missing = ", ".join(prompts.text("chat", language, f"advice.missing.{key}") for key in a.missing)
    return prompts.text("chat", language, f"advice.priority.{a.priority}", missing=missing)


def _template_advice(a: FinancialAnalysis, currency: str, prompts: PromptRegistry, language: str) -> str:
    """Consejo sin modelo: hallazgos calculados + prioridad + aviso."""
    return " ".join(
        [
            *_signal_lines(a, currency, prompts, language),
            _priority_line(a, prompts, language),
            prompts.text("chat", language, "advice.disclaimer"),
        ]
    )


def _investments_with_result(context: dict[str, Any], req: ChatRequest) -> list[dict[str, Any]]:
    """Agrega ganancia/pérdida calculada a las inversiones con precio actual."""
    rows = []
    for item, inv in zip(context["investments"], req.context.investments, strict=True):
        pnl = pnl_pct = None
        if inv.current_price is not None:
            pnl = (inv.current_price - inv.average_price) * inv.quantity
            if inv.average_price > 0:
                pnl_pct = (inv.current_price - inv.average_price) / inv.average_price * 100
        rows.append({**item, "pnl": pnl, "pnl_pct": pnl_pct})
    return rows


@dataclass(frozen=True)
class _Result:
    symbol: str
    currency: str
    pnl: Decimal
    pct: Decimal | None
    day_pct: Decimal | None
    average: Decimal
    current: Decimal


RANKING_ITEMS = 3


def _results(req: ChatRequest, market: MarketData | None) -> list[_Result]:
    """Inversiones con precio actual: las mencionadas, o las del tipo por el que pregunta."""
    named = {q.symbol.upper() for q in market.quotes} if market else set()
    kinds = asked_kinds(req.message)
    priced = [
        inv for inv in req.context.investments
        if inv.current_price is not None and (not named or inv.symbol.upper() in named)
    ]
    of_kind = [inv for inv in priced if (inv.type or "").lower() in kinds]
    return [
        _Result(
            symbol=inv.symbol.upper(),
            currency=inv.currency or req.context.currency,
            pnl=(inv.current_price - inv.average_price) * inv.quantity,
            pct=(inv.current_price - inv.average_price) / inv.average_price * 100 if inv.average_price > 0 else None,
            day_pct=inv.day_change_pct,
            average=inv.average_price,
            current=inv.current_price,
        )
        for inv in of_kind or priced
    ]


def _result_lines(req: ChatRequest, prompts: PromptRegistry, market: MarketData | None) -> list[str]:
    """Ganancia o pérdida calculada; ordenada si pregunta cuál subió o bajó más."""

    def text(key: str, **values: str) -> str:
        return prompts.text("chat", req.language, f"results.{key}", **values)

    results = _results(req, market)
    ranking = result_ranking(req.message)
    header: list[str] = []
    if ranking and len(results) > 1:
        today = asks_today(req.message)
        ranked = [(r.day_pct if today else r.pct, r) for r in results]
        ranked = [(value, r) for value, r in ranked if value is not None]
        ranked.sort(key=lambda item: item[0], reverse=ranking == "best")
        if ranked:
            value, first = ranked[0]
            period = text("period_today" if today else "period_total")
            direction = "up" if value >= 0 else "down"
            header = [text(f"{ranking}_{direction}", symbol=first.symbol, pct=f"{abs(value):.1f}%", period=period)]
            results = [r for _, r in ranked[:RANKING_ITEMS]]
    elif len(results) > 1:
        totals: dict[str, Decimal] = {}
        for r in results:
            totals[r.currency] = totals.get(r.currency, Decimal(0)) + r.pnl
        header = [
            text(f"total_{'loss' if total < 0 else 'gain'}", amount=money(abs(total), cur), currency=cur)
            for cur, total in totals.items()
        ]

    lines = []
    for r in results:
        line = text(
            "loss" if r.pnl < 0 else "gain",
            symbol=r.symbol, amount=money(abs(r.pnl), r.currency),
            pct=f"{abs(r.pct):.1f}%" if r.pct is not None else "—",
            average=money(r.average, r.currency), current=money(r.current, r.currency),
        )
        if r.day_pct is not None:
            line += " " + text("day", pct=f"{r.day_pct:+.1f}%")
        lines.append(line)
    return header + lines


# Un solo activo con más de la mitad de lo invertido se señala como concentración.
HIGH_CONCENTRATION = Decimal("0.5")


def _buy_lines(req: ChatRequest, a: FinancialAnalysis, prompts: PromptRegistry) -> list[str]:
    """"¿Qué compro?": capacidad y concentración del portafolio, sin elegir un activo."""
    lang, currency = req.language, req.context.currency

    def text(key: str, **values: str) -> str:
        return prompts.text("chat", lang, f"buy.{key}", **values)

    lines = [text("intro")]
    if a.free_money is not None:
        lines.append(text("free" if a.free_money > 0 else "no_free", amount=money(a.free_money, currency)))
    lines += _signal_lines(a, currency, prompts, lang)

    # Lo comprado se compara dentro de cada moneda: aquí no hay tipo de cambio.
    cost: dict[str, dict[str, Decimal]] = {}
    etf_symbols: set[str] = set()
    for inv in req.context.investments:
        if (inv.type or "").lower() in ("etf", "etfs"):
            etf_symbols.add(inv.symbol.upper())  # un ETF ya reparte: no cuenta como depender de uno solo
        by_symbol = cost.setdefault(inv.currency or currency, {})
        symbol = inv.symbol.upper()
        by_symbol[symbol] = by_symbol.get(symbol, Decimal(0)) + inv.quantity * inv.average_price
    for cur, by_symbol in cost.items():
        total = sum(by_symbol.values(), Decimal(0))
        symbol, top = max(by_symbol.items(), key=lambda item: item[1])
        if symbol not in etf_symbols and len(by_symbol) > 1 and total > 0 and top / total > HIGH_CONCENTRATION:
            lines.append(text("concentrated", symbol=symbol, pct=f"{top / total * 100:.0f}%",
                              total=money(total, cur), currency=cur))
    return [*lines, _priority_line(a, prompts, lang), text("general"), prompts.text("chat", lang, "advice.disclaimer")]


HISTORY_MONTHS = 3
HISTORY_ITEMS = 5


def _history_lines(req: ChatRequest, prompts: PromptRegistry) -> list[str]:
    """Resumen por mes y últimos movimientos, tal como están registrados."""
    ctx = req.context

    def text(key: str, **values: str) -> str:
        return prompts.text("chat", req.language, f"history.{key}", **values)

    items = [
        (m.date.isoformat()[:10], text(m.type if m.type in ("income", "expense") else "other",
                                       amount=money(m.amount, ctx.currency)), m.description)
        for m in ctx.recent_transactions
    ] + [
        (m.date.isoformat()[:10], text(f"fund_{m.type}", amount=money(m.amount, ctx.currency)), m.fund)
        for m in ctx.fund_movements
    ]
    if not items and not ctx.monthly_history:
        return []

    lines = []
    for month in sorted(ctx.monthly_history, key=lambda m: m.month, reverse=True)[:HISTORY_MONTHS]:
        lines.append(text(
            "month", month=month.month,
            income=money(month.income, ctx.currency), expenses=money(month.expenses, ctx.currency),
            deposits=money(month.fund_deposits, ctx.currency), withdrawals=money(month.fund_withdrawals, ctx.currency),
        ))
    if not any(m.income for m in ctx.monthly_history) and not any(t.type == "income" for t in ctx.recent_transactions):
        lines.append(text("no_income"))
    if items:
        lines.append(text("recent"))
        # El orden por fecha es estable: dentro del mismo día se respeta el de Laravel.
        for day, label, detail in sorted(items, key=lambda i: i[0], reverse=True)[:HISTORY_ITEMS]:
            lines.append(f"{day}: {label}" + (f" ({detail})" if detail else ""))
    return lines


async def run_chat(
    req: ChatRequest,
    *,
    ollama: OllamaClient,
    prompts: PromptRegistry,
    settings: Settings,
    model: str,
) -> ChatResponse:
    lang = req.language
    currency = req.context.currency
    version = prompts.version("chat")
    market = req.market if req.market and req.market.has_data_request() else None
    market_lines = data_lines(market, prompts, lang) if market else []
    wants_opinion = market is not None and asks_opinion(req.message)

    def template_reply(parts: list[str], intent: str, status: str = "ok") -> ChatResponse:
        return ChatResponse(
            status=status,  # type: ignore[arg-type]
            reply="\n".join(parts),
            intent=intent,  # type: ignore[arg-type]
            reply_source="template",
            prompt_version=version,
            model=None,
        )

    analysis = analyze(req.context)
    # "2 acciones" o "0.5 BTC" son títulos, no un monto a pagar.
    payment = detect_purchase_intent(without_unit_counts(req.message))

    # "¿Puedo invertir 5,000?": capacidad calculada; nunca se evalúa el activo.
    if payment is not None and mentions_investing(req.message) and analysis.free_money is not None:
        after = analysis.free_money - payment.amount
        key = "invest_fits" if after >= 0 else "invest_exceeds"
        parts = market_lines + [
            prompts.text(
                "chat", lang, f"advice.{key}",
                amount=money(payment.amount, currency),
                free_after=money(after, currency),
                free_money=money(analysis.free_money, currency),
            ),
            *_signal_lines(analysis, currency, prompts, lang),
            _priority_line(analysis, prompts, lang),
            prompts.text("chat", lang, "invest_scope"),
        ]
        return template_reply(parts, "advice")

    # Precio de un activo o marcador: solo datos, sin modelo (no puede opinar).
    if market is not None and not market.personal:
        parts = [*market_lines]
        if wants_opinion:
            parts.append(prompts.text("chat", lang, "no_opinion"))
        return template_reply(parts, "market_data")

    # "¿Cuánto he perdido en mis acciones?": Laravel solo manda precio actual en estas preguntas.
    results = _result_lines(req, prompts, market)
    if payment is None and asks_investment_result(req.message):
        if results:
            if asks_opinion(req.message):
                results.append(prompts.text("chat", lang, "no_opinion"))
            return template_reply(results, "investments")
        if req.context.investments and mentions_portfolio(req.message):
            # Hay inversiones pero ningún precio: se dice, en lugar de dejar que el modelo improvise.
            return template_reply([prompts.text("chat", lang, "results.unavailable")], "investments")

    # "¿Qué me recomiendas comprar más?": sus números, sin elegir un activo.
    if payment is None and market is None and req.context.investments and asks_what_to_buy(req.message):
        return template_reply(_buy_lines(req, analysis, prompts), "advice")

    # "¿Cuáles son mis movimientos recientes?": se listan los registros, sin modelo.
    if payment is None and market is None and asks_history(req.message):
        if lines := _history_lines(req, prompts):
            return template_reply(lines, "general")

    # "Quiero pagar 8,000 de una TV" -> evaluación determinista del pago (IAL-05).
    if payment is not None and not mentions_investing(req.message):
        purchase = await evaluate_purchase(
            req.context, payment.amount, payment.description, lang,
            ollama=ollama, prompts=prompts, model=model,
        )
        # Un gasto puede caber en el mes y aun así competir con una deuda o con gastos excesivos.
        warnings = [
            line
            for signal, line in zip(analysis.signals, _signal_lines(analysis, currency, prompts, lang), strict=True)
            if signal in ("has_debt", "spending_over_income")
        ]
        return ChatResponse(
            status=purchase.status,
            reply=" ".join([purchase.message, *warnings]) if purchase.status == "ok" else purchase.message,
            intent="purchase_check",
            reply_source=purchase.message_source,
            prompt_version=purchase.prompt_version,
            model=purchase.model,
            usage=purchase.usage,
            purchase=purchase,
        )

    if req.context.is_empty():
        # No se llama al modelo: sin datos no hay respuesta que no sea inventada.
        return template_reply(
            [*market_lines, prompts.text("chat", lang, "insufficient_data")], "insufficient_data", "insufficient_data"
        )

    limit = settings.ai_max_history_messages
    history = [m.model_dump() for m in req.history][-limit:] if limit else []
    context = req.context.for_prompt()
    context["investments"] = _investments_with_result(context, req)
    context["market_lines"] = market_lines
    context["analysis"] = {
        **asdict(analysis),
        "signal_lines": _signal_lines(analysis, currency, prompts, lang),
        "priority_line": _priority_line(analysis, prompts, lang),
    }
    rendered = prompts.render("chat", lang, context=context, history=history, user_message=req.message)

    # Cifras válidas: las del contexto y las que escribió el usuario. Las del asistente en el
    # historial no cuentan, para que un error anterior no se dé por bueno.
    sources = [rendered.messages[0]["content"], req.message]
    sources += [m["content"] for m in history if m["role"] == "user"]
    assets = [i.symbol for i in req.context.investments]
    if market:
        assets += [name for q in market.quotes for name in (q.symbol, q.name)]

    messages = rendered.messages
    for attempt in range(1, REPLY_ATTEMPTS + 1):
        try:
            result = await ollama.chat_structured(
                messages, ChatModelOutput, schema=rendered.schema, model=model, task="chat"
            )
        except ModelTimeout:
            # Equipo lento o modelo recién cargado: mejor el análisis ya calculado que un error.
            return template_reply(
                [prompts.text("chat", lang, "slow_model"), *market_lines,
                 _template_advice(analysis, currency, prompts, lang)],
                "advice",
            )
        problems = violations(result.data.reply, sources, assets)
        if not problems:
            reply = result.data.reply
            if wants_opinion:
                reply += "\n" + prompts.text("chat", lang, "no_opinion")
            return ChatResponse(
                status="ok",
                reply=reply,
                intent=result.data.intent,
                prompt_version=rendered.version,
                model=result.model,
                usage=Usage.from_result(result),
            )
        logger.warning("chat.reply rejected attempt=%d reasons=%s", attempt, ",".join(problems))
        if result.duration_ms > settings.ollama_timeout_seconds * 1000 / 3:
            break  # un segundo intento podría exceder el timeout de Laravel
        messages = [*rendered.messages, {"role": "system", "content": prompts.text("chat", lang, "retry")}]

    return template_reply([*market_lines, _template_advice(analysis, currency, prompts, lang)], "advice")


async def run_insights(
    req: InsightsRequest,
    *,
    ollama: OllamaClient,
    prompts: PromptRegistry,
    model: str,
) -> InsightsResponse:
    version = prompts.version("insights")
    if req.context.is_empty():
        return InsightsResponse(
            status="insufficient_data",
            insights=[],
            reason=prompts.text("insights", req.language, "insufficient_data"),
            prompt_version=version,
        )

    rendered = prompts.render("insights", req.language, context=req.context.for_prompt())
    try:
        result = await ollama.chat_structured(
            rendered.messages, InsightsModelOutput, schema=rendered.schema, model=model, task="insights"
        )
    except InvalidModelOutput:
        # Nunca se devuelven insights sin validar: lista vacía con el motivo.
        return InsightsResponse(
            status="model_error",
            insights=[],
            reason=prompts.text("insights", req.language, "invalid_model_output"),
            prompt_version=version,
            model=model,
        )
    return InsightsResponse(
        status="ok",
        insights=result.data.insights,
        prompt_version=version,
        model=result.model,
        usage=Usage.from_result(result),
    )
