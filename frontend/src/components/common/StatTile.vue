<script setup lang="ts">
defineProps<{ label: string; value: string; hint?: string }>()
</script>

<template>
  <div class="min-w-0 rounded-2xl border border-border bg-card px-5 py-4 sm:px-6 sm:py-5">
    <p class="text-sm text-muted-foreground">{{ label }}</p>
    <p class="mt-1.5 truncate text-xl font-semibold tracking-tight text-foreground tabular-nums sm:text-2xl" :title="value">{{ value }}</p>
    <p v-if="hint" class="mt-1 truncate text-sm text-muted-foreground">{{ hint }}</p>
    <slot />
  </div>
</template>
