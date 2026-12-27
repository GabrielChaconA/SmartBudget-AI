<script setup lang="ts">
import { computed, ref } from 'vue'
import { CreditCard, Plus, Search } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import AddSubscriptionModal from '@/components/AddSubscriptionModal.vue'
import AssetLogo from '@/components/AssetLogo.vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import CurrencyToggle from '@/components/common/CurrencyToggle.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import StatTile from '@/components/common/StatTile.vue'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { cycleMonths, isActive, monthlyCost, nextCharge } from '@/lib/subscriptions'

const { user } = useUser()
const { money, shortDate } = useMoney()
const { t } = useI18n()
const isAddModalOpen = ref(false)
const searchQuery = ref('')

const memberships = computed(() =>
  (user.value?.subscriptions || [])
    .map((s: any) => ({
      id: s.id,
      name: s.name || '',
      active: isActive(s),
      amount: parseFloat(s.amount) || 0,
      monthly: monthlyCost(s),
      months: cycleMonths(s.billing_cycle),
      next: nextCharge(s),
    }))
    .sort((a: any, b: any) => (a.next?.getTime() ?? Infinity) - (b.next?.getTime() ?? Infinity)),
)
const active = computed(() => memberships.value.filter((m: any) => m.active))
const next = computed(() => active.value.find((m: any) => m.next))
const monthlyTotal = computed(() => active.value.reduce((sum: number, m: any) => sum + m.monthly, 0))

const groups = computed(() => {
  const found = memberships.value.filter((m: any) => m.name.toLowerCase().includes(searchQuery.value.trim().toLowerCase()))
  return [
    { key: 'active', items: found.filter((m: any) => m.active) },
    { key: 'inactive', items: found.filter((m: any) => !m.active) },
  ].filter((g) => g.items.length)
})
const cycleLabel = (months: number) => t(`memberships.cycles.${months}`)
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6 sm:gap-8">
      <PageHeader :title="$t('memberships.title')" :subtitle="$t('memberships.subtitle')">
        <CurrencyToggle />
        <Button @click="isAddModalOpen = true"><Plus />{{ $t('memberships.add') }}</Button>
      </PageHeader>

      <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
        <StatTile :label="$t('memberships.monthlyCost')" :value="money(monthlyTotal)" />
        <StatTile :label="$t('memberships.activeCount')" :value="String(active.length)" />
        <StatTile
          class="col-span-2 lg:col-span-1" :label="$t('memberships.nextCharge')"
          :value="next ? next.name : '—'" :hint="next ? `${money(next.amount)} · ${shortDate(next.next)}` : undefined"
        />
      </div>

      <template v-if="memberships.length">
        <div class="relative w-full sm:max-w-sm">
          <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input v-model="searchQuery" type="search" :placeholder="$t('memberships.search')" :aria-label="$t('memberships.search')" class="pl-10" />
        </div>

        <section v-for="g in groups" :key="g.key" class="flex flex-col gap-3">
          <SectionTitle :title="$t(`memberships.${g.key}`)"><span class="text-sm text-muted-foreground">{{ g.items.length }}</span></SectionTitle>
          <Card class="py-0 sm:py-0">
            <ul class="divide-y divide-border">
              <li v-for="m in g.items" :key="m.id" :class="['flex items-center gap-4 px-5 py-4 sm:px-6', m.active ? '' : 'opacity-60']">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground"><AssetLogo :symbol="m.name" :fallback-icon="CreditCard" /></span>
                <div class="min-w-0 flex-1">
                  <p class="truncate font-semibold text-foreground">{{ m.name }}</p>
                  <p v-if="m.next && m.active" class="text-sm text-muted-foreground">{{ $t('memberships.renewsOn') }} {{ shortDate(m.next) }}</p>
                </div>
                <div class="text-right">
                  <p class="font-semibold text-foreground tabular-nums">{{ money(m.amount) }}</p>
                  <p class="text-xs text-muted-foreground">{{ cycleLabel(m.months) }}</p>
                </div>
              </li>
            </ul>
          </Card>
        </section>
        <p v-if="!groups.length" class="py-10 text-center text-muted-foreground">{{ $t('common.noResults', { query: searchQuery }) }}</p>
      </template>
      <Card v-else>
        <EmptyState :icon="CreditCard" :title="$t('memberships.noMemberships')" :hint="$t('memberships.noMembershipsHint')">
          <Button @click="isAddModalOpen = true"><Plus />{{ $t('memberships.addMembership') }}</Button>
        </EmptyState>
      </Card>
    </div>
    <AddSubscriptionModal v-model:open="isAddModalOpen" />
  </DashboardLayout>
</template>
