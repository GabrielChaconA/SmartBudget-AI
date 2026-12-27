<script setup lang="ts">
import GuideList from '@/components/common/GuideList.vue'
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/components/ui/dialog'

defineProps<{ open: boolean }>()
defineEmits<{ 'update:open': [value: boolean] }>()
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-2xl">
      <DialogHeader>
        <DialogTitle>{{ $t('profile.about') }} SmartBudget</DialogTitle>
        <DialogDescription>{{ $t('support.subtitle') }}</DialogDescription>
      </DialogHeader>
      <GuideList />
    </DialogContent>
  </Dialog>
</template>
