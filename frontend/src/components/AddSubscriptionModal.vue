<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorNote from '@/components/common/ErrorNote.vue'
import NativeSelect from '@/components/common/NativeSelect.vue'
import { parseDate } from '@/lib/history'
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
import AssetLogo from '@/components/AssetLogo.vue'
import { CreditCard } from '@lucide/vue'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { searchSubscriptionCatalog, addSubscription } = useUser()

const searchQuery = ref('')
const searchResults = ref<any[]>([])
const showDropdown = ref(false)
const selectedService = ref<any>(null)

const amount = ref<number | ''>('')
const startDate = ref('')
const billingCycle = ref('30_days')
const failed = ref(false)
const { t } = useI18n()
const cycles = computed(() => [
  { value: '30_days', label: t('memberships.cycles.1') },
  { value: '6_months', label: t('memberships.cycles.6') },
  { value: '1_year', label: t('memberships.cycles.12') },
])
const isSubmitting = ref(false)

// Debounce logic for search
let timeout: any = null
watch(searchQuery, (newVal) => {
  if (selectedService.value && selectedService.value.name === newVal) {
    // If the query matches the selected service, don't search again
    return
  }
  selectedService.value = null // reset selection if user types something else

  clearTimeout(timeout)
  if (!newVal.trim()) {
    searchResults.value = []
    showDropdown.value = false
    return
  }

  timeout = setTimeout(async () => {
    searchResults.value = await searchSubscriptionCatalog(newVal)
    showDropdown.value = true
  }, 300)
})

const selectService = (service: any) => {
  selectedService.value = service
  searchQuery.value = service.name
  showDropdown.value = false
}

const handleSave = async () => {
  if (!searchQuery.value || !amount.value || !startDate.value) return
  isSubmitting.value = true
  failed.value = false
  
  const nextDate = parseDate(startDate.value)
  if (billingCycle.value === '30_days') nextDate.setDate(nextDate.getDate() + 30)
  else if (billingCycle.value === '6_months') nextDate.setMonth(nextDate.getMonth() + 6)
  else if (billingCycle.value === '1_year') nextDate.setFullYear(nextDate.getFullYear() + 1)
  
  const payload = {
    name: searchQuery.value,
    amount: amount.value,
    billing_cycle: billingCycle.value === '30_days' ? 'monthly' : (billingCycle.value === '6_months' ? 'biannual' : 'yearly'),
    next_billing_date: `${nextDate.getFullYear()}-${String(nextDate.getMonth() + 1).padStart(2, '0')}-${String(nextDate.getDate()).padStart(2, '0')}`,
    category_id: selectedService.value ? null : null, // Future use if needed
  }

  const success = await addSubscription(payload)
  isSubmitting.value = false
  
  if (success) {
    searchQuery.value = ''
    amount.value = ''
    startDate.value = ''
    billingCycle.value = '30_days'
    selectedService.value = null
    emit('update:open', false)
  } else {
    failed.value = true
  }
}
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md sm:overflow-visible">
      <DialogHeader>
        <DialogTitle>{{ $t('memberships.addMembership') }}</DialogTitle>
        <DialogDescription>{{ $t('memberships.addDesc') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="failed">{{ $t('common.error') }}</ErrorNote>
        <div class="relative grid gap-2">
          <Label for="sub-name">{{ $t('memberships.service') }}</Label>
          <Input id="sub-name" v-model="searchQuery" placeholder="Netflix, Spotify…" autocomplete="off" @focus="searchResults.length > 0 && (showDropdown = true)" @keydown.esc.stop="showDropdown = false" />
          <ul v-if="showDropdown && searchResults.length > 0" class="absolute top-full z-50 mt-1 max-h-52 w-full overflow-auto rounded-xl border border-border bg-popover p-1 shadow-lg">
            <li v-for="service in searchResults" :key="service.id">
              <button type="button" class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 text-left text-sm hover:bg-muted" @click="selectService(service)">
                <AssetLogo :symbol="service.name" :fallback-icon="CreditCard" />{{ service.name }}
              </button>
            </li>
          </ul>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div class="grid gap-2"><Label for="sub-amount">{{ $t('common.amount') }}</Label><Input id="sub-amount" v-model="amount" type="number" inputmode="decimal" placeholder="0.00" step="0.01" /></div>
          <div class="grid gap-2"><Label for="sub-cycle">{{ $t('memberships.billingCycle') }}</Label><NativeSelect id="sub-cycle" v-model="billingCycle" :options="cycles" /></div>
        </div>
        <div class="grid gap-2"><Label for="sub-date">{{ $t('memberships.lastCharge') }}</Label><Input id="sub-date" v-model="startDate" type="date" /></div>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="isSubmitting || !searchQuery || !amount || !startDate" @click="handleSave">{{ $t('common.save') }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
