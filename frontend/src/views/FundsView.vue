<script setup lang="ts">
import { computed, ref } from 'vue'
import { Plus, Search, Wallet } from '@lucide/vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import CurrencyToggle from '@/components/common/CurrencyToggle.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import StatTile from '@/components/common/StatTile.vue'
import CreateFundModal from '@/components/home/CreateFundModal.vue'
import FundCard from '@/components/home/FundCard.vue'
import FundDetailsModal from '@/components/home/FundDetailsModal.vue'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'

const { user, freeMoney, totalFundsAmount } = useUser()
const { money } = useMoney()
const searchQuery = ref('')
const isCreateModalOpen = ref(false)
const isDetailsModalOpen = ref(false)
const selectedFund = ref<any>(null)

const open = (fund: any) => {
  selectedFund.value = fund
  isDetailsModalOpen.value = true
}
const funds = computed(() => user.value?.funds || [])
const filteredFunds = computed(() =>
  funds.value.filter((f: any) => f.name.toLowerCase().includes(searchQuery.value.trim().toLowerCase())),
)
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6 sm:gap-8">
      <PageHeader :title="$t('funds.title')" :subtitle="$t('funds.subtitle')">
        <CurrencyToggle />
        <Button @click="isCreateModalOpen = true"><Plus />{{ $t('funds.newFund') }}</Button>
      </PageHeader>

      <div class="grid grid-cols-2 gap-4 lg:grid-cols-3">
        <StatTile :label="$t('netWorth.inFunds')" :value="money(totalFundsAmount)" />
        <StatTile :label="$t('netWorth.freeMoney')" :value="money(freeMoney)" />
        <StatTile class="col-span-2 lg:col-span-1" :label="$t('funds.count')" :value="String(funds.length)" />
      </div>

      <template v-if="funds.length">
        <div class="relative w-full sm:max-w-sm">
          <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
          <Input v-model="searchQuery" type="search" :placeholder="$t('funds.search')" :aria-label="$t('funds.search')" class="pl-10" />
        </div>
        <div v-if="filteredFunds.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          <FundCard v-for="fund in filteredFunds" :key="fund.id" :fund="fund" @select="open(fund)" />
        </div>
        <p v-else class="py-10 text-center text-muted-foreground">{{ $t('common.noResults', { query: searchQuery }) }}</p>
      </template>
      <Card v-else>
        <EmptyState :icon="Wallet" :title="$t('funds.noFunds')" :hint="$t('funds.noFundsHint')">
          <Button @click="isCreateModalOpen = true"><Plus />{{ $t('funds.newFund') }}</Button>
        </EmptyState>
      </Card>
    </div>

    <CreateFundModal v-model:open="isCreateModalOpen" />
    <FundDetailsModal v-model:open="isDetailsModalOpen" :fund="selectedFund" />
  </DashboardLayout>
</template>
