<script setup lang="ts">

import { Camera, ChevronRight, CircleHelp, Globe, Loader2, LogOut, Moon, Palette, Pencil, ShieldCheck, Sun } from '@lucide/vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import { Card, CardContent } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { formatCurrency } from '@/lib/data'
import { useUser } from '@/composables/useUser'
import { useAuth } from '@/composables/useAuth'
import { useTheme } from '@/composables/useTheme'
import ErrorNote from '@/components/common/ErrorNote.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import SegmentedControl from '@/components/common/SegmentedControl.vue'
import EditProfileModal from '@/components/EditProfileModal.vue'
import AvatarCropModal from '@/components/AvatarCropModal.vue'
import AboutModal from '@/components/profile/AboutModal.vue'
import SecurityModal from '@/components/profile/SecurityModal.vue'
import { computed, ref } from 'vue'
import { getInitials } from '@/lib/utils'
import { useI18n } from 'vue-i18n'
import { useLocale, availableLocales, type Locale } from '@/composables/useLocale'

const { user, isLoading: isUserLoading, error: userError, uploadAvatar } = useUser()
const { logout } = useAuth()
const isEditModalOpen = ref(false)
const isCropModalOpen = ref(false)
const selectedFile = ref<File | null>(null)
const fileInput = ref<HTMLInputElement | null>(null)
const { t } = useI18n()
const { locale, setLocale } = useLocale()

const handleFileChange = (event: Event) => {
  const target = event.target as HTMLInputElement;
  if (target.files && target.files.length > 0) {
    selectedFile.value = target.files[0];
    isCropModalOpen.value = true;
    target.value = ''; // reset
  }
}

const handleCrop = async (blob: Blob) => {
  isCropModalOpen.value = false;
  // Convert blob to File so uploadAvatar accepts it
  const croppedFile = new File([blob], 'avatar-cropped.jpg', { type: blob.type || 'image/jpeg' });
  await uploadAvatar(croppedFile);
}

const isAboutModalOpen = ref(false)
const isSecurityModalOpen = ref(false)

const { isDark } = useTheme()

const preferenceRows = computed(() => [
  {
    key: 'appearance', icon: Palette, value: isDark.value ? 'dark' : 'light',
    options: [{ value: 'dark', label: t('profile.dark'), icon: Moon }, { value: 'light', label: t('profile.light'), icon: Sun }],
    set: (value: string) => { isDark.value = value === 'dark' },
  },
  {
    key: 'language', icon: Globe, value: locale.value,
    options: availableLocales.map((l) => ({ value: l.code, label: l.label })),
    set: (value: string) => setLocale(value as Locale),
  },
])
const linkRows = [
  { key: 'security', icon: ShieldCheck, run: () => { isSecurityModalOpen.value = true } },
  { key: 'about', icon: CircleHelp, run: () => { isAboutModalOpen.value = true } },
  { key: 'logout', icon: LogOut, run: logout, danger: true },
]
</script>

<template>
  <DashboardLayout>
    <div class="mx-auto flex max-w-3xl flex-col gap-6 sm:gap-8">
      <PageHeader :title="$t('profile.title')" :subtitle="$t('profile.subtitle')" />
      <input ref="fileInput" type="file" accept="image/*" class="hidden" @change="handleFileChange" />

      <Card>
        <CardContent v-if="isUserLoading" class="flex items-center justify-center gap-3 py-8 text-muted-foreground"><Loader2 class="size-5 animate-spin" />{{ $t('profile.loading') }}</CardContent>
        <CardContent v-else-if="userError"><ErrorNote>{{ $t('common.error') }}</ErrorNote></CardContent>
        <CardContent v-else-if="user" class="flex flex-col items-center gap-5 text-center sm:flex-row sm:text-left">
          <button type="button" class="group relative size-20 shrink-0 rounded-full" :aria-label="$t('profile.changePhoto')" :title="$t('profile.changePhoto')" @click="fileInput?.click()">
            <span class="flex size-full items-center justify-center overflow-hidden rounded-full bg-accent text-xl font-semibold text-accent-foreground">
              <img v-if="user.avatar" :src="user.avatar" alt="" class="size-full object-cover" /><template v-else>{{ getInitials(user.name) }}</template>
            </span>
            <span class="absolute -right-0.5 -bottom-0.5 flex size-8 items-center justify-center rounded-full border-2 border-card bg-primary text-primary-foreground"><Camera class="size-4" aria-hidden="true" /></span>
          </button>
          <div class="min-w-0 flex-1">
            <h2 class="truncate text-xl font-semibold tracking-tight text-foreground">{{ user.name }}</h2>
            <p class="mt-1 truncate text-sm text-muted-foreground">{{ user.email }}</p>
            <p v-if="user.monthlyIncome" class="mt-1 text-sm text-muted-foreground">{{ $t('profile.monthlyIncome') }} {{ formatCurrency(user.monthlyIncome, user.currency || 'MXN') }}</p>
          </div>
          <Button variant="outline" @click="isEditModalOpen = true"><Pencil />{{ $t('profile.editProfile') }}</Button>
        </CardContent>
      </Card>

      <section class="flex flex-col gap-3">
        <SectionTitle :title="$t('profile.preferences')" />
        <Card class="gap-0 divide-y divide-border py-0 sm:py-0">
          <div v-for="row in preferenceRows" :key="row.key" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4 sm:px-6">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground"><component :is="row.icon" class="size-5" aria-hidden="true" /></span>
            <div class="min-w-32 flex-1">
              <h3 class="font-medium text-foreground">{{ $t(`profile.${row.key}`) }}</h3>
              <p class="text-sm text-muted-foreground">{{ $t(`profile.${row.key}Desc`) }}</p>
            </div>
            <SegmentedControl class="max-sm:flex max-sm:w-full max-sm:*:flex-1" :model-value="row.value" :options="row.options" :label="$t(`profile.${row.key}`)" @update:model-value="row.set" />
          </div>
        </Card>
      </section>

      <section class="flex flex-col gap-3">
        <SectionTitle :title="$t('profile.account')" />
        <Card class="gap-0 divide-y divide-border py-0 sm:py-0">
          <button v-for="row in linkRows" :key="row.key" type="button" class="flex items-center gap-4 px-5 py-4 text-left transition-colors hover:bg-muted/50 sm:px-6" @click="row.run">
            <span :class="['flex size-11 shrink-0 items-center justify-center rounded-xl', row.danger ? 'bg-destructive/10 text-destructive' : 'bg-muted text-foreground']"><component :is="row.icon" class="size-5" aria-hidden="true" /></span>
            <span class="min-w-0 flex-1">
              <span :class="['block font-medium', row.danger ? 'text-destructive' : 'text-foreground']">{{ $t(`profile.${row.key}`) }}</span>
              <span class="block text-sm text-muted-foreground">{{ $t(`profile.${row.key}Desc`) }}</span>
            </span>
            <ChevronRight v-if="!row.danger" class="size-5 text-muted-foreground" aria-hidden="true" />
          </button>
        </Card>
      </section>
    </div>

    <EditProfileModal v-model:open="isEditModalOpen" />
    <AvatarCropModal v-model:open="isCropModalOpen" :file="selectedFile" @crop="handleCrop" />
    <AboutModal v-model:open="isAboutModalOpen" />
    <SecurityModal v-model:open="isSecurityModalOpen" />
  </DashboardLayout>
</template>
