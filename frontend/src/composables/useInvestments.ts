import { ref, computed, watch } from 'vue'
import { finnhubService } from '@/services/finnhub'
import { coingeckoService } from '@/services/coingecko'
import { binanceService } from '@/services/binance'
import { exchangeRateService } from '@/services/exchangeRate'
import type { InvestmentCategory, InvestmentHolding } from '@/lib/data'
import { useUser } from '@/composables/useUser'
import { dayChangeOf } from '@/lib/history'

// Module-level singleton state shared across all components
const allCategories: InvestmentCategory[] = [
  { id: 'all', label: 'All Investments', icon: 'all', value: 0, investedValue: 0, returnPercent: 0, dayPercent: 0 },
  { id: 'etfs', label: 'ETFs', icon: 'etfs', value: 0, investedValue: 0, returnPercent: 0, dayPercent: 0 },
  { id: 'stocks', label: 'Empresas', icon: 'stocks', value: 0, investedValue: 0, returnPercent: 0, dayPercent: 0 },
  { id: 'crypto', label: 'Criptos', icon: 'crypto', value: 0, investedValue: 0, returnPercent: 0, dayPercent: 0 },
  { id: 'bets', label: 'Apuestas', icon: 'bets', value: 0, investedValue: 0, returnPercent: 0, dayPercent: 0 },
]

const activeCategories = ref<InvestmentCategory[]>(JSON.parse(JSON.stringify(allCategories)))
const activeHoldings = ref<Record<string, InvestmentHolding[]>>({ etfs: [], stocks: [], crypto: [], bets: [] })

const isLoading = ref(false)
const isError = ref(false)
const lastUpdate = ref<Date | null>(null)
const exchangeRate = ref(20.0)

const allHoldings = computed(() => [
  ...(activeHoldings.value.etfs || []),
  ...(activeHoldings.value.stocks || []),
  ...(activeHoldings.value.crypto || []),
  ...(activeHoldings.value.bets || [])
])

const totalPortfolioValue = computed(() => allHoldings.value.reduce((sum, h) => sum + h.value, 0))

let fetchPromise: Promise<void> | null = null

const fetchData = async (user: any) => {
  if (!user) return
  // Deduplicate concurrent calls
  if (fetchPromise) return fetchPromise

  fetchPromise = (async () => {
    isLoading.value = true
    isError.value = false

    try {
      const userInvestments = user.investments || []

      const etfs = userInvestments.filter((i: any) => i.type === 'etfs')
      const stocks = userInvestments.filter((i: any) => i.type === 'stocks')
      const cryptos = userInvestments.filter((i: any) => i.type === 'crypto')
      const bets = userInvestments.filter((i: any) => i.type === 'bets')

      const cryptoMap: Record<string, string> = {
        'btc': 'bitcoin', 'eth': 'ethereum', 'sol': 'solana', 'xrp': 'ripple',
        'ada': 'cardano', 'doge': 'dogecoin', 'dot': 'polkadot', 'matic': 'matic-network',
        'usdt': 'tether', 'usdc': 'usd-coin'
      }
      const cryptoIds = cryptos.map((c: any) => {
        const sym = c.symbol.toLowerCase()
        return cryptoMap[sym] || sym
      })

      const fetchQuoteSafe = async (h: any) => {
        try {
          const q = await finnhubService.getQuote(h.symbol)
          return { h, q }
        } catch {
          return { h, q: { c: undefined, dp: 0 } } // sin precio: se valora al costo
        }
      }

      const [etfRes, stockRes, cryptoRes, usdRes] = await Promise.allSettled([
        Promise.all(etfs.map(fetchQuoteSafe)),
        Promise.all(stocks.map(fetchQuoteSafe)),
        cryptoIds.length > 0
          ? binanceService.getMarkets(cryptoIds).catch(() => coingeckoService.getMarkets(cryptoIds).catch(() => []))
          : Promise.resolve([]),
        exchangeRateService.getUsdMxnRate()
      ])

      if (usdRes.status === 'fulfilled') {
        exchangeRate.value = usdRes.value
      }

      const newHoldings: Record<string, InvestmentHolding[]> = { etfs: [], stocks: [], crypto: [], bets: [] }

      const userCurrency = user.currency || 'MXN'
      const toUserCurrency = (amount: number, from: string) => {
        if (from === userCurrency) return amount
        return from === 'USD' ? amount * exchangeRate.value : amount / exchangeRate.value
      }

      // Valor y rendimiento se calculan en la moneda de la inversión y se convierten al final:
      // comparar pesos con dólares da rendimientos falsos.
      const processHolding = (h: any, dayPercent: number, priceUsd?: number): InvestmentHolding => {
        const currency = h.currency || 'MXN'
        const quantity = Number(h.quantity) || 0
        const averagePrice = Number(h.average_price) || 0
        const price = priceUsd ? (currency === 'MXN' ? priceUsd * exchangeRate.value : priceUsd) : averagePrice

        return {
          id: h.id,
          name: h.symbol,
          ticker: h.symbol,
          type: h.type,
          value: toUserCurrency(quantity * price, currency),
          investedValue: toUserCurrency(quantity * averagePrice, currency),
          created_at: h.created_at,
          returnPercent: averagePrice > 0 ? ((price - averagePrice) / averagePrice) * 100 : 0,
          dayPercent: Number(dayPercent) || 0,
        }
      }

      if (etfRes.status === 'fulfilled') {
        newHoldings.etfs = etfRes.value.map((item: any) => processHolding(item.h, item.q.dp, item.q.c))
      }

      if (stockRes.status === 'fulfilled') {
        newHoldings.stocks = stockRes.value.map((item: any) => processHolding(item.h, item.q.dp, item.q.c))
      }

      if (cryptoRes.status === 'fulfilled' && cryptoRes.value.length > 0) {
        newHoldings.crypto = cryptos.map((h: any) => {
          const sym = h.symbol.toLowerCase()
          const coinId = cryptoMap[sym] || sym
          const market = cryptoRes.value.find((m: any) => m.id === coinId || m.symbol?.toLowerCase() === sym)
          if (market) return processHolding(h, market.price_change_percentage_24h, market.current_price)
          return processHolding(h, 0)
        })
      } else {
        newHoldings.crypto = cryptos.map((c: any) => processHolding(c, 0))
      }

      // Las apuestas no tienen precio de mercado: se muestran por lo que se invirtió.
      newHoldings.bets = bets.map((b: any) => processHolding(b, 0))

      activeHoldings.value = newHoldings

      activeCategories.value = allCategories.map(cat => {
        const catHoldings = cat.id === 'all'
          ? Object.values(newHoldings).flat()
          : newHoldings[cat.id] || []

        const totalValue = catHoldings.reduce((sum, h) => sum + h.value, 0)
        const invested = catHoldings.reduce((sum, h) => sum + h.investedValue, 0)
        const dayChange = catHoldings.reduce((sum, h) => sum + dayChangeOf(h), 0)

        return {
          ...cat,
          value: totalValue,
          investedValue: invested,
          returnPercent: invested > 0 ? ((totalValue - invested) / invested) * 100 : 0,
          dayPercent: totalValue - dayChange > 0 ? (dayChange / (totalValue - dayChange)) * 100 : 0
        }
      })
    } catch (e) {
      console.error(e)
      isError.value = true
    } finally {
      isLoading.value = false
      lastUpdate.value = new Date()
      fetchPromise = null
    }
  })()

  return fetchPromise
}

let isWatcherSetup = false

export function useInvestments() {
  if (!isWatcherSetup) {
    const { user } = useUser()
    watch(() => user.value?.investments, () => {
      if (user.value) {
        fetchData(user.value)
      }
    }, { deep: true, immediate: true })
    isWatcherSetup = true
  }

  return {
    allCategories,
    activeCategories,
    activeHoldings,
    allHoldings,
    totalPortfolioValue,
    isLoading,
    isError,
    lastUpdate,
    exchangeRate,
    fetchData
  }
}
