import type { InvestmentHolding } from '@/lib/data'

/** Punto de una serie de tiempo: [milisegundos, valor]. */
export type Point = [number, number]

export interface CashMovement {
  date: string
  type: string
  amount: string | number
}

const DAY = 24 * 60 * 60 * 1000
const MAX_POINTS = 60

/** "2026-07-20" es una fecha local; new Date() la leería como UTC y la movería un día. */
export function parseDate(value: string): Date {
  const [y, m, d] = value.slice(0, 10).split('-').map(Number)
  return value.length === 10 ? new Date(y, m - 1, d) : new Date(value)
}

/** Cuánto cambió hoy el valor de una inversión, según el % del día. */
export function dayChangeOf(h: InvestmentHolding): number {
  const pct = h.dayPercent ?? 0
  return pct > -100 ? h.value - h.value / (1 + pct / 100) : 0
}

/**
 * Valor de una inversión en un momento pasado. Solo se conocen tres datos reales (costo al
 * registrarla, valor de ayer y valor de hoy); lo que hay en medio es una línea recta.
 */
function holdingValueAt(h: InvestmentHolding, t: number, now: number): number {
  const created = h.created_at ? new Date(h.created_at).getTime() : now
  if (t >= now) return h.value
  if (t < created) return 0
  const yesterday = now - DAY
  const previous = h.value - dayChangeOf(h)
  if (created >= yesterday) return h.investedValue
  if (t >= yesterday) return previous + ((h.value - previous) * (t - yesterday)) / DAY
  return h.investedValue + ((previous - h.investedValue) * (t - created)) / (yesterday - created)
}

function timeline(days: number, now: number): number[] {
  const step = Math.max(1, Math.ceil(days / MAX_POINTS)) * DAY
  const times: number[] = []
  for (let t = now; t >= now - days * DAY; t -= step) times.unshift(t)
  return times
}

/** Evolución del portafolio. Empieza cuando se registró la primera inversión. */
export function portfolioHistory(holdings: InvestmentHolding[], days: number, now = Date.now()): Point[] {
  if (holdings.length === 0) return []
  const oldest = Math.min(...holdings.map((h) => (h.created_at ? new Date(h.created_at).getTime() : now)))
  const available = Math.max(1, Math.floor((now - oldest) / DAY))
  return timeline(Math.min(days || available, available), now).map((t) => [
    t,
    holdings.reduce((sum, h) => sum + holdingValueAt(h, t, now), 0),
  ])
}

/** Saldo de hoy menos los movimientos posteriores a cada día, más las inversiones. */
export function netWorthHistory(
  cash: number, movements: CashMovement[], holdings: InvestmentHolding[], days: number, now = Date.now(),
): Point[] {
  const signed = movements.map((m) => ({
    time: parseDate(m.date).getTime(),
    amount: Number(m.amount) * (m.type === 'income' ? 1 : -1),
  }))
  return timeline(days, now).map((t) => {
    const later = signed.reduce((sum, m) => (m.time > t ? sum + m.amount : sum), 0)
    return [t, Math.max(0, cash - later) + holdings.reduce((sum, h) => sum + holdingValueAt(h, t, now), 0)]
  })
}
