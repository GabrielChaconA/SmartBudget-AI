<script setup lang="ts">
import { onMounted, ref, computed } from 'vue'
import {
  LayoutDashboard,
  ChartColumnIncreasing,
  User,
  Bell,
  Settings,
  Search,
  Sparkles,
  CreditCard,
  TrendingUp,
  LogOut,
  Camera,
  Menu,
  HelpCircle,
  Sun,
  Moon
} from '@lucide/vue'
import { useDark, useToggle } from '@vueuse/core'
import { useI18n } from 'vue-i18n'

import { cn } from "@/lib/utils"
import Logo from "@/components/Logo.vue"
import { Avatar, AvatarFallback, AvatarImage } from "@/components/ui/avatar"
import { getInitials } from "@/lib/utils"
import { Button } from "@/components/ui/button"
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { useUser } from '@/composables/useUser'
import { useAuth } from '@/composables/useAuth'
import { useRouter, useRoute } from 'vue-router'

const route = useRoute()
const router = useRouter()
const { user, notifications, fetchNotifications } = useUser()
const { logout } = useAuth()
const { t } = useI18n()

const isDark = useDark()
const toggleDark = useToggle(isDark)

onMounted(() => {
  fetchNotifications()
})

const isSidebarOpen = ref(true)

const navItems = computed(() => [
  { href: "/", label: t('nav.home'), short: t('nav.home'), icon: LayoutDashboard },
  { href: "/analytics", label: t('nav.analytics'), short: t('nav.analytics'), icon: ChartColumnIncreasing },
  { href: "/investments", label: t('nav.investments'), short: t('nav.investments'), icon: TrendingUp },
  { href: "/memberships", label: t('nav.memberships'), short: t('nav.memberships'), icon: CreditCard },
  { href: "/chat", label: t('nav.assistant'), short: t('nav.assistant'), icon: Sparkles },
  { href: "/profile", label: t('nav.profile'), short: t('nav.profile'), icon: User },
])

const isActive = (href: string) => route.path === href
</script>

<template>
  <div class="min-h-screen bg-background">
    <!-- Desktop sidebar -->
    <aside :class="cn(
      'fixed inset-y-0 left-0 z-30 hidden flex-col border-r border-border bg-sidebar py-6 lg:flex transition-all duration-300',
      isSidebarOpen ? 'w-64 px-4' : 'w-16 px-2 items-center'
    )">
      <div :class="cn('flex items-center gap-2', isSidebarOpen ? 'px-2' : 'justify-center')">
        <Button variant="ghost" size="icon" @click="isSidebarOpen = !isSidebarOpen" class="hidden lg:flex shrink-0" aria-label="Toggle Sidebar">
          <Menu class="size-5" />
        </Button>
        <Logo :showWordmark="isSidebarOpen" />
      </div>
      <nav class="flex flex-col gap-1 mt-8">
        <RouterLink
          v-for="item in navItems"
          :key="item.href"
          :to="item.href"
          :title="!isSidebarOpen ? item.label : undefined"
          :class="cn(
            'flex items-center rounded-xl py-2.5 text-sm font-medium transition-colors',
            isSidebarOpen ? 'gap-3 px-3' : 'justify-center w-10 h-10',
            isActive(item.href)
              ? 'bg-sidebar-accent text-sidebar-accent-foreground'
              : 'text-muted-foreground hover:bg-muted hover:text-foreground'
          )"
        >
          <component :is="item.icon" class="size-5 shrink-0" aria-hidden="true" />
          <span v-if="isSidebarOpen">{{ item.label }}</span>
        </RouterLink>
      </nav>

      <div class="mt-auto flex flex-col gap-1 pb-4">
        <RouterLink
          to="/support"
          :title="!isSidebarOpen ? 'Dudas' : undefined"
          :class="cn(
            'flex items-center rounded-xl py-2.5 text-sm font-medium transition-colors',
            isSidebarOpen ? 'gap-3 px-3' : 'justify-center w-10 h-10',
            isActive('/support')
              ? 'bg-sidebar-accent text-sidebar-accent-foreground'
              : 'text-muted-foreground hover:bg-muted hover:text-foreground'
          )"
        >
          <HelpCircle class="size-5 shrink-0" aria-hidden="true" />
          <span v-if="isSidebarOpen">{{ $t('nav.support') }}</span>
        </RouterLink>
      </div>
    </aside>

    <div :class="cn('transition-all duration-300', isSidebarOpen ? 'lg:pl-64' : 'lg:pl-16')">
      <!-- Header -->
      <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-border bg-background/80 px-4 backdrop-blur-sm sm:px-6 lg:px-8">
        <div class="flex items-center gap-3">
          <div class="lg:hidden">
            <Logo />
          </div>
        </div>
        <div class="relative hidden flex-1 items-center md:flex lg:ml-0">
          <!-- Search removed as requested -->
        </div>
        <div class="ml-auto flex items-center gap-1.5">
          <Button
            variant="ghost"
            size="icon"
            class="relative rounded-xl text-muted-foreground hover:text-foreground"
            @click="toggleDark()"
            aria-label="Toggle dark mode"
          >
            <Moon v-if="!isDark" class="size-5" />
            <Sun v-else class="size-5" />
          </Button>

          <DropdownMenu>
            <DropdownMenuTrigger as-child>
              <Button
                variant="ghost"
                size="icon"
                class="relative rounded-xl"
                aria-label="Notifications"
              >
                <Bell class="size-5" />
                <span v-if="notifications.length > 0" class="absolute right-2 top-2 size-2 rounded-full bg-primary ring-2 ring-background" />
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-80">
              <DropdownMenuLabel>{{ $t('header.notifications') }}</DropdownMenuLabel>
              <DropdownMenuSeparator />
              <div v-if="notifications.length === 0" class="p-4 text-center text-sm text-muted-foreground">
                {{ $t('header.noNotifications') }}
              </div>
              <div v-else class="max-h-[300px] overflow-y-auto">
                <DropdownMenuItem v-for="notif in notifications" :key="notif.id" class="flex flex-col items-start p-3">
                  <div class="font-medium text-sm">{{ notif.title }}</div>
                  <div class="text-xs text-muted-foreground mt-1">{{ notif.message }}</div>
                  <div class="text-[10px] text-muted-foreground mt-2">{{ new Date(notif.created_at).toLocaleString() }}</div>
                </DropdownMenuItem>
              </div>
            </DropdownMenuContent>
          </DropdownMenu>

          <DropdownMenu v-if="user">
            <DropdownMenuTrigger as-child>
              <button class="ml-1 flex items-center gap-2 rounded-xl p-1 hover:bg-muted outline-none">
                <Avatar class="size-9">
                  <AvatarImage :src="user?.avatar || ''" :alt="user?.name || 'User'" />
                  <AvatarFallback>{{ getInitials(user?.name) }}</AvatarFallback>
                </Avatar>
                <div class="hidden pr-2 text-left sm:block">
                  <p class="text-sm font-medium leading-none text-foreground">
                    {{ user.name || 'Anonymous' }}
                  </p>
                </div>
              </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuLabel>{{ $t('header.myAccount') }}</DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem @click="router.push('/profile')" class="cursor-pointer">
                <User class="mr-2 size-4" />
                <span>{{ $t('nav.profile') }}</span>
              </DropdownMenuItem>
              <DropdownMenuItem class="cursor-pointer">
                <Settings class="mr-2 size-4" />
                <span>{{ $t('header.settings') }}</span>
              </DropdownMenuItem>
              <DropdownMenuSeparator />
              <DropdownMenuItem @click="logout" class="cursor-pointer text-destructive focus:text-destructive">
                <LogOut class="mr-2 size-4" />
                <span>{{ $t('header.logOut') }}</span>
              </DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>

      <!-- Main content -->
      <main class="px-4 pb-24 pt-6 sm:px-6 lg:px-8 lg:pb-10">
        <slot />
      </main>
    </div>

    <!-- Mobile bottom navigation -->
    <nav class="fixed inset-x-0 bottom-0 z-30 flex border-t border-border bg-card lg:hidden">
      <RouterLink
        v-for="item in navItems"
        :key="item.href"
        :to="item.href"
        :class="cn(
          'flex flex-1 flex-col items-center gap-1 py-3 text-xs font-medium transition-colors',
          isActive(item.href) ? 'text-primary' : 'text-muted-foreground'
        )"
      >
        <component :is="item.icon" class="size-5" aria-hidden="true" />
        {{ item.short }}
      </RouterLink>
    </nav>
  </div>
</template>
