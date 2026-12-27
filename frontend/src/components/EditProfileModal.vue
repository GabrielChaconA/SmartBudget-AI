<script setup lang="ts">
import { ref, watch } from 'vue'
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
import ErrorNote from '@/components/common/ErrorNote.vue'
import { useUser } from '@/composables/useUser'

const props = defineProps<{
  open: boolean
}>()

const emit = defineEmits<{
  'update:open': [value: boolean]
}>()

const { user, updateProfile } = useUser()

const name = ref('')
const isSubmitting = ref(false)
const failed = ref(false)

// Initialize name when modal opens
watch(() => props.open, (isOpen) => {
  if (isOpen && user.value) {
    name.value = user.value.name || ''
  }
})

const handleSave = async () => {
  if (!name.value.trim()) return
  isSubmitting.value = true
  
  const success = await updateProfile({ name: name.value })
  isSubmitting.value = false
  
  failed.value = !success
  if (success) emit('update:open', false)
}
</script>

<template>
  <Dialog :open="open" @update:open="$emit('update:open', $event)">
    <DialogContent class="sm:max-w-md">
      <DialogHeader>
        <DialogTitle>{{ $t('profile.editProfile') }}</DialogTitle>
        <DialogDescription>{{ $t('editProfile.description') }}</DialogDescription>
      </DialogHeader>
      <div class="grid gap-2">
        <Label for="profile-name">{{ $t('editProfile.name') }}</Label>
        <Input id="profile-name" v-model="name" autocomplete="name" />
        <ErrorNote v-if="failed">{{ $t('common.error') }}</ErrorNote>
      </div>
      <DialogFooter>
        <Button variant="outline" @click="$emit('update:open', false)">{{ $t('common.cancel') }}</Button>
        <Button :disabled="isSubmitting || !name.trim()" @click="handleSave">{{ $t('editProfile.save') }}</Button>
      </DialogFooter>
    </DialogContent>
  </Dialog>
</template>
