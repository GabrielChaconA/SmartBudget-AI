<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import DashboardLayout from '@/components/DashboardLayout.vue'
import HideButton from '@/components/common/HideButton.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import AiInsightCard from '@/components/home/AiInsightCard.vue'
import InvestmentsCard from '@/components/home/InvestmentsCard.vue'
import NetWorthCard from '@/components/home/NetWorthCard.vue'
import QuickActions from '@/components/home/QuickActions.vue'
import SummaryCards from '@/components/home/SummaryCards.vue'
import UpcomingPayments from '@/components/home/UpcomingPayments.vue'
import { useUser } from '@/composables/useUser'

const { user } = useUser()
const { t } = useI18n()

const greeting = computed(() => {
  const hour = new Date().getHours()
  const name = user.value?.name?.split(' ')[0] || t('home.greetingGuest')
  return `${t(hour < 12 ? 'home.morning' : hour < 19 ? 'home.afternoon' : 'home.evening')}, ${name}`
})
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6 sm:gap-8">
      <PageHeader :title="greeting" :subtitle="$t('home.subtitle')"><HideButton /></PageHeader>
      <NetWorthCard />
      <QuickActions />
      <div class="grid grid-cols-1 items-start gap-6 lg:grid-cols-3 lg:gap-8">
        <div class="flex min-w-0 flex-col gap-6 sm:gap-8 lg:col-span-2">
          <SummaryCards />
          <InvestmentsCard />
        </div>
        <div class="flex min-w-0 flex-col gap-6 sm:gap-8">
          <UpcomingPayments />
          <AiInsightCard />
        </div>
      </div>
    </div>
  </DashboardLayout>
</template>
