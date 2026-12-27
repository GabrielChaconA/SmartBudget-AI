<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { ArrowLeftRight, TrendingDown, TrendingUp } from '@lucide/vue'
import HideButton from '@/components/common/HideButton.vue'
import TrendChart from '@/components/common/TrendChart.vue'
import { useInvestments } from '@/composables/useInvestments'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { netWorthHistory, type CashMovement } from '@/lib/history'

const HISTORY_DAYS = 30

const { user, isItemVisible, fetchTransactionStats, freeMoney, totalFundsAmount } = useUser()
const { allHoldings, totalPortfolioValue, fetchData } = useInvestments()
const { currency, toggleCurrency, money, signedMoney, percent } = useMoney()

const movements = ref<CashMovement[]>([])
onMounted(async () => {
  fetchData(user.value)
  movements.value = await fetchTransactionStats()
})

const visible = computed(() => isItemVisible('networth'))
// Las cajas son apartados dentro de las cuentas: sumarlas aparte duplicaría el dinero.
const cash = computed(() => (user.value?.accounts || []).reduce((sum: number, a: any) => sum + (parseFloat(a.balance) || 0), 0))
const total = computed(() => cash.value + totalPortfolioValue.value)
const history = computed(() => netWorthHistory(cash.value, movements.value, allHoldings.value, HISTORY_DAYS))

const change = computed(() => {
  const points = history.value
  const previous = points[points.length - 2]?.[1] ?? total.value
  const amount = total.value - previous
  // Menos de un centavo es ruido de redondeo, no un cambio.
  return Math.abs(amount) < 0.01 ? { amount: 0, percent: 0 } : { amount, percent: previous > 0 ? (amount / previous) * 100 : 0 }
})

const parts = computed(() => [
  { key: 'freeMoney', value: freeMoney.value },
  { key: 'inFunds', value: totalFundsAmount.value },
  { key: 'invested', value: totalPortfolioValue.value },
])
</script>

<template>
  <section class="overflow-hidden rounded-3xl bg-linear-to-br from-[#22c55e] to-[#16a34a] text-[#04210f]" :aria-label="$t('netWorth.title')">
    <div class="grid gap-x-10 gap-y-5 p-5 sm:p-7 md:grid-cols-[minmax(0,5fr)_minmax(0,6fr)] md:items-center">
      <div class="min-w-0">
        <div class="flex items-center gap-1">
          <p class="text-sm font-semibold sm:text-base">{{ $t('netWorth.title') }}</p>
          <HideButton item="networth" />
          <button
            type="button"
            class="ml-auto inline-flex h-9 items-center gap-1.5 rounded-full bg-[#04210f]/12 px-3.5 text-xs font-bold tracking-wide transition-colors hover:bg-[#04210f]/20 md:ml-1"
            :aria-label="$t('common.changeCurrency', { currency })" :title="$t('common.changeCurrency', { currency })"
            @click="toggleCurrency"
          >
            <ArrowLeftRight class="size-3.5" aria-hidden="true" />{{ currency }}
          </button>
        </div>

        <p class="mt-2 text-[clamp(2rem,9vw,3.25rem)] leading-none font-semibold tracking-tight break-words">
          {{ visible ? money(total) : '••••••' }}
        </p>

        <p class="mt-4 flex flex-wrap items-center gap-2.5 text-sm font-medium">
          <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-[#04210f] px-3 text-xs font-semibold text-white tabular-nums">
            <component :is="change.amount < 0 ? TrendingDown : TrendingUp" class="size-3.5" aria-hidden="true" />{{ percent(change.percent, 2) }}
          </span>
          <span class="tabular-nums">{{ visible ? signedMoney(change.amount) : '••••' }} {{ $t('common.today') }}</span>
        </p>
      </div>

      <figure class="min-w-0">
        <div class="h-28 sm:h-36">
          <TrendChart :points="history" banner :hidden="!visible" :label="$t('netWorth.chartLabel')" />
        </div>
        <figcaption class="mt-1 text-right text-xs font-medium opacity-80">{{ $t('netWorth.chartNote') }}</figcaption>
      </figure>
    </div>

    <dl class="grid grid-cols-3 divide-x divide-[#04210f]/15 border-t border-[#04210f]/15 bg-[#04210f]/8">
      <div v-for="p in parts" :key="p.key" class="min-w-0 px-3 py-3.5 sm:px-7 sm:py-4">
        <dt class="truncate text-xs font-medium sm:text-sm">{{ $t(`netWorth.${p.key}`) }}</dt>
        <dd class="mt-0.5 truncate text-sm font-semibold tabular-nums sm:text-lg">{{ visible ? money(p.value) : '••••' }}</dd>
      </div>
    </dl>
  </section>
</template>
