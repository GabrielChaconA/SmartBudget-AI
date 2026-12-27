<script setup lang="ts">
import { ChartColumnIncreasing, ChevronDown, CreditCard, Sparkles, TrendingUp, Wallet } from '@lucide/vue'

const TOPICS = [
  { key: 'funds', icon: Wallet },
  { key: 'investments', icon: TrendingUp },
  { key: 'memberships', icon: CreditCard },
  { key: 'analytics', icon: ChartColumnIncreasing },
  { key: 'chat', icon: Sparkles },
]
</script>

<template>
  <div class="divide-y divide-border overflow-hidden rounded-2xl border border-border bg-card">
    <details v-for="(topic, i) in TOPICS" :key="topic.key" class="group" :open="i === 0">
      <summary class="flex min-h-16 list-none items-center gap-4 px-5 py-3 transition-colors hover:bg-muted/50 [&::-webkit-details-marker]:hidden">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"><component :is="topic.icon" class="size-5" aria-hidden="true" /></span>
        <span class="flex-1 font-semibold text-foreground">{{ $t(`support.topics.${topic.key}.title`) }}</span>
        <ChevronDown class="size-5 shrink-0 text-muted-foreground transition-transform group-open:rotate-180" aria-hidden="true" />
      </summary>
      <p class="px-5 pb-5 leading-relaxed text-muted-foreground sm:pl-[4.75rem]">{{ $t(`support.topics.${topic.key}.text`) }}</p>
    </details>
  </div>
</template>
