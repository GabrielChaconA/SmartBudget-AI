<script setup lang="ts">
import { ChevronRight } from '@lucide/vue'

defineProps<{ title: string; to?: string; linkLabel?: string }>()
</script>

<template>
  <div class="flex min-h-9 items-center justify-between gap-4">
    <h2 class="text-lg font-semibold tracking-tight text-foreground">{{ title }}</h2>
    <RouterLink v-if="to" :to="to" class="inline-flex items-center gap-1 text-sm font-medium text-primary hover:underline">
      {{ linkLabel }}<ChevronRight class="size-4" aria-hidden="true" />
    </RouterLink>
    <slot />
  </div>
</template>
