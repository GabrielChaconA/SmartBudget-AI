<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter, useRoute } from 'vue-router'
import Logo from '@/components/Logo.vue'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useAuth } from '@/composables/useAuth'
import { Loader2, Sparkles, TrendingUp, Wallet } from '@lucide/vue'
import ErrorNote from '@/components/common/ErrorNote.vue'

const BENEFITS = [
  { key: 'funds', icon: Wallet },
  { key: 'investments', icon: TrendingUp },
  { key: 'assistant', icon: Sparkles },
]
const { t } = useI18n()

const activeTab = ref('login')

// Login refs
const email = ref('')
const password = ref('')

// Register refs
const regName = ref('')
const regEmail = ref('')
const regPassword = ref('')
const regPasswordConfirm = ref('')

const { login, register, isLoading, error } = useAuth()
watch(activeTab, () => { error.value = null })
const router = useRouter()
const route = useRoute()

onMounted(() => {
  if (route.query.code) {
    // Login con Google: el backend entrega un código de un solo uso (60 s) que se
    // canjea por el token; el token ya no viaja en la URL (SEC-03 / V-05).
    const code = route.query.code as string;
    router.replace({ path: '/login' }); // quita el código de la URL y del historial
    import('axios').then(async ({ default: axios }) => {
      try {
        const { data } = await axios.post('/api/auth/google/exchange', { code });
        localStorage.setItem('auth_token', data.access_token);
        axios.defaults.headers.common['Authorization'] = `Bearer ${data.access_token}`;
        router.push('/');
      } catch {
        error.value = t('login.googleError');
      }
    });
  } else if (route.query.error) {
    error.value = t('login.googleError');
  }
})

const handleLogin = async () => {
  const success = await login(email.value, password.value)
  if (success) {
    router.push('/')
  }
}

const handleRegister = async () => {
  if (regPassword.value !== regPasswordConfirm.value) {
    error.value = t('login.passwordMismatch');
    return
  }
  if (register) {
    const success = await register(regName.value, regEmail.value, regPassword.value)
    if (success) router.push('/')
  }
}

const handleGoogleLogin = () => {
  const apiBase = import.meta.env.VITE_API_URL || 'http://localhost:8000'
  window.location.href = `${apiBase}/api/auth/google/redirect`
}

</script>

<template>
  <main class="dark grid min-h-dvh bg-background text-foreground lg:grid-cols-[minmax(0,11fr)_minmax(0,9fr)]">
    <section class="hidden flex-col justify-between border-r border-border bg-[radial-gradient(circle_at_15%_10%,#14301f_0%,transparent_55%)] p-12 lg:flex xl:p-16">
      <Logo />
      <div class="max-w-xl">
        <h1 class="text-4xl leading-tight font-semibold tracking-tight text-balance xl:text-5xl">{{ $t('login.headline') }}</h1>
        <ul class="mt-10 flex flex-col gap-6">
          <li v-for="b in BENEFITS" :key="b.key" class="flex items-start gap-4">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"><component :is="b.icon" class="size-5" aria-hidden="true" /></span>
            <div>
              <h2 class="font-semibold">{{ $t(`login.benefits.${b.key}.title`) }}</h2>
              <p class="mt-0.5 text-muted-foreground">{{ $t(`login.benefits.${b.key}.text`) }}</p>
            </div>
          </li>
        </ul>
      </div>
      <p class="text-sm text-muted-foreground">{{ $t('login.privacy') }}</p>
    </section>

    <section class="flex flex-col items-center justify-start px-5 py-8 sm:justify-center sm:px-8">
      <div class="w-full max-w-md">
        <Logo class="mb-10 lg:hidden" />
        <h2 class="text-3xl font-semibold tracking-tight">{{ $t(activeTab === 'login' ? 'login.welcome' : 'login.createAccount') }}</h2>
        <p class="mt-2 text-muted-foreground">{{ $t(activeTab === 'login' ? 'login.signInHint' : 'login.registerHint') }}</p>

        <Tabs v-model="activeTab" class="mt-8 gap-6">
          <TabsList class="grid w-full grid-cols-2">
            <TabsTrigger value="login">{{ $t('login.loginTab') }}</TabsTrigger>
            <TabsTrigger value="register">{{ $t('login.registerTab') }}</TabsTrigger>
          </TabsList>
          <ErrorNote v-if="error">{{ error }}</ErrorNote>

          <TabsContent value="login">
            <form class="flex flex-col gap-5" @submit.prevent="handleLogin">
                <div class="grid gap-2"><Label for="email">{{ $t('login.email') }}</Label><Input id="email" v-model="email" type="email" autocomplete="email" class="h-12" required /></div>
                <div class="grid gap-2"><Label for="password">{{ $t('login.password') }}</Label><Input id="password" v-model="password" type="password" autocomplete="current-password" class="h-12" required /></div>
              <Button type="submit" size="lg" :disabled="isLoading"><Loader2 v-if="isLoading" class="animate-spin" />{{ $t('login.signIn') }}</Button>
            </form>
          </TabsContent>
          <TabsContent value="register">
            <form class="flex flex-col gap-5" @submit.prevent="handleRegister">
                <div class="grid gap-2"><Label for="regName">{{ $t('login.name') }}</Label><Input id="regName" v-model="regName" type="text" autocomplete="name" class="h-12" required /></div>
                <div class="grid gap-2"><Label for="regEmail">{{ $t('login.email') }}</Label><Input id="regEmail" v-model="regEmail" type="email" autocomplete="email" class="h-12" required /></div>
              <div class="grid gap-5 sm:grid-cols-2 sm:gap-3">
                <div class="grid gap-2"><Label for="regPassword">{{ $t('login.password') }}</Label><Input id="regPassword" v-model="regPassword" type="password" autocomplete="new-password" class="h-12" required /></div>
                <div class="grid gap-2"><Label for="regPasswordConfirm">{{ $t('login.confirmPassword') }}</Label><Input id="regPasswordConfirm" v-model="regPasswordConfirm" type="password" autocomplete="new-password" class="h-12" required /></div>
              </div>
              <Button type="submit" size="lg" :disabled="isLoading"><Loader2 v-if="isLoading" class="animate-spin" />{{ $t('login.signUp') }}</Button>
            </form>
          </TabsContent>
        </Tabs>

        <div class="my-6 flex items-center gap-3 text-sm text-muted-foreground"><span class="h-px flex-1 bg-border" />{{ $t('login.or') }}<span class="h-px flex-1 bg-border" /></div>
        <Button variant="outline" size="lg" class="w-full" @click="handleGoogleLogin">
          <svg viewBox="0 0 24 24" aria-hidden="true" class="size-5">
            <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 0 1-2.2 3.32v2.77h3.57c2.08-1.92 3.27-4.74 3.27-8.1Z" />
            <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.65l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84A11 11 0 0 0 12 23Z" />
            <path fill="#FBBC05" d="M5.84 14.11a6.6 6.6 0 0 1 0-4.22V7.05H2.18a11 11 0 0 0 0 9.9l3.66-2.84Z" />
            <path fill="#EA4335" d="M12 4.75c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 1.46 14.97.5 12 .5A11 11 0 0 0 2.18 7.05l3.66 2.84C6.71 6.68 9.14 4.75 12 4.75Z" />
          </svg>
          {{ $t('login.continueWithGoogle') }}
        </Button>
      </div>
    </section>
  </main>
</template>
