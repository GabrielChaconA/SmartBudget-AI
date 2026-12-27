<script setup lang="ts">
import { computed } from 'vue'
import { ChevronRight, Wallet } from '@lucide/vue'
import HideButton from '@/components/common/HideButton.vue'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'

const props = defineProps<{ fund: any }>()
defineEmits<{ select: [] }>()

const { isItemVisible, totalFundsAmount } = useUser()
const { money } = useMoney()
const id = computed(() => `fund_${props.fund.id}`)
const share = computed(() => (totalFundsAmount.value > 0 ? (parseFloat(props.fund.balance) / totalFundsAmount.value) * 100 : 0))
</script>

<template>
  <div class="group relative flex flex-col rounded-2xl border border-border bg-card p-5 transition-colors hover:border-primary/60">
    <div class="flex items-center gap-3">
      <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground">
        <span v-if="fund.icon" class="text-xl leading-none">{{ fund.icon }}</span><Wallet v-else class="size-5" />
      </span>
      <!-- El botón cubre toda la tarjeta; "ocultar" queda por encima. -->
      <button type="button" class="min-w-0 flex-1 truncate text-left text-sm font-medium text-muted-foreground after:absolute after:inset-0 after:rounded-2xl" @click="$emit('select')">
        {{ fund.name }}
      </button>
      <HideButton :item="id" class="relative z-10 -mr-1.5" />
    </div>
    <p class="mt-4 truncate text-2xl font-semibold tracking-tight text-foreground tabular-nums">
      {{ isItemVisible(id) ? money(parseFloat(fund.balance)) : '••••••' }}
    </p>
    <div class="mt-4 h-1.5 bg-muted" aria-hidden="true"><div class="h-full rounded-r-sm bg-primary" :style="{ width: `${share}%` }" /></div>
    <p class="mt-2 flex items-center justify-between text-xs text-muted-foreground">
      {{ $t('funds.shareOfFunds', { percent: Math.round(share) }) }}<ChevronRight class="size-4 transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
    </p>
  </div>
</template>
