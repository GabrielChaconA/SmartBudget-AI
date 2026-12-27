<script setup lang="ts">
import { ArrowRight, Sparkles } from '@lucide/vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import GuideList from '@/components/common/GuideList.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import { Button } from '@/components/ui/button'
</script>

<template>
  <DashboardLayout>
    <div class="mx-auto flex max-w-3xl flex-col gap-6 sm:gap-8">
      <PageHeader :title="$t('support.title')" :subtitle="$t('support.subtitle')" />
      <GuideList />
      <section class="flex flex-wrap items-center gap-4 rounded-2xl border border-border bg-accent p-5 sm:p-6">
        <Sparkles class="size-6 shrink-0 text-accent-foreground" aria-hidden="true" />
        <div class="min-w-48 flex-1">
          <h2 class="font-semibold text-foreground">{{ $t('support.askTitle') }}</h2>
          <p class="mt-0.5 text-sm text-muted-foreground">{{ $t('support.askText') }}</p>
        </div>
        <Button as-child><RouterLink to="/chat">{{ $t('support.askAction') }}<ArrowRight /></RouterLink></Button>
      </section>
    </div>
  </DashboardLayout>
</template>
