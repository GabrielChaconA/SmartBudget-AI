<script setup lang="ts">
import { ChevronDown } from '@lucide/vue'

defineOptions({ inheritAttrs: false })
defineProps<{ options: { value: string; label: string }[] }>()
const model = defineModel<string>()
</script>

<template>
  <div class="relative">
    <select
      v-model="model"
      v-bind="$attrs"
      class="h-11 w-full appearance-none rounded-xl border border-input bg-transparent px-3.5 pr-10 text-base outline-none focus-visible:border-ring focus-visible:ring-3 focus-visible:ring-ring/50 md:text-sm dark:bg-input/30"
    >
      <option v-for="o in options" :key="o.value" :value="o.value" class="bg-popover text-popover-foreground">{{ o.label }}</option>
    </select>
    <ChevronDown class="pointer-events-none absolute top-1/2 right-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
  </div>
</template>
