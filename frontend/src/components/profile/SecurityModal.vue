<script setup lang="ts">
import { KeyRound, Lock, ShieldCheck } from '@lucide/vue'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'

defineProps<{ open: boolean }>()
defineEmits<{ 'update:open': [value: boolean] }>()

const ITEMS = [
  { key: 'transit', icon: Lock },
  { key: 'passwords', icon: KeyRound },
  { key: 'sessions', icon: ShieldCheck },
]
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-lg">
      <DialogHeader>
        <DialogTitle>{{ $t('profile.security') }}</DialogTitle>
        <DialogDescription>{{ $t('profile.securityDesc') }}</DialogDescription>
      </DialogHeader>
      <ul class="flex flex-col gap-5">
        <li v-for="item in ITEMS" :key="item.key" class="flex gap-4">
          <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"><component :is="item.icon" class="size-5" aria-hidden="true" /></span>
          <div>
            <h3 class="font-semibold text-foreground">{{ $t(`security.${item.key}.title`) }}</h3>
            <p class="mt-1 text-sm leading-relaxed text-muted-foreground">{{ $t(`security.${item.key}.text`) }}</p>
          </div>
        </li>
      </ul>
    </DialogContent>
  </Dialog>
</template>
