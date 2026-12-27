"""Datos de mercado y marcadores que Laravel ya consultó (MarketDataService).

Este servicio NO tiene acceso a internet: solo recibe cifras de una lista cerrada de
proveedores. Se rechazan campos desconocidos para que no entre texto libre de la web al
prompt (evita la inyección indirecta de instrucciones).
"""

from datetime import datetime
from decimal import Decimal
from typing import Annotated, Literal

from pydantic import BaseModel, ConfigDict, Field, StringConstraints

Label = Annotated[str, StringConstraints(strip_whitespace=True, min_length=1, max_length=60, pattern=r"^[^\n\r<>{}\[\]`#]+$")]


class _Strict(BaseModel):
    model_config = ConfigDict(extra="forbid")


class Quote(_Strict):
    symbol: Annotated[str, StringConstraints(pattern=r"^[A-Za-z0-9.:\-]{1,20}$")]
    name: Label
    kind: Literal["stock", "etf", "crypto"]
    currency: Annotated[str, StringConstraints(pattern=r"^[A-Z]{3}$")] = "USD"
    price: Decimal = Field(gt=0)
    change_pct: Decimal | None = Field(None, description="Cambio del día (acciones) o 24 h (cripto), en %")
    previous_close: Decimal | None = None
    day_high: Decimal | None = None
    day_low: Decimal | None = None
    as_of: datetime | None = None
    source: Label


class Score(_Strict):
    league: Label
    home_team: Label
    away_team: Label
    home_score: int | None = Field(None, ge=0, le=999)
    away_score: int | None = Field(None, ge=0, le=999)
    completed: bool = False
    commence_time: datetime | None = None
    source: Label


class MarketData(_Strict):
    personal: bool = Field(
        False, description="La pregunta relaciona el activo con las finanzas del usuario (no es solo un dato)"
    )
    quotes: list[Quote] = Field(default_factory=list, max_length=5)
    scores: list[Score] = Field(default_factory=list, max_length=10)
    unavailable: list[Label] = Field(
        default_factory=list, max_length=10, description="Activos o ligas sin datos disponibles"
    )

    def has_data_request(self) -> bool:
        return bool(self.quotes or self.scores or self.unavailable)
