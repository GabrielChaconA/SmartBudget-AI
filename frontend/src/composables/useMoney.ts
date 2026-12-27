import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useInvestments } from '@/composables/useInvestments'
import { useUser } from '@/composables/useUser'
import { formatCurrency } from '@/lib/data'

// Moneda elegida con el botón MXN/USD; se comparte entre pantallas.
const chosen = ref<string | null>(null)

/** Convierte y da formato a montos guardados en la moneda del usuario. */
export function useMoney() {
  const { user } = useUser()
  const { exchangeRate } = useInvestments()
  const { locale } = useI18n()

  const baseCurrency = computed(() => user.value?.currency || 'MXN')
  const currency = computed(() => chosen.value ?? baseCurrency.value)

  const toggleCurrency = () => {
    chosen.value = currency.value === 'MXN' ? 'USD' : 'MXN'
  }

  const convert = (value: number) => {
    if (!value || currency.value === baseCurrency.value) return value || 0
    return currency.value === 'USD' ? value / exchangeRate.value : value * exchangeRate.value
  }

  const money = (value: number) => formatCurrency(convert(value), currency.value)
  const signedMoney = (value: number) => (value > 0 ? '+' : '') + money(value)
  // Un cambio menor a 0.05% se muestra con dos decimales para no quedar como "-0.0%".
  const percent = (value: number, digits = value && Math.abs(value) < 0.05 ? 2 : 1) => `${value > 0 ? '+' : ''}${value.toFixed(digits)}%`
  const shortDate = (date: Date | number) =>
    new Date(date).toLocaleDateString(locale.value === 'en' ? 'en-US' : 'es-MX', { day: 'numeric', month: 'short', year: 'numeric' })

  return { baseCurrency, currency, toggleCurrency, convert, money, signedMoney, percent, shortDate }
}
