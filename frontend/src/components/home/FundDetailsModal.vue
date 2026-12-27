<script setup lang="ts">
import { ref, computed, watch } from 'vue'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { useUser } from '@/composables/useUser'
import { formatCurrency } from '@/lib/data'
import { useI18n } from 'vue-i18n'
import { ArrowDownToLine, ArrowUpFromLine, Plus, Trash2 } from '@lucide/vue'
import ErrorNote from '@/components/common/ErrorNote.vue'
import SegmentedControl from '@/components/common/SegmentedControl.vue'

const props = defineProps<{
  open: boolean
  fund: any | null
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { updateFund, allocateFund, deleteAllocation, user, freeMoney } = useUser()

const isAddingAllocation = ref(false)
const allocName = ref('')
const allocIcon = ref('')
const allocAmount = ref(0)
const isSubmitting = ref(false)
const errorMessage = ref('')

// El foco va al diálogo y no a la tarjeta de saldo, que parecería seleccionada dos veces.
const focusDialog = (event: Event) => {
  event.preventDefault()
  ;(event.target as HTMLElement | null)?.focus()
}

// Transfer state
const { t } = useI18n()
const transferMode = ref('add')
const transferModes = computed(() => [
  { value: 'add', label: t('funds.deposit'), icon: ArrowDownToLine },
  { value: 'withdraw', label: t('funds.withdraw'), icon: ArrowUpFromLine },
])
const transferAmount = ref<number | ''>('')
const transferError = ref('')

// State for Sub-allocation selection
const selectedAllocation = ref<any | null>(null)

watch(() => props.open, (isOpen) => {
  if (isOpen) {
    errorMessage.value = ''
    transferError.value = ''
    transferAmount.value = ''
    transferMode.value = 'add'
    selectedAllocation.value = null
  }
})

const totalAllocated = computed(() => {
  if (!props.fund?.allocations) return 0
  const sum = props.fund.allocations.reduce((sum: number, a: any) => sum + parseFloat(a.amount), 0)
  return Math.round(sum * 100) / 100
})

const fundFreeMoney = computed(() => {
  if (!props.fund) return 0
  const free = parseFloat(props.fund.balance) - totalAllocated.value
  return Math.round(free * 100) / 100
})

const maxTransferAmount = computed(() => {
  let max = 0
  if (selectedAllocation.value) {
    // We are transferring for a sub-allocation
    if (transferMode.value === 'add') {
      max = fundFreeMoney.value // Can only add up to what's free in the fund
    } else {
      max = parseFloat(selectedAllocation.value.amount) // Can only withdraw up to what's inside the sub-allocation
    }
  } else {
    // We are transferring for the main fund
    if (transferMode.value === 'add') {
      max = freeMoney.value // Can only add up to global free money
    } else {
      max = fundFreeMoney.value // Can only withdraw up to what's free in the fund
    }
  }
  return Math.round(max * 100) / 100
})

const handleTransfer = async () => {
  if (!props.fund || !transferAmount.value || Number(transferAmount.value) <= 0) return
  
  transferError.value = ''
  const amount = Number(transferAmount.value)

  if (amount > maxTransferAmount.value) {
    transferError.value = t('funds.overLimit')
    return
  }

  isSubmitting.value = true

  const roundedAmount = Math.round(amount * 100) / 100

  if (selectedAllocation.value) {
    // Sub-allocation transfer
    const currentAllocAmount = parseFloat(selectedAllocation.value.amount)
    const newAllocAmount = transferMode.value === 'add' ? currentAllocAmount + roundedAmount : currentAllocAmount - roundedAmount
    const roundedNewAlloc = Math.round(newAllocAmount * 100) / 100
    
    const success = await allocateFund(props.fund.id, selectedAllocation.value.category_name, roundedNewAlloc, selectedAllocation.value.category_icon || '')
    if (success) {
      transferAmount.value = ''
      // Update selected allocation amount locally to reflect immediately
      selectedAllocation.value.amount = roundedNewAlloc
    } else {
      transferError.value = t('common.error')
    }
  } else {
    // Main fund transfer
    const currentBalance = parseFloat(props.fund.balance)
    const newBalance = transferMode.value === 'add' ? currentBalance + roundedAmount : currentBalance - roundedAmount
    const roundedNewBalance = Math.round(newBalance * 100) / 100

    const success = await updateFund(props.fund.id, { balance: roundedNewBalance })
    if (success) {
      transferAmount.value = ''
    } else {
      transferError.value = t('common.error')
    }
  }
  
  isSubmitting.value = false
}

const handleAddAllocation = async () => {
  if (!props.fund || !allocName.value || allocAmount.value <= 0) return
  errorMessage.value = ''
  
  const roundedAmount = Math.round(allocAmount.value * 100) / 100

  if (roundedAmount > fundFreeMoney.value) {
    errorMessage.value = t('funds.overLimit')
    return
  }

  isSubmitting.value = true
  const success = await allocateFund(props.fund.id, allocName.value, roundedAmount, allocIcon.value)
  if (success) {
    isAddingAllocation.value = false
    allocName.value = ''
    allocIcon.value = ''
    allocAmount.value = 0
  } else {
    errorMessage.value = t('common.error')
  }
  isSubmitting.value = false
}

const handleDeleteAllocation = async (alloc: any) => {
  if (!props.fund || !alloc.category_name) return
  isSubmitting.value = true
  errorMessage.value = ''
  const success = await deleteAllocation(props.fund.id, alloc.category_name)
  if (success && selectedAllocation.value?.category_name === alloc.category_name) {
    selectedAllocation.value = null
  } else if (!success) {
    errorMessage.value = t('common.error')
  }
  isSubmitting.value = false
}

const toggleSelectAllocation = (alloc: any) => {
  if (selectedAllocation.value?.category_name === alloc.category_name) {
    selectedAllocation.value = null // Deselect
  } else {
    selectedAllocation.value = alloc
  }
  transferAmount.value = ''
  transferError.value = ''
}
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-3xl" @open-auto-focus="focusDialog">
      <DialogHeader>
        <DialogTitle class="flex items-center gap-2.5 text-xl"><span v-if="fund?.icon">{{ fund.icon }}</span>{{ fund?.name }}</DialogTitle>
        <DialogDescription>{{ $t('funds.detailsDesc') }}</DialogDescription>
      </DialogHeader>
      <ErrorNote v-if="errorMessage">{{ errorMessage }}</ErrorNote>

      <div v-if="fund" class="grid grid-cols-1 gap-6 md:grid-cols-2 md:gap-8">
        <div class="flex min-w-0 flex-col gap-6">
          <button
            type="button" :aria-pressed="!selectedAllocation"
            :class="['rounded-2xl border p-5 text-left transition-colors', selectedAllocation ? 'border-border hover:border-primary/60' : 'border-primary bg-accent']"
            @click="selectedAllocation = null"
          >
            <span class="block text-sm text-muted-foreground">{{ $t('funds.currentBalance') }}</span>
            <span class="mt-1 block text-3xl font-semibold tracking-tight text-foreground tabular-nums">{{ formatCurrency(fund.balance, user?.currency) }}</span>
            <span class="mt-2 block text-sm text-muted-foreground">{{ $t('funds.unassigned') }} <b class="font-semibold text-foreground">{{ formatCurrency(fundFreeMoney, user?.currency) }}</b></span>
          </button>

          <section class="flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3">
              <h3 class="font-semibold text-foreground">{{ $t('funds.subAssignments') }}</h3>
              <Button v-if="!isAddingAllocation" variant="outline" size="sm" @click="isAddingAllocation = true"><Plus />{{ $t('common.add') }}</Button>
            </div>

            <form v-if="isAddingAllocation" class="grid gap-3 rounded-2xl border border-border bg-muted/40 p-4" @submit.prevent="handleAddAllocation">
              <div class="grid grid-cols-[4rem_1fr] gap-3">
                <div class="grid gap-2"><Label for="alloc-icon">{{ $t('funds.icon') }}</Label><Input id="alloc-icon" v-model="allocIcon" placeholder="🛒" class="px-1 text-center" maxlength="5" /></div>
                <div class="grid gap-2"><Label for="alloc-name">{{ $t('common.name') }}</Label><Input id="alloc-name" v-model="allocName" :placeholder="$t('funds.allocPlaceholder')" /></div>
              </div>
              <div class="grid gap-2">
                <div class="flex items-center justify-between gap-3">
                  <Label for="alloc-amount">{{ $t('common.amount') }}</Label>
                  <button type="button" class="text-xs font-medium text-primary hover:underline" @click="allocAmount = fundFreeMoney">{{ $t('common.useMax') }} {{ formatCurrency(fundFreeMoney, user?.currency) }}</button>
                </div>
                <Input id="alloc-amount" v-model="allocAmount" type="number" inputmode="decimal" min="0" step="0.01" />
              </div>
              <div class="flex justify-end gap-2">
                <Button type="button" variant="ghost" size="sm" @click="isAddingAllocation = false">{{ $t('common.cancel') }}</Button>
                <Button type="submit" size="sm" :disabled="isSubmitting || !allocName || Number(allocAmount) <= 0">{{ $t('common.save') }}</Button>
              </div>
            </form>

            <ul v-if="fund.allocations?.length" class="flex flex-col gap-1">
              <li
                v-for="alloc in fund.allocations" :key="alloc.category_name"
                :class="['flex items-center gap-1 rounded-xl border pr-1 transition-colors', selectedAllocation?.category_name === alloc.category_name ? 'border-primary bg-accent' : 'border-transparent hover:bg-muted/60']"
              >
                <button type="button" class="flex min-h-11 min-w-0 flex-1 items-center gap-2 px-3 text-left text-sm" :aria-pressed="selectedAllocation?.category_name === alloc.category_name" @click="toggleSelectAllocation(alloc)">
                  <span v-if="alloc.category_icon">{{ alloc.category_icon }}</span>
                  <span class="min-w-0 flex-1 truncate font-medium text-foreground">{{ alloc.category_name }}</span>
                  <span class="font-semibold text-foreground tabular-nums">{{ formatCurrency(Number(alloc.amount), user?.currency) }}</span>
                </button>
                <Button variant="ghost" size="icon-sm" class="text-muted-foreground hover:text-destructive" :disabled="isSubmitting" :aria-label="`${$t('common.delete')} ${alloc.category_name}`" @click="handleDeleteAllocation(alloc)"><Trash2 /></Button>
              </li>
              <li class="mt-2 flex justify-between border-t border-border px-3 pt-3 text-sm">
                <span class="text-muted-foreground">{{ $t('funds.totalAssigned') }}</span>
                <span class="font-semibold text-foreground tabular-nums">{{ formatCurrency(totalAllocated, user?.currency) }}</span>
              </li>
            </ul>
            <p v-else-if="!isAddingAllocation" class="rounded-2xl border border-dashed border-border px-4 py-6 text-center text-sm text-muted-foreground">{{ $t('funds.noAllocations') }}</p>
          </section>
        </div>

        <form class="flex min-w-0 flex-col gap-5 self-start rounded-2xl border border-border bg-muted/30 p-5" @submit.prevent="handleTransfer">
          <div>
            <h3 class="font-semibold text-foreground">{{ selectedAllocation ? selectedAllocation.category_name : $t('funds.transfer') }}</h3>
            <p class="mt-1 text-sm text-muted-foreground">{{ $t(selectedAllocation ? 'funds.transferAllocDesc' : 'funds.transferDesc') }}</p>
          </div>
          <SegmentedControl v-model="transferMode" block :options="transferModes" :label="$t('funds.transfer')" />
          <div class="grid gap-2">
            <div class="flex items-center justify-between gap-3">
              <Label for="transfer">{{ $t('common.amount') }}</Label>
              <button type="button" class="text-xs font-medium text-primary hover:underline" @click="transferAmount = maxTransferAmount">{{ $t('common.useMax') }} {{ formatCurrency(maxTransferAmount, user?.currency) }}</button>
            </div>
            <Input id="transfer" v-model="transferAmount" type="number" inputmode="decimal" min="0" step="0.01" placeholder="0.00" class="h-14 text-2xl font-semibold tabular-nums md:text-2xl" :aria-invalid="Number(transferAmount) > maxTransferAmount" />
            <p v-if="Number(transferAmount) > maxTransferAmount" class="text-xs text-destructive">{{ $t('funds.overLimit') }}</p>
          </div>
          <ErrorNote v-if="transferError">{{ transferError }}</ErrorNote>
          <Button type="submit" size="lg" :disabled="isSubmitting || !(Number(transferAmount) > 0) || Number(transferAmount) > maxTransferAmount">
            {{ isSubmitting ? $t('common.processing') : $t(transferMode === 'add' ? 'funds.deposit' : 'funds.withdraw') }}
          </Button>
        </form>
      </div>
    </DialogContent>
  </Dialog>
</template>
