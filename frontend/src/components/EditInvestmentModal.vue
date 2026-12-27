<script setup lang="ts">
import { ref, watch, onMounted, computed } from 'vue'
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
import { useI18n } from 'vue-i18n'
import ErrorNote from '@/components/common/ErrorNote.vue'
import NativeSelect from '@/components/common/NativeSelect.vue'
import { exchangeRateService } from '@/services/exchangeRate'
import { Minus, Pencil, Plus, Trash2 } from '@lucide/vue'
import SegmentedControl from '@/components/common/SegmentedControl.vue'
import { formatCurrency } from '@/lib/data'

const props = defineProps<{
  open: boolean
  investment: any
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { updateInvestment, deleteInvestment, user } = useUser()

const { t } = useI18n()
const errorMessage = ref('')
const types = computed(() => ['etfs', 'stocks', 'crypto', 'bets'].map((value) => ({ value, label: t(`investments.types.${value}`) })))
const currencies = [{ value: 'MXN', label: 'MXN' }, { value: 'USD', label: 'USD' }]

const mode = ref('buy')
const modes = computed(() => [
  { value: 'buy', label: t('investments.buy'), icon: Plus },
  { value: 'sell', label: t('investments.sell'), icon: Minus },
  { value: 'edit', label: t('common.edit'), icon: Pencil },
])
watch(mode, () => { errorMessage.value = '' })

const symbol = ref('')
const quantity = ref<number | ''>('')
const averagePrice = ref<number | ''>('')
const type = ref('etfs')
const currency = ref('MXN')
const isSubmitting = ref(false)

const tradeQuantity = ref<number | ''>('')
const tradePrice = ref<number | ''>('')

const originalQuantity = ref<number>(0)
const originalAveragePrice = ref<number>(0)
const originalCurrency = ref('MXN')

const exchangeRate = ref(20.0)

onMounted(async () => {
  exchangeRate.value = await exchangeRateService.getUsdMxnRate()
})

watch(() => props.open, (isOpen) => {
  if (isOpen && props.investment) {
    errorMessage.value = ''
    symbol.value = props.investment.name || props.investment.symbol
    quantity.value = Number(props.investment.quantity) || 0
    averagePrice.value = Number(props.investment.average_price) || 0
    type.value = props.investment.type || 'etfs'
    currency.value = props.investment.currency || 'MXN'
    
    originalQuantity.value = Number(props.investment.quantity) || 0
    originalAveragePrice.value = Number(props.investment.average_price) || 0
    originalCurrency.value = props.investment.currency || 'MXN'
    
    tradeQuantity.value = ''
    tradePrice.value = ''
    mode.value = 'buy'
  }
})

const calculateBaseValue = (qty: number, price: number, cur: string) => {
  let res = qty * price
  const userCurrency = user.value?.currency || 'MXN'
  if (cur === 'USD' && userCurrency === 'MXN') {
    res *= exchangeRate.value
  } else if (cur === 'MXN' && userCurrency === 'USD') {
    res /= exchangeRate.value
  }
  return res
}

const checkMinimum = (val: number) => {
  const valueInMxn = (user.value?.currency === 'MXN') ? val : (val * exchangeRate.value);
  if (valueInMxn < 20) {
    errorMessage.value = t('investments.minimum')
    return false
  }
  return true
}

const handleBuy = async () => {
  if (!tradeQuantity.value || !tradePrice.value) return
  
  const qtyToBuy = Number(tradeQuantity.value)
  const price = Number(tradePrice.value)
  
  const diff_amount = calculateBaseValue(qtyToBuy, price, originalCurrency.value)
  if (!checkMinimum(diff_amount)) return

  isSubmitting.value = true
  
  const currentQty = originalQuantity.value
  const currentAvgPrice = originalAveragePrice.value
  const newQty = currentQty + qtyToBuy
  const newAvgPrice = ((currentQty * currentAvgPrice) + (qtyToBuy * price)) / newQty

  const payload = {
    quantity: newQty,
    average_price: newAvgPrice
  }

  const success = await updateInvestment(props.investment.id, payload)
  isSubmitting.value = false
  if (success) emit('update:open', false)
  else errorMessage.value = t('common.error')
}

const handleSell = async () => {
  if (!tradeQuantity.value || !tradePrice.value) return
  
  const qtyToSell = Number(tradeQuantity.value)
  
  const currentQty = originalQuantity.value
  if (qtyToSell > currentQty) {
    errorMessage.value = t('investments.oversell')
    return
  }
  
  isSubmitting.value = true
  const newQty = currentQty - qtyToSell

  if (newQty <= 0) {
    const success = await deleteInvestment(props.investment.id)
    isSubmitting.value = false
    if (success) emit('update:open', false)
    else errorMessage.value = t('common.error')
    return
  }

  const payload = {
    quantity: newQty
  }

  const success = await updateInvestment(props.investment.id, payload)
  isSubmitting.value = false
  if (success) emit('update:open', false)
  else errorMessage.value = t('common.error')
}

const handleEdit = async () => {
  if (!symbol.value || !quantity.value || !averagePrice.value || !type.value) return
  
  const currentBaseValue = calculateBaseValue(Number(quantity.value), Number(averagePrice.value), currency.value)
  if (!checkMinimum(currentBaseValue)) return

  isSubmitting.value = true
  
  const payload = {
    symbol: symbol.value.toUpperCase(),
    quantity: quantity.value,
    average_price: averagePrice.value,
    currency: currency.value,
    type: type.value
  }

  const success = await updateInvestment(props.investment.id, payload)
  isSubmitting.value = false
  if (success) emit('update:open', false)
  else errorMessage.value = t('common.error')
}

const submit = () => {
  if (mode.value === 'buy') handleBuy()
  else if (mode.value === 'sell') handleSell()
  else handleEdit()
}

const handleDelete = async () => {
  if (!confirm(t('investments.deleteConfirm'))) return;
  
  isSubmitting.value = true
  const success = await deleteInvestment(props.investment.id)
  isSubmitting.value = false
  if (success) emit('update:open', false)
  else errorMessage.value = t('common.error')
}

const isSubmitDisabled = computed(() => {
  if (isSubmitting.value) return true
  if (mode.value === 'buy' || mode.value === 'sell') {
    return !tradeQuantity.value || !tradePrice.value
  }
  return !symbol.value || !quantity.value || !averagePrice.value
})
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('investments.manageOf', { name: symbol }) }}</DialogTitle>
        <DialogDescription>{{ $t('investments.position', { quantity: originalQuantity, price: formatCurrency(originalAveragePrice, originalCurrency), currency: originalCurrency }) }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="errorMessage">{{ errorMessage }}</ErrorNote>
        <SegmentedControl v-model="mode" block :options="modes" :label="$t('common.manage')" />
        <template v-if="mode !== 'edit'">
          <div class="grid grid-cols-2 gap-3">
            <div class="grid gap-2"><Label for="trade-quantity">{{ $t('investments.quantity') }}</Label><Input id="trade-quantity" v-model="tradeQuantity" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
            <div class="grid gap-2"><Label for="trade-price">{{ $t('common.price') }} ({{ originalCurrency }})</Label><Input id="trade-price" v-model="tradePrice" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
          </div>
          <p class="text-sm text-muted-foreground">{{ $t('investments.recordOnly') }}</p>
        </template>
        <template v-else>
          <div class="grid grid-cols-2 gap-3">
          <div class="grid gap-2"><Label for="inv-type">{{ $t('investments.type') }}</Label><NativeSelect id="inv-type" v-model="type" :options="types" /></div>
          <div class="grid gap-2"><Label for="inv-currency">{{ $t('common.currency') }}</Label><NativeSelect id="inv-currency" v-model="currency" :options="currencies" /></div>
        </div>
        <div class="grid gap-2"><Label for="inv-symbol">{{ $t('investments.symbol') }}</Label><Input id="inv-symbol" v-model="symbol" placeholder="VOO, AAPL, BTC…" autocomplete="off" class="uppercase placeholder:normal-case" /></div>
        <div class="grid grid-cols-2 gap-3">
          <div class="grid gap-2"><Label for="inv-quantity">{{ $t('investments.quantity') }}</Label><Input id="inv-quantity" v-model="quantity" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
          <div class="grid gap-2"><Label for="inv-price">{{ $t('investments.avgPrice') }}</Label><Input id="inv-price" v-model="averagePrice" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
        </div>
        </template>
      </div>
      <DialogFooter>
        <Button v-if="mode === 'edit'" variant="destructive" class="sm:mr-auto" :disabled="isSubmitting" @click="handleDelete"><Trash2 />{{ $t('common.delete') }}</Button>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="isSubmitDisabled" @click="submit">{{ $t(`investments.actions.${mode}`) }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
