<script setup lang="ts">
import { computed } from 'vue'
import { Eye, EyeOff } from '@lucide/vue'
import { useUser } from '@/composables/useUser'

/** Oculta o muestra los montos de un bloque; sin `item`, los de toda la app. */
const props = defineProps<{ item?: string }>()
const { isBalancesVisible, toggleBalances, isItemVisible, toggleItemVisibility } = useUser()
const visible = computed(() => (props.item ? isItemVisible(props.item) : isBalancesVisible.value))
const toggle = () => (props.item ? toggleItemVisibility(props.item) : toggleBalances())
</script>

<template>
  <button
    type="button"
    class="inline-flex size-9 shrink-0 items-center justify-center rounded-lg opacity-70 transition hover:bg-current/10 hover:opacity-100"
    :aria-label="$t(visible ? 'common.hideAmounts' : 'common.showAmounts')"
    :title="$t(visible ? 'common.hideAmounts' : 'common.showAmounts')"
    @click.stop="toggle"
  >
    <Eye v-if="visible" class="size-4.5" /><EyeOff v-else class="size-4.5" />
  </button>
</template>
