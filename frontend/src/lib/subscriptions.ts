import { parseDate } from '@/lib/history'

const MONTHS_PER_CYCLE: Record<string, number> = { monthly: 1, biannual: 6, yearly: 12 }

export const cycleMonths = (cycle?: string) => MONTHS_PER_CYCLE[cycle ?? 'monthly'] ?? 1

export const isActive = (s: any) => !s.status || s.status === 'active'

/** Costo equivalente por mes: un pago semestral o anual se reparte entre sus meses. */
export const monthlyCost = (s: any) => (parseFloat(s.amount) || 0) / cycleMonths(s.billing_cycle)

/** Siguiente cobro a partir de hoy, aunque la fecha guardada ya haya pasado. */
export function nextCharge(s: any): Date | null {
  if (!s.next_billing_date) return null
  const first = parseDate(s.next_billing_date)
  if (Number.isNaN(first.getTime())) return null
  const today = new Date()
  today.setHours(0, 0, 0, 0)
  const months = cycleMonths(s.billing_cycle)
  let next = first
  for (let i = 1; next < today; i++) {
    // Desde la fecha original y sin pasar del último día del mes (31 ene -> 28 feb).
    const lastDay = new Date(first.getFullYear(), first.getMonth() + i * months + 1, 0).getDate()
    next = new Date(first.getFullYear(), first.getMonth() + i * months, Math.min(first.getDate(), lastDay))
  }
  return next
}
