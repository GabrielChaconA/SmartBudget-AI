<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import axios from 'axios'
import ErrorNote from '@/components/common/ErrorNote.vue'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

const PRESETS = [5, 10, 20, -5, -10, -20]

const props = defineProps<{ isOpen: boolean; holding: any }>()
defineEmits<{ 'update:isOpen': [value: boolean] }>()

const customPercent = ref<number | ''>('')
const savedPercent = ref<number | null>(null)
const failed = ref(false)
const symbolName = computed(() => props.holding?.symbol || props.holding?.ticker || props.holding?.name || '')
const signed = (p: number) => `${p > 0 ? '+' : ''}${p}%`

watch(() => props.isOpen, () => {
  customPercent.value = ''
  savedPercent.value = null
  failed.value = false
})

const setAlert = async (percent: number) => {
  if (!percent || Number.isNaN(percent)) return
  failed.value = false
  savedPercent.value = null
  try {
    // El backend calcula el precio objetivo a partir del porcentaje.
    await axios.post('/api/investment-alerts', { symbol: symbolName.value, target_percent: percent })
    savedPercent.value = percent
  } catch {
    failed.value = true
  }
}
</script>

<template>
  <Dialog :open="isOpen" @update:open="$emit('update:isOpen', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('investments.alertFor', { name: symbolName }) }}</DialogTitle>
        <DialogDescription>{{ $t('investments.alertDesc') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="failed">{{ $t('common.error') }}</ErrorNote>
        <p v-if="savedPercent !== null" role="status" class="rounded-xl bg-accent px-3.5 py-2.5 text-sm text-accent-foreground">{{ $t('investments.alertSaved', { name: symbolName, percent: signed(savedPercent) }) }}</p>
        <div class="grid grid-cols-3 gap-2">
          <Button v-for="p in PRESETS" :key="p" variant="outline" :class="p > 0 ? 'text-primary' : 'text-destructive'" @click="setAlert(p)">{{ signed(p) }}</Button>
        </div>
        <form class="grid gap-2" @submit.prevent="setAlert(Number(customPercent))">
          <Label for="alert-percent">{{ $t('investments.alertCustom') }}</Label>
          <div class="flex gap-2"><Input id="alert-percent" v-model="customPercent" type="number" step="any" placeholder="15" /><Button type="submit" class="h-11" :disabled="!Number(customPercent)">{{ $t('common.save') }}</Button></div>
        </form>
      </div>
    </DialogContent>
  </Dialog>
</template>
