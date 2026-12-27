<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('money.title') }}</DialogTitle>
        <DialogDescription>{{ $t('money.description') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-5">
        <ErrorNote v-if="errorMessage">{{ errorMessage }}</ErrorNote>
        <SegmentedControl v-model="mode" block :options="modes" :label="$t('money.title')" />
        <div class="grid gap-2">
          <div class="flex items-center justify-between gap-3">
            <Label for="amount">{{ $t('common.amount') }} ({{ user?.currency || 'MXN' }})</Label>
            <button v-if="mode === 'remove'" type="button" class="text-xs font-medium text-primary hover:underline" @click="setMax">
              {{ $t('common.useMax') }} {{ formatAvailable() }}
            </button>
          </div>
          <Input id="amount" v-model="amount" type="number" inputmode="decimal" min="0.01" step="0.01" placeholder="0.00" class="h-14 text-2xl font-semibold tabular-nums md:text-2xl" />
          <p v-if="user?.currency === 'USD' && exchangeRate" class="text-xs text-muted-foreground">≈ {{ (Number(amount || 0) * exchangeRate).toFixed(2) }} MXN</p>
        </div>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="!amount || Number(amount) <= 0 || loading" @click="submit">{{ loading ? $t('common.processing') : $t(`money.${mode}Action`) }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>

<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import ErrorNote from '@/components/common/ErrorNote.vue';
import SegmentedControl from '@/components/common/SegmentedControl.vue';
import {
  Dialog,
  DialogContent,
  DialogHeader,
  DialogTitle,
  DialogDescription,
  DialogFooter,
} from '@/components/ui/dialog';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatCurrency } from '@/lib/data';
import { useUser } from '@/composables/useUser';
import { exchangeRateService } from '@/services/exchangeRate';
import { PlusCircle, MinusCircle } from '@lucide/vue'

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ (e: 'update:open', value: boolean): void }>();

const amount = ref<number | ''>('');
const loading = ref(false);
const errorMessage = ref('');
const exchangeRate = ref(0);
const mode = ref('add');
const { t } = useI18n();
const modes = computed(() => [
  { value: 'add', label: t('money.add'), icon: PlusCircle },
  { value: 'remove', label: t('money.remove'), icon: MinusCircle },
]);
const { addFreeMoney, user, freeMoney } = useUser();

watch(() => props.open, async (isOpen) => {
  if (isOpen) {
    amount.value = '';
    errorMessage.value = '';
    mode.value = 'add';
    if (user.value?.currency === 'USD') {
      try {
        exchangeRate.value = await exchangeRateService.getUsdMxnRate();
      } catch (e) {
        exchangeRate.value = 20.0;
      }
    }
  }
});

const formatAvailable = () => {
  let val = freeMoney.value;
  if (user.value?.currency === 'USD' && exchangeRate.value > 0) {
    val /= exchangeRate.value;
  }
  return formatCurrency(val, user.value?.currency || 'MXN');
}

const setMax = () => {
  let val = freeMoney.value;
  if (user.value?.currency === 'USD' && exchangeRate.value > 0) {
    val /= exchangeRate.value;
  }
  amount.value = Number(val.toFixed(2));
}

const submit = async () => {
  if (!amount.value || amount.value <= 0) return;
  loading.value = true;
  errorMessage.value = '';
  
  let finalAmount = Number(amount.value);
  if (user.value?.currency === 'USD' && exchangeRate.value > 0) {
    finalAmount *= exchangeRate.value;
  }
  
  if (mode.value === 'remove') {
    if (finalAmount > freeMoney.value + 0.01) { // 0.01 tolerance for floating point
      errorMessage.value = t('money.overLimit');
      loading.value = false;
      return;
    }
    finalAmount = -Math.abs(finalAmount);
  }
  
  const success = await addFreeMoney(finalAmount);
  loading.value = false;
  if (success) {
    emit('update:open', false);
  } else {
    errorMessage.value = t('common.error');
  }
};
</script>
