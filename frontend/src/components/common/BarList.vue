<script setup lang="ts">
import { computed } from 'vue'

/** Barras horizontales ordenadas. Con `total`, cada barra es su parte del total. Los valores negativos crecen hacia la izquierda del cero. */
const props = defineProps<{ items: { label: string; value: number; display: string; hint?: string }[]; total?: number }>()

const max = computed(() => props.total || Math.max(0, ...props.items.map((i) => i.value)))
const min = computed(() => Math.min(0, ...props.items.map((i) => i.value)))
const span = computed(() => max.value - min.value || 1)
const zero = computed(() => (-min.value / span.value) * 100)
const barStyle = (value: number) => {
  const width = (Math.abs(value) / span.value) * 100
  return { left: `${value < 0 ? zero.value - width : zero.value}%`, width: `${width}%` }
}
</script>

<template>
  <ul class="flex flex-col gap-4">
    <li v-for="item in items" :key="item.label" :title="`${item.label}: ${item.display}`" class="group">
      <div class="mb-2 flex items-baseline justify-between gap-4 text-sm">
        <span class="min-w-0 truncate text-muted-foreground group-hover:text-foreground">{{ item.label }}</span>
        <span class="shrink-0 font-semibold text-foreground tabular-nums">
          {{ item.display }}<span v-if="item.hint" class="ml-2 font-normal text-muted-foreground">{{ item.hint }}</span>
        </span>
      </div>
      <div class="relative h-2.5 bg-muted" aria-hidden="true">
        <span
          :class="['absolute inset-y-0 min-w-0.5 transition-[width]', item.value < 0 ? 'rounded-l-sm bg-destructive' : 'rounded-r-sm bg-primary']"
          :style="barStyle(item.value)"
        />
        <span v-if="min < 0" class="absolute -inset-y-1 w-px bg-muted-foreground/60" :style="{ left: `${zero}%` }" />
      </div>
    </li>
  </ul>
</template>
