<script setup lang="ts">
import { computed } from 'vue'
import { TrendingUp } from '@lucide/vue'
import ChangeText from '@/components/common/ChangeText.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import HideButton from '@/components/common/HideButton.vue'
import SectionTitle from '@/components/common/SectionTitle.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { useInvestments } from '@/composables/useInvestments'
import { useMoney } from '@/composables/useMoney'
import { useUser } from '@/composables/useUser'
import { categoryIcons } from '@/lib/investments'

const { isItemVisible } = useUser()
const { activeCategories, totalPortfolioValue } = useInvestments()
const { money } = useMoney()

const visible = computed(() => isItemVisible('invest_summary'))
const categories = computed(() => activeCategories.value.filter((c) => c.id !== 'all' && c.value > 0))
</script>

<template>
  <section class="flex flex-col gap-3">
    <SectionTitle :title="$t('investments.title')" to="/investments" :link-label="$t('common.manage')" />
    <Card class="py-0 sm:py-0">
      <CardContent v-if="categories.length" class="px-0 sm:px-0">
        <ul class="divide-y divide-border">
          <li v-for="cat in categories" :key="cat.id" class="flex items-center gap-4 px-5 py-4 sm:px-6">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground">
              <component :is="categoryIcons[cat.id]" class="size-5" aria-hidden="true" />
            </span>
            <span class="min-w-0 flex-1 truncate font-medium text-foreground">{{ $t(`investments.categories.${cat.id}`) }}</span>
            <span class="text-right">
              <span class="block font-semibold text-foreground tabular-nums">{{ visible ? money(cat.value) : '••••••' }}</span>
              <ChangeText v-if="visible" class="text-xs" :percent="cat.returnPercent" :amount="cat.value - cat.investedValue" />
            </span>
          </li>
        </ul>
        <div class="flex items-center gap-1 border-t border-border bg-muted/40 px-5 py-3 sm:px-6">
          <span class="text-sm font-medium text-muted-foreground">{{ $t('common.total') }}</span>
          <HideButton item="invest_summary" />
          <span class="ml-auto text-lg font-semibold text-foreground tabular-nums">{{ visible ? money(totalPortfolioValue) : '••••••' }}</span>
        </div>
      </CardContent>
      <EmptyState v-else :icon="TrendingUp" :title="$t('investments.noInvestments')" :hint="$t('investments.noInvestmentsHint')">
        <Button as-child variant="outline"><RouterLink to="/investments">{{ $t('investments.addInvestment') }}</RouterLink></Button>
      </EmptyState>
    </Card>
  </section>
</template>
