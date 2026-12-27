<script setup lang="ts">
defineProps<{
  options: { value: string; label: string; icon?: any }[]
  label: string
  block?: boolean
}>()
const model = defineModel<string>({ required: true })
</script>

<template>
  <div role="group" :aria-label="label" :class="['rounded-xl bg-muted p-1', block ? 'flex w-full' : 'inline-flex']">
    <button
      v-for="o in options"
      :key="o.value"
      type="button"
      :aria-pressed="model === o.value"
      :class="[
        'inline-flex h-9 items-center justify-center gap-2 rounded-lg px-3 text-sm font-medium whitespace-nowrap transition-colors',
        block ? 'flex-1' : '',
        model === o.value ? 'bg-background text-foreground shadow-sm ring-1 ring-border' : 'text-muted-foreground hover:text-foreground',
      ]"
      @click="model = o.value"
    >
      <component :is="o.icon" v-if="o.icon" class="size-4" aria-hidden="true" />
      {{ o.label }}
    </button>
  </div>
</template>
