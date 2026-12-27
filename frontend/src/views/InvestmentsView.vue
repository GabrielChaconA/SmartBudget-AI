<script setup lang="ts">
import { computed, ref } from 'vue'
import { Bell, ChartNoAxesCombined, Pencil, Plus, RefreshCw, TrendingUp } from '@lucide/vue'
import AddInvestmentModal from '@/components/AddInvestmentModal.vue'
import AssetLogo from '@/components/AssetLogo.vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import EditInvestmentModal from '@/components/EditInvestmentModal.vue'
import InvestmentAlertModal from '@/components/InvestmentAlertModal.vue'
import ChangeText from '@/components/common/ChangeText.vue'
import CurrencyToggle from '@/components/common/CurrencyToggle.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import ErrorNote from '@/components/common/ErrorNote.vue'
import HideButton from '@/components/common/HideButton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import TrendChart from '@/components/common/TrendChart.vue'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { useInvestments } from '@/composables/useInvestments'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { dayChangeOf, portfolioHistory } from '@/lib/history'
import { categoryIcons } from '@/lib/investments'

const { user, isItemVisible } = useUser()
const { activeCategories, activeHoldings, allHoldings, isLoading, isError, lastUpdate, fetchData } = useInvestments()
const { currency, money } = useMoney()

const activeCat = ref('all')
const isAddModalOpen = ref(false)
const isEditModalOpen = ref(false)
const isAlertModalOpen = ref(false)
const investmentToEdit = ref<any>(null)
const holdingForAlert = ref<any>(null)

const visible = computed(() => isItemVisible('invest_total'))
const category = computed(() => activeCategories.value.find((c) => c.id === activeCat.value)!)
const holdings = computed(() =>
  [...(activeCat.value === 'all' ? allHoldings.value : activeHoldings.value[activeCat.value] || [])].sort((a, b) => b.value - a.value),
)
const history = computed(() => portfolioHistory(holdings.value, 180))
const dayChange = computed(() => holdings.value.reduce((sum, h) => sum + dayChangeOf(h), 0))

const openEdit = (h: any) => {
  investmentToEdit.value = user.value?.investments?.find((i: any) => i.id === h.id) ?? null
  isEditModalOpen.value = !!investmentToEdit.value
}
const openAlert = (h: any) => {
  holdingForAlert.value = h
  isAlertModalOpen.value = true
}
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6 sm:gap-8">
      <PageHeader :title="$t('investments.title')" :subtitle="$t('investments.subtitle')">
        <CurrencyToggle />
        <Button variant="outline" size="icon" :disabled="isLoading" :aria-label="$t('common.refresh')" :title="$t('common.refresh')" @click="fetchData(user)">
          <RefreshCw :class="['size-4', isLoading ? 'animate-spin' : '']" />
        </Button>
        <Button @click="isAddModalOpen = true"><Plus />{{ $t('investments.add') }}</Button>
      </PageHeader>

      <ErrorNote v-if="isError">{{ $t('investments.fetchError') }}</ErrorNote>

      <div role="group" :aria-label="$t('investments.byCategory')" class="-mx-4 flex snap-x scroll-px-4 gap-3 overflow-x-auto px-4 pb-1 sm:mx-0 sm:grid sm:grid-cols-5 sm:overflow-visible sm:px-0 sm:pb-0">
        <button
          v-for="cat in activeCategories" :key="cat.id" type="button" :aria-pressed="activeCat === cat.id"
          :class="[
            'w-40 shrink-0 snap-start rounded-2xl border p-4 text-left transition-colors sm:w-auto sm:min-w-0',
            activeCat === cat.id ? 'border-primary bg-accent' : 'border-border bg-card hover:border-primary/60',
          ]"
          @click="activeCat = cat.id"
        >
          <span class="flex items-center gap-2 text-sm font-medium text-muted-foreground">
            <component :is="categoryIcons[cat.id]" class="size-4 shrink-0" aria-hidden="true" /><span class="truncate">{{ $t(`investments.categories.${cat.id}`) }}</span>
          </span>
          <span class="mt-2 block truncate text-lg font-semibold text-foreground tabular-nums">{{ visible ? money(cat.value) : '••••••' }}</span>
          <ChangeText class="mt-0.5 text-xs" :percent="cat.returnPercent" />
        </button>
      </div>

      <Card v-if="holdings.length" class="gap-6 px-5 sm:px-6">
        <div class="flex flex-wrap items-start justify-between gap-x-10 gap-y-4">
          <div>
            <p class="flex items-center gap-1 text-sm text-muted-foreground">
              {{ activeCat === 'all' ? $t('investments.totalValue') : $t(`investments.categories.${activeCat}`) }}<HideButton item="invest_total" />
            </p>
            <p class="text-3xl font-semibold tracking-tight text-foreground tabular-nums sm:text-4xl">{{ visible ? money(category.value) : '••••••' }}</p>
            <p v-if="lastUpdate" class="mt-2 text-xs text-muted-foreground">{{ $t('investments.lastUpdate') }} {{ lastUpdate.toLocaleTimeString() }}</p>
          </div>
          <dl class="grid grid-cols-2 gap-x-8 gap-y-3 text-sm">
            <div>
              <dt class="text-muted-foreground">{{ $t('investments.totalReturn') }}</dt>
              <dd class="mt-1"><ChangeText :percent="category.returnPercent" :amount="visible ? category.value - category.investedValue : undefined" /></dd>
            </div>
            <div>
              <dt class="text-muted-foreground">{{ $t('investments.dayChange') }}</dt>
              <dd class="mt-1"><ChangeText :percent="category.dayPercent" :amount="visible ? dayChange : undefined" /></dd>
            </div>
          </dl>
        </div>
        <figure>
          <div class="h-56 sm:h-64"><TrendChart :points="history" :hidden="!visible" :label="$t('investments.chartLabel')" /></div>
          <figcaption class="mt-2 text-xs text-muted-foreground">{{ $t('investments.chartNote') }}</figcaption>
        </figure>
      </Card>

      <section class="flex flex-col gap-3">
        <SectionTitle :title="$t('investments.holdings')">
          <Button v-if="activeCat !== 'all'" as-child variant="outline" size="sm">
            <RouterLink :to="{ path: '/market-gainers', query: { category: activeCat } }"><ChartNoAxesCombined />{{ $t('investments.viewMarket') }}</RouterLink>
          </Button>
        </SectionTitle>
        <Card class="py-0 sm:py-0">
          <ul v-if="holdings.length" class="divide-y divide-border">
            <li v-for="h in holdings" :key="h.id" class="flex items-center gap-3 px-4 py-4 sm:gap-4 sm:px-6">
              <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground">
                <AssetLogo :symbol="h.ticker" :fallback-icon="categoryIcons[h.type || 'all']" />
              </span>
              <div class="min-w-0 flex-1">
                <p class="truncate font-semibold text-foreground">{{ h.name }}</p>
                <p class="flex items-center gap-x-1.5 text-xs text-muted-foreground">
                  <span class="max-sm:sr-only">{{ $t('common.today') }}</span><ChangeText :percent="h.dayPercent ?? 0" />
                </p>
              </div>
              <div class="text-right">
                <p class="font-semibold text-foreground tabular-nums">{{ visible ? money(h.value) : '••••••' }}</p>
                <ChangeText class="text-xs" :percent="h.returnPercent" :amount="visible ? h.value - h.investedValue : undefined" />
              </div>
              <div class="flex flex-col sm:flex-row sm:gap-1">
                <Button variant="ghost" size="icon-sm" class="text-muted-foreground" :aria-label="$t('investments.alertFor', { name: h.name })" :title="$t('investments.alert')" @click="openAlert(h)"><Bell /></Button>
                <Button variant="ghost" size="icon-sm" class="text-muted-foreground" :aria-label="$t('investments.manageOf', { name: h.name })" :title="$t('common.manage')" @click="openEdit(h)"><Pencil /></Button>
              </div>
            </li>
          </ul>
          <EmptyState v-else :icon="TrendingUp" :title="$t('investments.noInvestments')" :hint="$t('investments.noInvestmentsHint')">
            <Button @click="isAddModalOpen = true"><Plus />{{ $t('investments.addInvestment') }}</Button>
          </EmptyState>
        </Card>
      </section>
    </div>

    <AddInvestmentModal v-model:open="isAddModalOpen" :initial-category="activeCat !== 'all' ? activeCat : undefined" :default-currency="currency" />
    <EditInvestmentModal v-model:open="isEditModalOpen" :investment="investmentToEdit" />
    <InvestmentAlertModal v-model:is-open="isAlertModalOpen" :holding="holdingForAlert" />
  </DashboardLayout>
</template>
