"""Respuestas de datos de mercado y marcadores: plantilla fija, sin modelo.

Al no intervenir el LLM, una pregunta de datos no puede devolver una opinión.
"""

from __future__ import annotations

from datetime import datetime
from decimal import Decimal

from app.schemas.market import MarketData, Quote, Score
from app.services.prompt_loader import PromptRegistry, money

TASK = "chat"


def _price(value: Decimal, currency: str) -> str:
    # Las criptomonedas de centavos necesitan más decimales.
    if value < 1:
        return f"{value.quantize(Decimal('0.000001')).normalize():f} {currency}"
    return money(value, currency)


def _when(value: datetime | None) -> str:
    return value.strftime("%Y-%m-%d %H:%M UTC") if value else "—"


def quote_line(q: Quote, prompts: PromptRegistry, language: str) -> str:
    def text(key: str, **values: str) -> str:
        return prompts.text(TASK, language, f"market.{key}", **values)

    parts = [text("price", asset=q.name, symbol=q.symbol.upper(), price=_price(q.price, q.currency))]
    if q.change_pct is not None:
        pct = f"{abs(q.change_pct):.2f}%"
        period = text("period_24h" if q.kind == "crypto" else "period_day")
        key = "down" if q.change_pct < 0 else "up" if q.change_pct > 0 else "flat"
        parts.append(text(key, pct=pct, period=period))
    if q.day_low is not None and q.day_high is not None:
        parts.append(text("range", low=_price(q.day_low, q.currency), high=_price(q.day_high, q.currency)))
    if q.previous_close is not None:
        parts.append(text("previous_close", price=_price(q.previous_close, q.currency)))
    return ", ".join(parts) + f". ({q.source}, {_when(q.as_of)})"


def score_line(s: Score, prompts: PromptRegistry, language: str) -> str:
    values = {"home": s.home_team, "away": s.away_team, "league": s.league}
    if s.home_score is None or s.away_score is None:
        line = prompts.text(TASK, language, "market.scheduled", when=_when(s.commence_time), **values)
    else:
        key = "final" if s.completed else "live"
        line = prompts.text(
            TASK, language, f"market.{key}", home_score=str(s.home_score), away_score=str(s.away_score), **values
        )
    return f"{line} ({s.source})"


def data_lines(market: MarketData, prompts: PromptRegistry, language: str) -> list[str]:
    lines = [quote_line(q, prompts, language) for q in market.quotes]
    lines += [score_line(s, prompts, language) for s in market.scores]
    if market.unavailable:
        lines.append(prompts.text(TASK, language, "market.unavailable", items=", ".join(market.unavailable)))
    return lines
