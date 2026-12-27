<script setup lang="ts">
import { ref, onMounted, onUnmounted, computed, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { ArrowLeft, Info, RefreshCw, Search, TrendingDown, TrendingUp, Trophy } from '@lucide/vue'
import ChangeText from '@/components/common/ChangeText.vue'
import EmptyState from '@/components/common/EmptyState.vue'
import ErrorNote from '@/components/common/ErrorNote.vue'
import PageHeader from '@/components/common/PageHeader.vue'
import SegmentedControl from '@/components/common/SegmentedControl.vue'
import DashboardLayout from '@/components/DashboardLayout.vue'
import { Card } from '@/components/ui/card'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { fmpService } from '@/services/financialModelingPrep'
import { coingeckoService } from '@/services/coingecko'
import { oddsApiService, TOP_SPORTS, type OddsEvent } from '@/services/oddsApi'
import { apiSportsService } from '@/services/apiSports'
import { formatCurrency } from '@/lib/data'
import AssetLogo from '@/components/AssetLogo.vue'

const route = useRoute()
const router = useRouter()
const category = computed(() => route.query.category as string || 'etfs')

const isLoading = ref(false)
const isError = ref(false)
const items = ref<any[]>([])
const betsItems = ref<OddsEvent[]>([])
const teamLogos = ref<Record<string, string>>({})
const leagueLogos = ref<Record<string, string>>({})
const selectedSport = ref<string | null>(null)
const lastUpdate = ref<Date | null>(null)
const searchQuery = ref('')
const { t, locale } = useI18n()
const direction = ref('gainers')
const directions = computed(() => [
  { value: 'gainers', label: t('market.gainers'), icon: TrendingUp },
  { value: 'losers', label: t('market.losers'), icon: TrendingDown },
])
const pickingSport = computed(() => category.value === 'bets' && !selectedSport.value)
let pollInterval: ReturnType<typeof setInterval> | null = null

watch(direction, () => {
  items.value = []
  fetchGainers()
})

const fetchGainers = async () => {
  if (category.value === 'bets' && !selectedSport.value) {
    // Phase 1: showing the sports grid, no API call needed.
    return
  }
  
  isLoading.value = true
  isError.value = false
  try {
    const type = direction.value as 'gainers' | 'losers'
    if (category.value === 'etfs' || category.value === 'stocks') {
      const data = await fmpService.getMarketMovers(type)
      items.value = data.map((item: any) => ({
        id: item.symbol,
        name: item.name,
        ticker: item.symbol,
        price: item.price,
        changePct: item.changesPercentage,
        isPositive: item.changesPercentage >= 0
      })).slice(0, 20)
    } else if (category.value === 'crypto') {
      const data = await coingeckoService.getMarketMovers(type)
      items.value = data.map((item: any) => ({
        id: item.id,
        name: item.name,
        ticker: item.symbol.toUpperCase(),
        price: item.current_price,
        changePct: item.price_change_percentage_24h,
        isPositive: item.price_change_percentage_24h >= 0
      }))
    } else if (category.value === 'bets' && selectedSport.value) {
      betsItems.value = await oddsApiService.getUpcomingOdds(selectedSport.value, 40)
      
      // Fetch logos asynchronously
      betsItems.value.forEach(async (match) => {
         const sportKey = selectedSport.value!
         if (!teamLogos.value[match.home_team]) {
            const homeLogo = await apiSportsService.getTeamLogo(match.home_team, sportKey)
            if (homeLogo) teamLogos.value[match.home_team] = homeLogo
         }
         if (!teamLogos.value[match.away_team]) {
            const awayLogo = await apiSportsService.getTeamLogo(match.away_team, sportKey)
            if (awayLogo) teamLogos.value[match.away_team] = awayLogo
         }
      })
    }
  } catch (error) {
    console.error(error)
    isError.value = true
  } finally {
    isLoading.value = false
    lastUpdate.value = new Date()
  }
}

onMounted(() => {
  fetchGainers()
  pollInterval = setInterval(fetchGainers, 30000)
  
  if (category.value === 'bets') {
     TOP_SPORTS.forEach(async (sport) => {
        const logo = await apiSportsService.getLeagueLogo(sport.title, sport.key)
        if (logo) leagueLogos.value[sport.key] = logo
     })
  }
})

onUnmounted(() => {
  if (pollInterval) clearInterval(pollInterval)
})

const title = computed(() => {
  if (category.value === 'crypto') return t('market.crypto')
  if (category.value !== 'bets') return t('market.stocks')
  return TOP_SPORTS.find((s) => s.key === selectedSport.value)?.title ?? t('market.sports')
})
const matchDate = (value: string) =>
  new Date(value).toLocaleString(locale.value === 'en' ? 'en-US' : 'es-MX', { dateStyle: 'medium', timeStyle: 'short' })

// Cada casa manda los resultados en distinto orden: siempre se muestran local, empate, visitante.
const outcomes = (match: OddsEvent, bookmaker: OddsEvent['bookmakers'][number]) => {
  const list = bookmaker.markets[0]?.outcomes ?? []
  const find = (name: string) => list.find((o) => o.name === name)
  return [
    { label: t('market.home'), price: find(match.home_team)?.price },
    { label: t('market.draw'), price: find('Draw')?.price },
    { label: t('market.away'), price: find(match.away_team)?.price },
  ].filter((o): o is { label: string; price: number } => o.price !== undefined)
}

const filteredItems = computed(() => {
  if (!searchQuery.value) return items.value
  const query = searchQuery.value.toLowerCase()
  return items.value.filter(item => 
    item.name.toLowerCase().includes(query) || 
    item.ticker.toLowerCase().includes(query)
  )
})

const selectSport = (sportKey: string) => {
  selectedSport.value = sportKey
  betsItems.value = []
  fetchGainers()
}

const goBack = () => {
  if (category.value === 'bets' && selectedSport.value) {
    selectedSport.value = null
  } else {
    router.back()
  }
}
</script>

<template>
  <DashboardLayout>
    <div class="flex flex-col gap-6 sm:gap-8">
      <div class="flex flex-col gap-4">
        <button type="button" class="inline-flex h-9 w-fit items-center gap-2 text-sm font-medium text-muted-foreground hover:text-foreground" @click="goBack"><ArrowLeft class="size-4" aria-hidden="true" />{{ $t('common.back') }}</button>
        <PageHeader :title="title" :subtitle="$t(pickingSport ? 'market.pickSport' : category === 'bets' ? 'market.oddsHint' : category === 'crypto' ? 'market.subtitle' : 'market.stocksHint')">
          <Button v-if="!pickingSport" variant="outline" :disabled="isLoading" @click="fetchGainers"><RefreshCw :class="isLoading ? 'animate-spin' : ''" />{{ $t('common.refresh') }}</Button>
        </PageHeader>
      </div>
      <ErrorNote v-if="isError">{{ $t('market.error') }}</ErrorNote>

      <template v-if="category === 'bets'">
        <p class="flex items-start gap-3 rounded-2xl border border-border bg-card p-4 text-sm text-muted-foreground"><Info class="mt-0.5 size-4 shrink-0 text-primary" aria-hidden="true" />{{ $t('market.betaNote') }}</p>

        <div v-if="pickingSport" class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-4">
          <button v-for="sport in TOP_SPORTS" :key="sport.key" type="button" class="flex flex-col items-center gap-3 rounded-2xl border border-border bg-card p-5 text-center transition-colors hover:border-primary/60" @click="selectSport(sport.key)">
            <span class="flex size-14 items-center justify-center rounded-2xl bg-muted text-foreground">
              <img v-if="leagueLogos[sport.key]" :src="leagueLogos[sport.key]" alt="" class="size-9 object-contain" /><Trophy v-else class="size-6" aria-hidden="true" />
            </span>
            <span><span class="block font-semibold text-foreground">{{ sport.title }}</span><span class="mt-0.5 block text-xs text-muted-foreground">{{ sport.description }}</span></span>
          </button>
        </div>
        <p v-else-if="isLoading && !betsItems.length" class="py-12 text-center text-muted-foreground">{{ $t('common.loading') }}</p>
        <Card v-else-if="!betsItems.length"><EmptyState :icon="Trophy" :title="$t('market.noMatches')" /></Card>
        <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
          <Card v-for="match in betsItems" :key="match.id" class="gap-0 py-0 sm:py-0">
            <div class="flex justify-between gap-4 border-b border-border px-5 py-3 text-xs text-muted-foreground"><span class="truncate">{{ match.sport_title }}</span><span class="shrink-0">{{ matchDate(match.commence_time) }}</span></div>
            <div class="grid grid-cols-[1fr_auto_1fr] items-center gap-3 px-5 py-5">
              <template v-for="(team, i) in [match.home_team, match.away_team]" :key="team">
                <span v-if="i" class="text-xs font-medium text-muted-foreground">vs</span>
                <span class="flex min-w-0 flex-col items-center gap-2 text-center">
                  <span class="flex size-12 items-center justify-center rounded-full bg-muted text-sm font-semibold text-foreground"><img v-if="teamLogos[team]" :src="teamLogos[team]" alt="" class="size-9 object-contain" /><template v-else>{{ team.substring(0, 2).toUpperCase() }}</template></span>
                  <span class="text-sm font-semibold text-foreground">{{ team }}</span>
                </span>
              </template>
            </div>
            <p v-if="!match.bookmakers?.length" class="border-t border-border px-5 py-4 text-center text-sm text-muted-foreground">{{ $t('market.noOdds') }}</p>
            <div v-else class="max-h-64 overflow-y-auto border-t border-border">
              <table class="w-full text-sm">
                <thead class="sticky top-0 bg-card text-xs text-muted-foreground"><tr><th class="px-5 py-2.5 text-left font-medium">{{ $t('market.bookmaker') }}</th><th v-for="o in outcomes(match, match.bookmakers[0])" :key="o.label" class="px-2 py-2.5 text-right font-medium last:pr-5">{{ o.label }}</th></tr></thead>
                <tbody class="divide-y divide-border"><tr v-for="b in match.bookmakers" :key="b.title"><td class="px-5 py-2.5 text-foreground">{{ b.title }}</td><td v-for="o in outcomes(match, b)" :key="o.label" class="px-2 py-2.5 text-right font-semibold text-foreground tabular-nums last:pr-5">{{ o.price.toFixed(2) }}</td></tr></tbody>
              </table>
            </div>
          </Card>
        </div>
      </template>

      <template v-else>
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
          <div class="relative w-full sm:max-w-sm">
            <Search class="pointer-events-none absolute top-1/2 left-3.5 size-4 -translate-y-1/2 text-muted-foreground" aria-hidden="true" />
            <Input v-model="searchQuery" type="search" :placeholder="$t('market.search')" :aria-label="$t('market.search')" class="pl-10" />
          </div>
          <SegmentedControl v-model="direction" :options="directions" :label="$t('market.title')" class="max-sm:flex max-sm:*:flex-1" />
        </div>
        <Card class="py-0 sm:py-0">
          <p v-if="isLoading && !items.length" class="py-12 text-center text-muted-foreground">{{ $t('common.loading') }}</p>
          <EmptyState v-else-if="!filteredItems.length" :icon="TrendingUp" :title="$t('common.noData')" />
          <ol v-else class="divide-y divide-border">
            <li v-for="(h, index) in filteredItems" :key="h.id" class="flex items-center gap-3 px-4 py-4 sm:gap-4 sm:px-6">
              <span class="w-6 shrink-0 text-center text-sm text-muted-foreground tabular-nums">{{ index + 1 }}</span>
              <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-muted text-foreground"><AssetLogo :symbol="h.ticker" :fallback-icon="h.isPositive ? TrendingUp : TrendingDown" /></span>
              <span class="min-w-0 flex-1"><span class="block truncate font-semibold text-foreground">{{ h.name }}</span><span class="block text-sm text-muted-foreground">{{ h.ticker }}</span></span>
              <span class="text-right"><span class="block font-semibold text-foreground tabular-nums">{{ formatCurrency(h.price, 'USD') }}</span><ChangeText class="text-xs" :percent="h.changePct ?? 0" /></span>
            </li>
          </ol>
        </Card>
        <p v-if="lastUpdate" class="text-center text-xs text-muted-foreground">{{ $t('investments.lastUpdate') }} {{ lastUpdate.toLocaleTimeString() }}</p>
      </template>
    </div>
  </DashboardLayout>
</template>
