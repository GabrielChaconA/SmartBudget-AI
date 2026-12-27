<script setup lang="ts">
defineProps<{ icon: any; title: string; hint?: string }>()
</script>

<template>
  <div class="flex flex-col items-center justify-center px-6 py-10 text-center">
    <span class="mb-4 flex size-12 items-center justify-center rounded-2xl bg-accent text-accent-foreground">
      <component :is="icon" class="size-6" aria-hidden="true" />
    </span>
    <p class="text-base font-semibold text-foreground">{{ title }}</p>
    <p v-if="hint" class="mt-1 max-w-sm text-sm text-muted-foreground">{{ hint }}</p>
    <div v-if="$slots.default" class="mt-5"><slot /></div>
  </div>
</template>
