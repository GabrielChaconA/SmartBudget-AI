<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useStorage } from '@vueuse/core'
import { useI18n } from 'vue-i18n'
import {
  Bell, ChartColumnIncreasing, ChevronDown, CircleHelp, CreditCard, House, LogOut, Moon,
  PanelLeft, Sparkles, Sun, TrendingUp, User, Wallet,
} from '@lucide/vue'
import Logo from '@/components/Logo.vue'
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { useAuth } from '@/composables/useAuth'
import { useTheme } from '@/composables/useTheme'
import { useUser } from '@/composables/useUser'
import { getInitials } from '@/lib/utils'

const route = useRoute()
const router = useRouter()
const { t } = useI18n()
const { user, notifications, fetchNotifications } = useUser()
const { logout } = useAuth()
const { isDark, toggleDark } = useTheme()

const isSidebarOpen = useStorage('sidebar_open', true)

const navItems = computed(() => [
  { href: '/', label: t('nav.home'), icon: House, mobile: true },
  { href: '/funds', label: t('nav.funds'), icon: Wallet, mobile: false },
  { href: '/investments', label: t('nav.investments'), icon: TrendingUp, mobile: true },
  { href: '/chat', label: t('nav.assistant'), icon: Sparkles, mobile: true },
  { href: '/memberships', label: t('nav.memberships'), icon: CreditCard, mobile: true },
  { href: '/analytics', label: t('nav.analytics'), icon: ChartColumnIncreasing, mobile: true },
])
const mobileItems = computed(() => navItems.value.filter((i) => i.mobile))
const footerItems = computed(() => [
  { href: '/profile', label: t('nav.profile'), icon: User },
  { href: '/support', label: t('nav.support'), icon: CircleHelp },
])

const isActive = (href: string) =>
  route.path === href || (href === '/investments' && route.path === '/market-gainers')

const linkClass = (href: string) => [
  'flex h-11 items-center rounded-xl text-sm font-medium transition-colors',
  isSidebarOpen.value ? 'gap-3 px-3' : 'w-11 justify-center',
  isActive(href)
    ? 'bg-sidebar-accent text-sidebar-accent-foreground'
    : 'text-muted-foreground hover:bg-muted hover:text-foreground',
]

onMounted(fetchNotifications)
</script>

<template>
  <div class="min-h-dvh bg-background">
    <aside
      :class="[
        'fixed inset-y-0 left-0 z-30 hidden flex-col border-r border-sidebar-border bg-sidebar pb-4 transition-[width] duration-200 lg:flex',
        isSidebarOpen ? 'w-64 px-3' : 'w-[4.75rem] items-center px-0',
      ]"
    >
      <RouterLink to="/" :class="['flex h-16 shrink-0 items-center', isSidebarOpen ? 'px-2' : '']" aria-label="SmartBudget AI">
        <Logo :show-wordmark="isSidebarOpen" />
      </RouterLink>
      <nav class="mt-4 flex flex-1 flex-col gap-1" :aria-label="$t('nav.main')">
        <RouterLink
          v-for="item in navItems" :key="item.href" :to="item.href" :class="linkClass(item.href)"
          :title="isSidebarOpen ? undefined : item.label" :aria-label="item.label"
          :aria-current="isActive(item.href) ? 'page' : undefined"
        >
          <component :is="item.icon" class="size-5 shrink-0" aria-hidden="true" />
          <span v-if="isSidebarOpen">{{ item.label }}</span>
        </RouterLink>
        <div class="mt-auto flex flex-col gap-1 border-t border-sidebar-border pt-3">
          <RouterLink
            v-for="item in footerItems" :key="item.href" :to="item.href" :class="linkClass(item.href)"
            :title="isSidebarOpen ? undefined : item.label" :aria-label="item.label"
          >
            <component :is="item.icon" class="size-5 shrink-0" aria-hidden="true" />
            <span v-if="isSidebarOpen">{{ item.label }}</span>
          </RouterLink>
        </div>
      </nav>
    </aside>

    <div :class="['transition-[padding] duration-200', isSidebarOpen ? 'lg:pl-64' : 'lg:pl-[4.75rem]']">
      <header class="sticky top-0 z-20 flex h-16 items-center gap-2 border-b border-border bg-background/85 px-4 backdrop-blur-md sm:px-6 lg:px-8">
        <RouterLink to="/" class="lg:hidden" aria-label="SmartBudget AI"><Logo /></RouterLink>
        <Button
          variant="ghost" size="icon" class="-ml-2 hidden text-muted-foreground lg:inline-flex"
          :aria-label="$t('header.toggleMenu')" :title="$t('header.toggleMenu')" :aria-expanded="isSidebarOpen"
          @click="isSidebarOpen = !isSidebarOpen"
        >
          <PanelLeft class="size-5" />
        </Button>

        <div class="ml-auto flex items-center gap-1">
          <Button
            variant="ghost" size="icon" class="hidden text-muted-foreground sm:inline-flex"
            :aria-label="$t('profile.appearanceDesc')" :title="$t('profile.appearanceDesc')" @click="toggleDark()"
          >
            <Sun v-if="isDark" class="size-5" /><Moon v-else class="size-5" />
          </Button>

          <DropdownMenu>
            <DropdownMenuTrigger as-child>
              <Button variant="ghost" size="icon" class="relative text-muted-foreground" :aria-label="$t('header.notifications')">
                <Bell class="size-5" />
                <span v-if="notifications.length > 0" class="absolute top-2 right-2 size-2 rounded-full bg-primary ring-2 ring-background" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-[min(22rem,calc(100vw-2rem))]">
              <DropdownMenuLabel class="px-3 py-2 text-sm font-semibold text-foreground">{{ $t('header.notifications') }}</DropdownMenuLabel>
              <DropdownMenuSeparator />
              <p v-if="notifications.length === 0" class="px-4 py-8 text-center text-sm text-muted-foreground">{{ $t('header.noNotifications') }}</p>
              <div v-else class="max-h-80 overflow-y-auto">
                <DropdownMenuItem v-for="n in notifications" :key="n.id" class="flex flex-col items-start gap-1 px-3 py-2.5">
                  <span class="text-sm font-medium text-foreground">{{ n.title }}</span>
                  <span class="text-sm text-muted-foreground">{{ n.message }}</span>
                  <span class="text-xs text-muted-foreground">{{ new Date(n.created_at).toLocaleString() }}</span>
                </DropdownMenuItem>
              </div>
            </DropdownMenuContent>
          </DropdownMenu>

          <DropdownMenu v-if="user">
            <DropdownMenuTrigger as-child>
              <button type="button" class="ml-1 flex items-center gap-2 rounded-full p-1 transition-colors hover:bg-muted sm:pr-3" :aria-label="$t('header.myAccount')">
                <Avatar class="size-9">
                  <AvatarImage :src="user.avatar || ''" :alt="user.name || ''" />
                  <AvatarFallback class="bg-accent text-xs font-semibold text-accent-foreground">{{ getInitials(user.name) }}</AvatarFallback>
                </Avatar>
                <span class="hidden max-w-40 truncate text-sm font-medium text-foreground sm:block">{{ user.name }}</span>
                <ChevronDown class="hidden size-4 text-muted-foreground sm:block" aria-hidden="true" />
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-60">
              <DropdownMenuLabel class="px-3 py-2">
                <span class="block truncate text-sm font-semibold text-foreground">{{ user.name }}</span>
                <span class="block truncate text-xs font-normal text-muted-foreground">{{ user.email }}</span>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem class="gap-3 px-3 py-2.5" @click="router.push('/profile')"><User class="size-4" />{{ $t('header.profileSettings') }}</DropdownMenuItem>
              <DropdownMenuItem class="gap-3 px-3 py-2.5" @click="router.push('/support')"><CircleHelp class="size-4" />{{ $t('nav.support') }}</DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuItem class="gap-3 px-3 py-2.5 text-destructive focus:text-destructive" @click="logout"><LogOut class="size-4" />{{ $t('header.logOut') }}</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      <main class="mx-auto w-full max-w-6xl px-4 pt-6 pb-28 sm:px-6 sm:pt-8 lg:px-8 lg:pb-12">
        <slot />
      </main>
    </div>

    <nav
      class="fixed inset-x-0 bottom-0 z-30 grid grid-cols-5 border-t border-border bg-card pb-[env(safe-area-inset-bottom)] lg:hidden"
      :aria-label="$t('nav.main')"
    >
      <RouterLink
        v-for="item in mobileItems" :key="item.href" :to="item.href"
        :aria-current="isActive(item.href) ? 'page' : undefined"
        :class="['flex h-16 min-w-0 flex-col items-center justify-center gap-1 px-0.5 text-[0.6875rem] font-medium', isActive(item.href) ? 'text-primary' : 'text-muted-foreground']"
      >
        <component :is="item.icon" class="size-5" aria-hidden="true" />
        <span class="w-full truncate text-center">{{ item.label }}</span>
      </RouterLink>
    </nav>
  </div>
</template>
