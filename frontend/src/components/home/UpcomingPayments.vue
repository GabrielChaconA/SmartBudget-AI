<script setup lang="ts">
import { computed } from 'vue'
import { CalendarCheck, CreditCard } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import AssetLogo from '@/components/AssetLogo.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import { Card } from '@/components/ui/card'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { isActive, nextCharge } from '@/lib/subscriptions'

const { user } = useUser()
const { money, shortDate } = useMoney()
const { t } = useI18n()

const payments = computed(() => {
  const today = new Date().setHours(0, 0, 0, 0)
  return (user.value?.subscriptions || [])
    .filter(isActive)
    .map((s: any) => ({ id: s.id, name: s.name, amount: parseFloat(s.amount), date: nextCharge(s) }))
    .filter((p: any) => p.date)
    .sort((a: any, b: any) => a.date - b.date)
    .slice(0, 5)
    .map((p: any) => ({ ...p, days: Math.round((p.date.getTime() - today) / 86400000) }))
})
const when = (days: number) => (days === 0 ? t('upcomingPayments.today') : days === 1 ? t('upcomingPayments.tomorrow') : t('upcomingPayments.inDays', { days }))
</script>

<template>
  <section class="flex flex-col gap-3">
    <SectionTitle :title="$t('upcomingPayments.title')" to="/memberships" :link-label="$t('common.seeAll')" />
    <Card class="py-0 sm:py-0">
      <ul v-if="payments.length" class="divide-y divide-border">
        <li v-for="p in payments" :key="p.id" class="flex items-center gap-3 px-5 py-4">
          <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground">
            <AssetLogo :symbol="p.name" :fallback-icon="CreditCard" />
          </span>
          <span class="min-w-0 flex-1">
            <span class="block truncate font-medium text-foreground">{{ p.name }}</span>
            <span class="block text-xs text-muted-foreground" :title="shortDate(p.date)">{{ when(p.days) }}</span>
          </span>
          <span class="font-semibold text-foreground tabular-nums">{{ money(p.amount) }}</span>
        </li>
      </ul>
      <EmptyState v-else :icon="CalendarCheck" :title="$t('upcomingPayments.noPayments')" :hint="$t('upcomingPayments.hint')" />
    </Card>
  </section>
</template>
