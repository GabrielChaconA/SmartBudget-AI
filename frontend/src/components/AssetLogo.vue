<script setup lang="ts">
import { computed } from 'vue'
import { getAssetLogo } from '@/utils/assetLogos'

const props = defineProps<{
  symbol: string
  fallbackIcon?: any // Lucide icon component or similar
}>()

const logoData = computed(() => getAssetLogo(props.symbol))
// Los logos casi negros (Apple, Uber) no se ven sobre fondo oscuro: usan el color del texto.
const fill = computed(() => {
  const n = parseInt(logoData.value?.hex ?? '0', 16)
  const light = 0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)
  return light < 40 ? 'currentColor' : `#${logoData.value?.hex}`
})
</script>

<template>
  <template v-if="logoData">
    <svg 
      role="img" 
      viewBox="0 0 24 24" 
      xmlns="http://www.w3.org/2000/svg"
      class="size-5"
      :style="{ fill }"
    >
      <title>{{ logoData.title }}</title>
      <path :d="logoData.path" />
    </svg>
  </template>
  <template v-else-if="fallbackIcon">
    <component :is="fallbackIcon" class="size-5" />
  </template>
</template>
