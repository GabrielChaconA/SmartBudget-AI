<script setup lang="ts">
import { ArrowLeftRight } from '@lucide/vue'
import { useMoney } from '@/composables/useMoney'

const { currency, toggleCurrency } = useMoney()
</script>

<template>
  <button
    type="button"
    class="inline-flex h-10 items-center gap-2 rounded-xl border border-border bg-card px-3.5 text-sm font-semibold text-foreground transition-colors hover:bg-muted"
    :aria-label="$t('common.changeCurrency', { currency })"
    :title="$t('common.changeCurrency', { currency })"
    @click="toggleCurrency"
  >
    <ArrowLeftRight class="size-4 text-primary" aria-hidden="true" />{{ currency }}
  </button>
</template>
