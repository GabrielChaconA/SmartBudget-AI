<script setup lang="ts">
import { ArrowDownRight, ArrowUpRight, Minus } from '@lucide/vue'
import { useMoney } from '@/composables/useMoney'

/** Variación con flecha y signo: el color nunca es la única pista. */
defineProps<{ percent: number; amount?: number }>()
const { percent: formatPercent, signedMoney } = useMoney()
</script>

<template>
  <span
    :class="[
      'inline-flex items-center gap-1 font-medium whitespace-nowrap tabular-nums',
      percent > 0 ? 'text-primary' : percent < 0 ? 'text-destructive' : 'text-muted-foreground',
    ]"
  >
    <component :is="percent > 0 ? ArrowUpRight : percent < 0 ? ArrowDownRight : Minus" class="size-3.5 shrink-0" aria-hidden="true" />
    {{ formatPercent(percent) }}<template v-if="amount !== undefined"> ({{ signedMoney(amount) }})</template>
  </span>
</template>
