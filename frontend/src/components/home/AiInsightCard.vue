<script setup lang="ts">
import { ArrowRight, Sparkles } from '@lucide/vue'

const QUESTIONS = ['portfolio', 'best', 'subscription']
</script>

<template>
  <section class="rounded-2xl border border-border bg-card p-5">
    <div class="flex items-center gap-3">
      <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"><Sparkles class="size-5" aria-hidden="true" /></span>
      <div>
        <h2 class="font-semibold text-foreground">{{ $t('aiInsight.title') }}</h2>
        <p class="text-sm text-muted-foreground">{{ $t('aiInsight.subtitle') }}</p>
      </div>
    </div>
    <ul class="mt-4 flex flex-col gap-2">
      <li v-for="q in QUESTIONS" :key="q">
        <RouterLink
          :to="{ path: '/chat', query: { q: $t(`chat.starters.${q}`) } }"
          class="group flex min-h-11 items-center justify-between gap-3 rounded-xl border border-border px-3.5 py-2.5 text-sm text-foreground transition-colors hover:border-primary/60 hover:bg-muted/50"
        >
          {{ $t(`chat.starters.${q}`) }}<ArrowRight class="size-4 shrink-0 text-primary transition-transform group-hover:translate-x-0.5" aria-hidden="true" />
        </RouterLink>
      </li>
    </ul>
  </section>
</template>
