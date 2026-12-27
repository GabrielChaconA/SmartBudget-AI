<script setup lang="ts">
import { TrendingUp } from '@lucide/vue'
import { cn } from '@/lib/utils'

withDefaults(defineProps<{ class?: string; showWordmark?: boolean }>(), { showWordmark: true })
</script>

<template>
  <div :class="cn('flex items-center gap-2.5', $props.class)">
    <span class="flex size-9 shrink-0 items-center justify-center rounded-xl bg-primary text-primary-foreground">
      <TrendingUp class="size-5" stroke-width="2.5" aria-hidden="true" />
    </span>
    <span v-if="showWordmark" class="text-base font-semibold tracking-tight whitespace-nowrap text-foreground">
      SmartBudget <span class="text-primary">AI</span>
    </span>
  </div>
</template>
