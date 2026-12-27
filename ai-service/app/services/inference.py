"""Casos de uso de chat e insights. Sin estado y sin acceso a base de datos:
todo llega en la petición (contexto armado por Laravel)."""

from __future__ import annotations

import logging
from dataclasses import asdict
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
from app.services.exceptions import InvalidModelOutput
from app.services.guards import asks_investment_result, asks_opinion, mentions_investing, violations, without_unit_counts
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


def _result_lines(req: ChatRequest, prompts: PromptRegistry, market: MarketData | None) -> list[str]:
    """Ganancia o pérdida de las inversiones con precio actual (las mencionadas, si las hay)."""
    named = {q.symbol.upper() for q in market.quotes} if market else set()
    lines = []
    for inv in req.context.investments:
        if inv.current_price is None or (named and inv.symbol.upper() not in named):
            continue
        cur = inv.currency or req.context.currency
        pnl = (inv.current_price - inv.average_price) * inv.quantity
        pct = abs(inv.current_price - inv.average_price) / inv.average_price * 100 if inv.average_price > 0 else None
        lines.append(
            prompts.text(
                "chat", req.language, f"results.{'loss' if pnl < 0 else 'gain'}",
                symbol=inv.symbol.upper(), amount=money(abs(pnl), cur),
                pct=f"{pct:.1f}%" if pct is not None else "—",
                average=money(inv.average_price, cur), current=money(inv.current_price, cur),
            )
        )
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
    if results and payment is None and asks_investment_result(req.message):
        if wants_opinion:
            results.append(prompts.text("chat", lang, "no_opinion"))
        return template_reply(results, "investments")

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
        result = await ollama.chat_structured(
            messages, ChatModelOutput, schema=rendered.schema, model=model, task="chat"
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
