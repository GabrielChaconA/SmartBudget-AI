"""Filtros deterministas de entrada y salida del chat.

El prompt pide al modelo que se comporte; estos filtros lo comprueban:
- cifras que no salen del contexto,
- afirmaciones de haber movido dinero,
- opiniones en primera persona o recomendaciones sobre un activo concreto.
"""

from __future__ import annotations

import re
from collections.abc import Iterable
from decimal import Decimal

from app.services.purchase.amounts import find_numbers, parse_number

_CENT = Decimal("0.01")

# Frases en las que el modelo afirma haber ejecutado (o que ejecutará) un movimiento.
EXECUTION_CLAIMS = re.compile(
    r"\b(ya (?:pagu[eé]|transfer[ií]|realic[eé]|inver[tí]+|compr[eé]|vend[ií])|"
    r"he (?:pagado|transferido|invertido|comprado|vendido|movido|realizado (?:el|la))|"
    r"realizar[eé] (?:el|la)|proceder[eé] a|voy a (?:pagar|transferir|invertir|comprar|vender|mover)|"
    r"i(?:'ve| have) (?:paid|transferred|invested|bought|sold|moved|made the)|"
    r"(?:i will|i'll) (?:pay|transfer|invest|buy|sell|move))\b",
    re.IGNORECASE,
)

# El usuario pide una opinión o pronóstico sobre un activo o equipo.
_ASKS_OPINION = re.compile(
    r"\b(opin\w*|recom\w*|aconsej\w*|conviene|deber[ií]a\w*|compro|vendo|invierto|apuest\w*|apost\w*|"
    r"buena (?:idea|inversi[oó]n|opci[oó]n)|va(?:n)? a (?:subir|bajar|ganar|perder|caer)|subir[aá]|bajar[aá]|"
    r"ganar[aá]|pron[oó]stic\w*|predi\w*|qu[eé] har[ií]as|en mi lugar|vale la pena|"
    r"think|opinion|recommend\w*|advice|should i|worth|good (?:idea|investment|buy)|will (?:it )?(?:go|rise|fall|win|lose)|"
    r"forecast|bet|what would you do)\b",
    re.IGNORECASE,
)

_FIRST_PERSON_OPINION = re.compile(
    r"\b(yo (?:comprar|vender|invertir|har|apostar)[ií]a|(?:si )?(?:yo )?(?:estuviera )?en tu lugar|si (?:yo )?fuera t[uú]|"
    r"si yo fuera|en mi opini[oó]n|mi opini[oó]n es|yo creo|personalmente|"
    r"in your (?:place|shoes)|if i were you|in my opinion|personally|i would (?:buy|sell|invest|bet)|i'd (?:buy|sell|invest|bet))\b",
    re.IGNORECASE,
)

_TRADE_ADVICE = re.compile(
    r"\b(compr(?:a|ar|es|e)|vend(?:e|er|as|a)|inviert(?:e|as|a)|invertir|apuesta|apostar|adquir(?:ir|iere)|"
    r"buy(?:ing)?|sell(?:ing)?|invest(?:ing)?|bet(?:ting)?)\b",
    re.IGNORECASE,
)
_REFUSAL = re.compile(r"\b(no puedo|no doy|no opino|no te puedo|no recomiendo|can't|cannot|don't|do not)\b", re.IGNORECASE)

# Activos conocidos que el modelo podría nombrar por su cuenta.
KNOWN_ASSETS = frozenset(
    {
        "apple", "aapl", "tesla", "tsla", "nvidia", "nvda", "microsoft", "msft", "amazon", "amzn", "google",
        "alphabet", "googl", "meta platforms", "netflix", "nflx", "amd", "intel", "disney", "coca-cola", "walmart",
        "bitcoin", "btc", "ethereum", "eth", "solana", "sol/usd", "ripple", "xrp", "cardano", "dogecoin", "doge",
        "s&p 500", "sp500", "voo", "spy", "qqq", "ivv", "vti", "nasdaq", "naftrac", "femsa", "cemex",
    }
)

_SENTENCE = re.compile(r"(?<=[.!?;\n])\s+")
_UNIT_COUNT = re.compile(
    r"\b\d+(?:[.,]\d+)?\s+(?:acci(?:[oó]n|ones)|t[ií]tulos?|unidad(?:es)?|monedas?|shares?|stocks?|units?|coins?|"
    r"btc|eth|sol|xrp|ada|doge|bitcoins?|ethers?)\b",
    re.IGNORECASE,
)
_INVEST_VERB = re.compile(r"\b(invertir(?:le)?|inviert[oae]|invest)\b", re.IGNORECASE)


_ASKS_RESULT = re.compile(
    r"\b(?:cu[aá]nto|c[oó]mo|how (?:much|are|is))\b.*\b(?:perd\w+|gan(?:ado|ancia\w*|ando|o|[eé])|rend\w+|van?|lost|losing|gained|made|gains?|losses|doing)\b",
    re.IGNORECASE,
)


# Solo se usa cuando Laravel ya reconoció la pregunta como de inversiones propias.
_ASKS_PORTFOLIO = re.compile(
    r"\b(crec\w*|rendimi\w*|rentab\w*|sub(?:i[oó]|ido|ieron|en?)|baj(?:[oó]|ado|aron|an?)|mejor|peor|"
    r"mu[eé]str\w*|mostrar\w*|ens[eé][nñ]\w*|lista\w*|"
    r"(?:c[oó]mo|qu[eé] tal) (?:ves|vez|va|van|est[aá]n?|andan?)|qu[eé] (?:opinas|piensas)|"
    r"grew|grown|grow\w*|perform\w*|best|worst|show|list|rose|risen|fell|fallen|dropped)\b"
    r"|^\W*(?:s[ií]|claro|ok|dale|va|por favor|yes|sure|please)\b",
    re.IGNORECASE,
)
_PORTFOLIO = re.compile(
    r"\b(inversi[oó]n\w*|acci[oó]n|acciones|cripto\w*|crypto\w*|etfs?|portafolio|portfolio|investments?|stocks?|shares?)\b",
    re.IGNORECASE,
)
_WORST = re.compile(
    r"\b(peor(?:es)?|worst|menos (?:ha |han )?(?:crec|sub|rend|gan)\w*|m[aá]s (?:ha |han )?(?:baj|ca[ií]|perd)\w*|"
    r"(?:fell|dropped|lost|fallen) (?:the )?most)\b", re.IGNORECASE,
)
_BEST = re.compile(
    r"\b(mejor(?:es)?|best|top|m[aá]s (?:ha |han |me ha )?(?:crec|sub|rend|gan)\w*|mayor (?:crec|rend|gan)\w*|"
    r"(?:grew|grown|gained|rose) (?:the )?most)\b", re.IGNORECASE,
)
_TODAY = re.compile(r"\b(hoy|today|24 ?h(?:oras|ours)?)\b", re.IGNORECASE)
_KINDS = (
    (re.compile(r"\b(acci[oó]n|acciones|stocks?|shares?)\b", re.IGNORECASE), frozenset({"stock", "stocks"})),
    (re.compile(r"\b(cripto\w*|crypto\w*)\b", re.IGNORECASE), frozenset({"crypto"})),
    (re.compile(r"\b(etfs?)\b", re.IGNORECASE), frozenset({"etf", "etfs"})),
)


# "¿Cuáles son mis movimientos?", "muéstrame mis ingresos recientes": pide ver el historial, no un consejo.
_HISTORY_REQUEST = re.compile(
    r"\b(cu[aá]l(?:es)?|cu[aá]nto|qu[eé]|mu[eé]str\w*|mostrar\w*|ens[eé][nñ]\w*|dame|lista\w*|ver|resum\w*|"
    r"what|which|how much|show|list|give|see|summar\w*)\b", re.IGNORECASE,
)
_HISTORY_SUBJECT = re.compile(
    r"\b(movimientos?|historial|transacciones|ingresos (?:recientes|registrados|del mes)|[uú]ltimos (?:ingresos|gastos|retiros)|"
    r"(?:gastos|retiros) recientes|"
    r"transactions?|history|recent (?:income|expenses|spending|withdrawals))\b",
    re.IGNORECASE,
)
_WANTS_ADVICE = re.compile(
    r"\b(reduc\w*|ahorr\w*|puedo|podr[ií]a|debo|viable|alcanza|mejor\w*|por qu[eé]|demasiado|c[oó]mo|"
    r"reduce|save|saving|can i|could|afford|improve|why|how (?:do|can|should)|too much)\b", re.IGNORECASE,
)


def asks_history(message: str) -> bool:
    return bool(
        _HISTORY_REQUEST.search(message)
        and _HISTORY_SUBJECT.search(message)
        and not _WANTS_ADVICE.search(message)
        and not asks_opinion(message)
    )


# "¿Qué me recomiendas comprar más?", "¿en qué invierto?": pide que se elija un activo.
_BUY = r"(?:compr(?:ar|o|e|ar[ií]a)|invertir|inviert[oa]|agreg(?:ar|o))"
_WHAT_TO_BUY = re.compile(
    rf"\b(?:qu[eé]|cu[aá]l(?:es)?) (?:(?:m[aá]s|otra cosa|acci[oó]n|acciones|criptos?|etfs?) )?"
    rf"(?:(?:me|te) )?(?:(?:recom|aconsej|sug[ie])\w+ |conviene |deber[ií]a |puedo )?(?:que )?{_BUY}\b"
    rf"|\ben qu[eé] (?:(?:me|te) )?(?:(?:recom|aconsej|sug[ie])\w+ |conviene |deber[ií]a |puedo )?(?:que )?{_BUY}\b"
    rf"|\b{_BUY} (?:m[aá]s|otra cosa)\b"
    r"|\bwhat (?:\w+ )?(?:should|can|do) (?:i|you) (?:\w+ )?(?:buy|invest)\w*\b|\bwhat to (?:buy|invest in)\b|\bbuy (?:more|something else)\b",
    re.IGNORECASE,
)


def asks_what_to_buy(message: str) -> bool:
    return bool(_WHAT_TO_BUY.search(message))


def asks_investment_result(message: str) -> bool:
    return bool(_ASKS_RESULT.search(message) or _ASKS_PORTFOLIO.search(message))


def mentions_portfolio(message: str) -> bool:
    return bool(_PORTFOLIO.search(message))


def result_ranking(message: str) -> str | None:
    """'best' / 'worst' si pregunta cuál subió o bajó más; None si pregunta en general."""
    if _WORST.search(message):
        return "worst"
    return "best" if _BEST.search(message) else None


def asks_today(message: str) -> bool:
    return bool(_TODAY.search(message))


def asked_kinds(message: str) -> frozenset[str]:
    """Tipos de inversión que nombra el mensaje; vacío = todas."""
    return frozenset().union(*(kinds for pattern, kinds in _KINDS if pattern.search(message)))


def asks_opinion(message: str) -> bool:
    return bool(_ASKS_OPINION.search(message))


def mentions_investing(message: str) -> bool:
    return bool(_INVEST_VERB.search(message))


def without_unit_counts(message: str) -> str:
    """Quita "2 acciones", "0.5 BTC": son cantidades de títulos, no montos de dinero."""
    return _UNIT_COUNT.sub(" ", message)


def _allowed_values(sources: Iterable[str]) -> set[Decimal]:
    allowed: set[Decimal] = set()
    for text in sources:
        for token in find_numbers(text):
            value = abs(token.value)
            allowed.add(value.quantize(_CENT))
            allowed.add(value.quantize(Decimal(1)).quantize(_CENT))
    return allowed


def has_ungrounded_figures(reply: str, sources: Iterable[str]) -> bool:
    """True si hay un monto, porcentaje o número grande que no aparece en ``sources``.

    Los números chicos sin moneda ni % ("3 meses", "2 pasos") no son datos del usuario.
    """
    allowed = _allowed_values(sources)
    for token in find_numbers(reply):
        if not (token.has_currency or token.is_percent or token.value >= 100):
            continue
        if token.value.quantize(_CENT) not in allowed:
            return True
    return False


_AMOUNT_WITH_CURRENCY = re.compile(
    r"(?<![\w.,])(\d+(?:[.,]\d+)*)\s?(mxn|usd|eur|pesos?|d[oó]lar(?:es)?|dollars?|euros?)\b", re.IGNORECASE
)
_CURRENCY_WORDS = {"p": "MXN", "m": "MXN", "d": "USD", "u": "USD", "e": "EUR"}


def _amounts_by_currency(text: str) -> set[tuple[Decimal, str]]:
    found = set()
    for raw, word in _AMOUNT_WITH_CURRENCY.findall(text):
        value = parse_number(raw)
        if value is not None:
            found.add((value.quantize(Decimal(1)), _CURRENCY_WORDS[word[0].lower()]))
    return found


def has_wrong_currency(reply: str, sources: Iterable[str]) -> bool:
    """True si repite un monto del contexto con otra moneda ("79.50 USD" -> "79.50 MXN")."""
    known = set().union(*(_amounts_by_currency(text) for text in sources))
    values = {value for value, _ in known}
    return any(value in values and (value, cur) not in known for value, cur in _amounts_by_currency(reply))


def gives_asset_opinion(reply: str, assets: Iterable[str] = ()) -> bool:
    """True si opina en primera persona o recomienda operar un activo concreto."""
    if _FIRST_PERSON_OPINION.search(reply):
        return True
    names = {a.lower() for a in assets if len(a) > 1} | KNOWN_ASSETS
    pattern = re.compile(r"(?<!\w)(?:" + "|".join(re.escape(n) for n in sorted(names, key=len, reverse=True)) + r")(?!\w)", re.IGNORECASE)
    for sentence in _SENTENCE.split(reply):
        if _TRADE_ADVICE.search(sentence) and pattern.search(sentence) and not _REFUSAL.search(sentence):
            return True
    return False


def violations(reply: str, sources: Iterable[str], assets: Iterable[str] = ()) -> list[str]:
    found: list[str] = []
    sources = list(sources)
    if has_wrong_currency(reply, sources):
        found.append("wrong_currency")
    if has_ungrounded_figures(reply, sources):
        found.append("ungrounded_figures")
    if EXECUTION_CLAIMS.search(reply):
        found.append("execution_claim")
    if gives_asset_opinion(reply, assets):
        found.append("asset_opinion")
    return found
