<script setup lang="ts">
import { computed, ref, watch, onMounted } from 'vue'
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

const props = defineProps<{
  open: boolean
  initialCategory?: string
  defaultCurrency?: string
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { addInvestment, user } = useUser()

const { t } = useI18n()
const errorMessage = ref('')
const types = computed(() => ['etfs', 'stocks', 'crypto', 'bets'].map((value) => ({ value, label: t(`investments.types.${value}`) })))
const currencies = [{ value: 'MXN', label: 'MXN' }, { value: 'USD', label: 'USD' }]

const symbol = ref('')
const quantity = ref<number | ''>('')
const averagePrice = ref<number | ''>('')
const type = ref('etfs')
const currency = ref('MXN')
const isSubmitting = ref(false)

const exchangeRate = ref(20.0)

onMounted(async () => {
  exchangeRate.value = await exchangeRateService.getUsdMxnRate()
})

watch(() => props.open, (isOpen) => {
  if (isOpen) {
    errorMessage.value = ''
    if (props.initialCategory) {
      type.value = props.initialCategory
    }
    if (props.defaultCurrency) {
      currency.value = props.defaultCurrency
    }
  }
})

const handleSave = async () => {
  if (!symbol.value || !quantity.value || !averagePrice.value || !type.value) return
  
  // Check if investment already exists
  const exists = user.value?.investments?.some((i: any) => i.symbol.toUpperCase() === symbol.value.toUpperCase())
  if (exists) {
    errorMessage.value = t('investments.alreadyExists')
    return
  }

  // Calculate value in MXN for minimum validation
  let deduct_amount = Number(quantity.value) * Number(averagePrice.value)
  const userCurrency = user.value?.currency || 'MXN'
  if (currency.value === 'USD' && userCurrency === 'MXN') deduct_amount *= exchangeRate.value
  else if (currency.value === 'MXN' && userCurrency === 'USD') deduct_amount /= exchangeRate.value

  const valueInMxn = userCurrency === 'MXN' ? deduct_amount : deduct_amount * exchangeRate.value;
  if (valueInMxn < 20) {
    errorMessage.value = t('investments.minimum')
    return
  }

  isSubmitting.value = true

  const payload = {
    symbol: symbol.value.toUpperCase(),
    quantity: quantity.value,
    average_price: averagePrice.value, 
    currency: currency.value,
    type: type.value
  }

  const success = await addInvestment(payload)
  isSubmitting.value = false
  
  if (success) {
    symbol.value = ''
    quantity.value = ''
    averagePrice.value = ''
    type.value = 'etfs'
    currency.value = props.defaultCurrency || 'MXN'
    emit('update:open', false)
  } else {
    errorMessage.value = t('common.error')
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('investments.addInvestment') }}</DialogTitle>
        <DialogDescription>{{ $t('investments.addDesc') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="errorMessage">{{ errorMessage }}</ErrorNote>
        <div class="grid grid-cols-2 gap-3">
          <div class="grid gap-2"><Label for="inv-type">{{ $t('investments.type') }}</Label><NativeSelect id="inv-type" v-model="type" :options="types" /></div>
          <div class="grid gap-2"><Label for="inv-currency">{{ $t('common.currency') }}</Label><NativeSelect id="inv-currency" v-model="currency" :options="currencies" /></div>
        </div>
        <div class="grid gap-2"><Label for="inv-symbol">{{ $t('investments.symbol') }}</Label><Input id="inv-symbol" v-model="symbol" placeholder="VOO, AAPL, BTC…" autocomplete="off" class="uppercase placeholder:normal-case" /></div>
        <div class="grid grid-cols-2 gap-3">
          <div class="grid gap-2"><Label for="inv-quantity">{{ $t('investments.quantity') }}</Label><Input id="inv-quantity" v-model="quantity" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
          <div class="grid gap-2"><Label for="inv-price">{{ $t('investments.avgPrice') }}</Label><Input id="inv-price" v-model="averagePrice" type="number" inputmode="decimal" placeholder="0.00" step="any" /></div>
        </div>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="isSubmitting || !symbol || !quantity || !averagePrice" @click="handleSave">{{ $t('common.save') }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
