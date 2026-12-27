<script setup lang="ts">
import { computed, ref } from 'vue'
import { Plus, Wallet } from '@lucide/vue'
import EmptyState from '@/components/common/EmptyState.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import { Button } from '@/components/ui/button'
import { Card } from '@/components/ui/card'
import { useUser } from '@/composables/useUser'
import CreateFundModal from './CreateFundModal.vue'
import FundCard from './FundCard.vue'
import FundDetailsModal from './FundDetailsModal.vue'

const { user } = useUser()
const isCreateModalOpen = ref(false)
const isDetailsModalOpen = ref(false)
const selectedFund = ref<any>(null)
const funds = computed(() => (user.value?.funds || []).slice(0, 4))

const open = (fund: any) => {
  selectedFund.value = fund
  isDetailsModalOpen.value = true
}
</script>

<template>
  <section class="flex flex-col gap-3">
    <SectionTitle :title="$t('funds.title')" :to="funds.length ? '/funds' : undefined" :link-label="$t('common.seeAll')" />
    <div v-if="funds.length" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <FundCard v-for="fund in funds" :key="fund.id" :fund="fund" @select="open(fund)" />
    </div>
    <Card v-else>
      <EmptyState :icon="Wallet" :title="$t('funds.noFunds')" :hint="$t('funds.noFundsHint')">
        <Button @click="isCreateModalOpen = true"><Plus />{{ $t('funds.newFund') }}</Button>
      </EmptyState>
    </Card>
    <CreateFundModal v-model:open="isCreateModalOpen" />
    <FundDetailsModal v-model:open="isDetailsModalOpen" :fund="selectedFund" />
  </section>
</template>
