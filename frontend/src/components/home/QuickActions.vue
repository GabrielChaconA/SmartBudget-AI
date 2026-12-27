<script setup lang="ts">
import { ref } from 'vue'
import { CirclePlus, CreditCard, Sparkles, TrendingUp, Wallet } from '@lucide/vue'
import { useRouter } from 'vue-router'
import AddInvestmentModal from '@/components/AddInvestmentModal.vue'
import AddSubscriptionModal from '@/components/AddSubscriptionModal.vue'
import AddMoneyModal from './AddMoneyModal.vue'
import CreateFundModal from './CreateFundModal.vue'

const router = useRouter()
const opened = ref<string | null>(null)

const actions = [
  { id: 'money', icon: CirclePlus },
  { id: 'fund', icon: Wallet },
  { id: 'investment', icon: TrendingUp },
  { id: 'subscription', icon: CreditCard },
  { id: 'ask', icon: Sparkles },
]
const run = (id: string) => (id === 'ask' ? router.push('/chat') : (opened.value = id))
const close = (open: boolean) => { if (!open) opened.value = null }
</script>

<template>
  <nav :aria-label="$t('home.quickActions')" class="grid grid-cols-5 gap-1 sm:gap-3">
    <button
      v-for="a in actions" :key="a.id" type="button"
      class="group flex min-w-0 flex-col items-center gap-2 rounded-2xl px-0.5 py-3 text-center transition-colors sm:flex-row sm:gap-3 sm:border sm:border-border sm:bg-card sm:px-4 sm:py-3.5 sm:text-left sm:hover:border-primary/60"
      @click="run(a.id)"
    >
      <span class="flex size-12 shrink-0 items-center justify-center rounded-full bg-accent text-accent-foreground transition-colors group-hover:bg-primary group-hover:text-primary-foreground sm:size-10">
        <component :is="a.icon" class="size-5" aria-hidden="true" />
      </span>
      <span class="text-xs leading-tight font-medium text-foreground lg:text-sm">{{ $t(`home.actions.${a.id}`) }}</span>
    </button>
  </nav>
  <AddMoneyModal :open="opened === 'money'" @update:open="close" />
  <CreateFundModal :open="opened === 'fund'" @update:open="close" />
  <AddInvestmentModal :open="opened === 'investment'" @update:open="close" />
  <AddSubscriptionModal :open="opened === 'subscription'" @update:open="close" />
</template>
