<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import DashboardLayout from '@/components/DashboardLayout.vue'
import BarList from '@/components/common/BarList.vue'
import ChangeText from '@/components/common/ChangeText.vue'
import CurrencyToggle from '@/components/common/CurrencyToggle.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SegmentedControl from '@/components/common/SegmentedControl.vue'
import TrendChart from '@/components/common/TrendChart.vue'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { useInvestments } from '@/composables/useInvestments'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { parseDate, portfolioHistory, type CashMovement } from '@/lib/history'
import { isActive, monthlyCost } from '@/lib/subscriptions'

const { t } = useI18n()
const { user, freeMoney, totalFundsAmount, fetchTransactionStats } = useUser()
const { allHoldings, activeHoldings, activeCategories } = useInvestments()
const { money, percent } = useMoney()

const PERIODS: Record<string, number> = { '7': 7, '30': 30, '365': 365, all: 0 }
const periods = computed(() => Object.keys(PERIODS).map((value) => ({ value, label: t(`analytics.periods.${value}`) })))

const movements = ref<CashMovement[]>([])
const isLoading = ref(true)
onMounted(async () => {
  movements.value = await fetchTransactionStats()
  isLoading.value = false
})

// Entradas y salidas
const flowPeriod = ref('30')
const flow = computed(() => {
  const days = PERIODS[flowPeriod.value]
  const from = days ? Date.now() - days * 86400000 : 0
  const sum = (type: string) =>
    movements.value.filter((m) => m.type === type && parseDate(m.date).getTime() >= from).reduce((s, m) => s + Number(m.amount), 0)
  const income = sum('income')
  const expense = sum('expense')
  return { income, expense, net: income - expense }
})
const flowItems = computed(() => [
  { label: t('analytics.moneyIn'), value: flow.value.income, display: money(flow.value.income) },
  { label: t('analytics.moneyOut'), value: flow.value.expense, display: money(flow.value.expense) },
])

// Dinero disponible
const available = computed(() => freeMoney.value + totalFundsAmount.value)
const availableItems = computed(() =>
  [{ name: t('netWorth.freeMoney'), balance: freeMoney.value }, ...(user.value?.funds || [])]
    .map((f: any) => ({ label: f.name, value: Number(f.balance) || 0 }))
    .sort((a, b) => b.value - a.value)
    .map((i) => ({
      ...i, display: money(i.value),
      hint: available.value > 0 ? `${Math.round((i.value / available.value) * 100)}%` : undefined,
    })),
)

// Inversiones
const investCat = ref('all')
const investPeriod = ref('365')
const investCats = computed(() =>
  activeCategories.value
    .filter((c) => c.id === 'all' || c.value > 0)
    .map((c) => ({ value: c.id, label: t(`investments.categories.${c.id}`) })),
)
const holdings = computed(() => (investCat.value === 'all' ? allHoldings.value : activeHoldings.value[investCat.value] || []))
const investHistory = computed(() => portfolioHistory(holdings.value, PERIODS[investPeriod.value]))
const investTotal = computed(() => holdings.value.reduce((s, h) => s + h.value, 0))
const investReturn = computed(() => {
  const invested = holdings.value.reduce((s, h) => s + h.investedValue, 0)
  return invested > 0 ? ((investTotal.value - invested) / invested) * 100 : 0
})
const returnItems = computed(() =>
  [...holdings.value].sort((a, b) => b.returnPercent - a.returnPercent)
    .map((h) => ({ label: h.name, value: h.returnPercent, display: percent(h.returnPercent) })),
)

// Suscripciones
const subscriptionItems = computed(() =>
  (user.value?.subscriptions || []).filter(isActive)
    .map((s: any) => ({ label: s.name, value: monthlyCost(s), display: money(monthlyCost(s)) }))
    .sort((a: any, b: any) => b.value - a.value),
)
const subscriptionTotal = computed(() => subscriptionItems.value.reduce((s: number, i: any) => s + i.value, 0))
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6">
      <PageHeader :title="$t('analytics.title')" :subtitle="$t('analytics.subtitle')"><CurrencyToggle /></PageHeader>

      <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <Card>
          <CardHeader class="gap-4">
            <div>
              <CardTitle>{{ $t('analytics.cashFlow') }}</CardTitle>
              <CardDescription>{{ $t('analytics.cashFlowHint') }}</CardDescription>
            </div>
            <SegmentedControl v-model="flowPeriod" block :options="periods" :label="$t('analytics.period')" />
          </CardHeader>
          <CardContent>
            <p v-if="isLoading" class="py-8 text-center text-muted-foreground">{{ $t('common.loading') }}</p>
            <p v-else-if="!flow.income && !flow.expense" class="py-8 text-center text-muted-foreground">{{ $t('analytics.noMovements') }}</p>
            <template v-else>
              <p class="text-sm text-muted-foreground">{{ $t('analytics.net') }}</p>
              <p class="mb-6 text-3xl font-semibold tracking-tight text-foreground tabular-nums">{{ money(flow.net) }}</p>
              <BarList :items="flowItems" />
            </template>
          </CardContent>
        </Card>

        <Card>
          <CardHeader>
            <CardTitle>{{ $t('analytics.available') }}</CardTitle>
            <CardDescription>{{ $t('analytics.availableHint') }}</CardDescription>
          </CardHeader>
          <CardContent>
            <p class="mb-6 text-3xl font-semibold tracking-tight text-foreground tabular-nums">{{ money(available) }}</p>
            <BarList :items="availableItems" :total="available" />
          </CardContent>
        </Card>
      </div>

      <Card>
        <CardHeader class="gap-4">
          <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
              <CardTitle>{{ $t('analytics.investments') }}</CardTitle>
              <p v-if="holdings.length" class="mt-2 flex flex-wrap items-baseline gap-x-3">
                <span class="text-3xl font-semibold tracking-tight text-foreground tabular-nums">{{ money(investTotal) }}</span>
                <ChangeText class="text-sm" :percent="investReturn" />
              </p>
            </div>
            <SegmentedControl v-if="holdings.length" v-model="investPeriod" :options="periods" :label="$t('analytics.period')" />
          </div>
          <div v-if="investCats.length > 1" class="-mx-5 overflow-x-auto px-5 sm:mx-0 sm:px-0">
            <SegmentedControl v-model="investCat" :options="investCats" :label="$t('investments.byCategory')" />
          </div>
        </CardHeader>
        <CardContent v-if="holdings.length" class="grid grid-cols-1 gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
          <figure class="min-w-0">
            <div class="h-64 sm:h-72"><TrendChart :points="investHistory" :label="$t('investments.chartLabel')" /></div>
            <figcaption class="mt-2 text-xs text-muted-foreground">{{ $t('investments.chartNote') }}</figcaption>
          </figure>
          <div class="min-w-0">
            <h3 class="mb-4 text-sm font-semibold text-foreground">{{ $t('analytics.returnByAsset') }}</h3>
            <BarList :items="returnItems" />
          </div>
        </CardContent>
        <CardContent v-else><p class="py-8 text-center text-muted-foreground">{{ $t('investments.noInvestments') }}</p></CardContent>
      </Card>

      <Card>
        <CardHeader>
          <CardTitle>{{ $t('analytics.subscriptions') }}</CardTitle>
          <CardDescription>{{ $t('analytics.subscriptionsHint') }}</CardDescription>
        </CardHeader>
        <CardContent>
          <template v-if="subscriptionItems.length">
            <p class="mb-6 text-3xl font-semibold tracking-tight text-foreground tabular-nums">
              {{ money(subscriptionTotal) }} <span class="text-base font-normal text-muted-foreground">{{ $t('memberships.perMonth') }}</span>
            </p>
            <BarList :items="subscriptionItems" />
          </template>
          <p v-else class="py-8 text-center text-muted-foreground">{{ $t('memberships.noMemberships') }}</p>
        </CardContent>
      </Card>
    </div>
  </DashboardLayout>
</template>
