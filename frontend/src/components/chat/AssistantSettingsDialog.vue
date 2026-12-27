<script setup lang="ts">
import { ref, watch } from 'vue'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { aiChatService, type AiSettings } from '@/services/aiChat'

const props = defineProps<{ open: boolean; settings: AiSettings }>()
const emit = defineEmits<{ 'update:open': [value: boolean]; saved: [settings: AiSettings] }>()

const form = ref<AiSettings>({ ...props.settings })
const saving = ref(false)
const failed = ref(false)

watch(() => props.open, (open) => {
  if (open) {
    form.value = { ...props.settings }
    failed.value = false
  }
})

async function save() {
  saving.value = true
  failed.value = false
  try {
    emit('saved', await aiChatService.updateSettings({
      ai_enabled: form.value.ai_enabled,
      monthly_income: Number(form.value.monthly_income) || 0,
      payday: Number(form.value.payday),
      declared_debt: Number(form.value.declared_debt) || 0,
    }))
    emit('update:open', false)
  } catch {
    failed.value = true
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('chat.settings') }}</DialogTitle>
        <DialogDescription>{{ $t('chat.form.enabledHint') }}</DialogDescription>
      </DialogHeader>
      <form class="grid gap-5" @submit.prevent="save">
        <label class="flex items-start gap-3 rounded-xl border border-border p-4 text-sm">
          <input v-model="form.ai_enabled" type="checkbox" class="mt-0.5 size-4 accent-primary" />
          <span>{{ $t('chat.form.enabled') }}</span>
        </label>
        <label class="grid gap-2 text-sm font-medium">
          {{ $t('chat.form.income') }}
          <Input v-model="form.monthly_income" type="number" min="0" step="0.01" inputmode="decimal" />
        </label>
        <label class="grid gap-2 text-sm font-medium">
          {{ $t('chat.form.payday') }}
          <Input v-model="form.payday" type="number" min="1" max="31" step="1" required />
        </label>
        <label class="grid gap-2 text-sm font-medium">
          {{ $t('chat.form.debt') }}
          <Input v-model="form.declared_debt" type="number" min="0" step="0.01" inputmode="decimal" />
        </label>
        <p v-if="failed" role="alert" class="text-sm text-destructive">{{ $t('chat.errors.save') }}</p>
        <DialogFooter>
          <Button type="button" variant="outline" @click="emit('update:open', false)">{{ $t('chat.form.cancel') }}</Button>
          <Button type="submit" :disabled="saving">{{ $t('chat.form.save') }}</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
