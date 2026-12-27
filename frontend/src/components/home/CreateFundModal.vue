<script setup lang="ts">
import { ref, computed } from 'vue'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
  DialogFooter,
} from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useUser } from '@/composables/useUser'
import ErrorNote from '@/components/common/ErrorNote.vue'
import { formatCurrency } from '@/lib/data'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { createFund, freeMoney, user } = useUser()
const name = ref('')
const balance = ref(0)
const icon = ref('📦')
const isSubmitting = ref(false)
const failed = ref(false)

const isOverLimit = computed(() => balance.value > freeMoney.value)

const handleCreate = async () => {
  if (!name.value || balance.value < 0 || isOverLimit.value) return
  isSubmitting.value = true
  failed.value = false
  const success = await createFund({
    name: name.value,
    balance: Number(balance.value) || 0,
    color: '#22c55e',
    icon: icon.value,
  })
  isSubmitting.value = false
  if (success) {
    name.value = ''
    balance.value = 0
    icon.value = '📦'
    emit('update:open', false)
  } else {
    failed.value = true
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('funds.newFund') }}</DialogTitle>
        <DialogDescription>{{ $t('funds.newFundDesc') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="failed">{{ $t('common.error') }}</ErrorNote>
        <div class="grid grid-cols-[4.5rem_1fr] gap-3">
          <div class="grid gap-2">
            <Label for="icon">{{ $t('funds.icon') }}</Label>
            <Input id="icon" v-model="icon" class="text-center text-xl md:text-xl" maxlength="5" />
          </div>
          <div class="grid gap-2">
            <Label for="name">{{ $t('funds.fundName') }}</Label>
            <Input id="name" v-model="name" :placeholder="$t('funds.namePlaceholder')" />
          </div>
        </div>
        <div class="grid gap-2">
          <Label for="balance">{{ $t('funds.initialBalance') }}</Label>
          <Input id="balance" v-model="balance" type="number" inputmode="decimal" min="0" step="0.01" :aria-invalid="isOverLimit" />
          <p :class="['text-xs', isOverLimit ? 'text-destructive' : 'text-muted-foreground']">
            {{ $t(isOverLimit ? 'funds.overFree' : 'funds.freeAvailable', { amount: formatCurrency(freeMoney, user?.currency) }) }}
          </p>
        </div>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="isSubmitting || !name.trim() || isOverLimit" @click="handleCreate">{{ $t('funds.create') }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
