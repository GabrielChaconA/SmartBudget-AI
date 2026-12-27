<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { ArrowUp, History, Plus, SlidersHorizontal, Sparkles, Trash2 } from '@lucide/vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import DashboardLayout from '@/components/DashboardLayout.vue'
import AssistantSettingsDialog from '@/components/chat/AssistantSettingsDialog.vue'
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import { useUser } from '@/composables/useUser'
import { getInitials } from '@/lib/utils'
import { aiChatService, type AiSettings, type ChatMessage, type ConversationSummary } from '@/services/aiChat'

const MAX_LENGTH = 1000
const STARTERS = ['portfolio', 'best', 'subscription', 'debt', 'history', 'price']

const { t, locale } = useI18n()
const { user, fetchUser } = useUser()
const route = useRoute()
const router = useRouter()

const messages = ref<ChatMessage[]>([])
const conversations = ref<ConversationSummary[]>([])
const conversationId = ref<number | null>(null)
const settings = ref<AiSettings | null>(null)
const input = ref('')
const thinking = ref(false)
const error = ref('')
const showHistory = ref(false)
const showSettings = ref(false)
const scrollContainer = ref<HTMLDivElement | null>(null)

const isDisabled = computed(() => settings.value?.ai_enabled === false)

async function scrollToBottom() {
  await nextTick()
  scrollContainer.value?.scrollTo({ top: scrollContainer.value.scrollHeight, behavior: 'smooth' })
}

function errorText(e: unknown): string {
  const status = isAxiosError(e) ? e.response?.status : undefined
  if (status === 429) return t('chat.errors.busy')
  if (status === 403) return t('chat.disabled')
  if (status === 503) return t('chat.errors.unavailable')
  return t('chat.errors.generic')
}

async function send(text: string) {
  const content = text.trim()
  if (!content || thinking.value || isDisabled.value) return

  const pending: ChatMessage = { id: `pending-${Date.now()}`, role: 'user', content }
  messages.value.push(pending)
  input.value = ''
  error.value = ''
  thinking.value = true
  scrollToBottom()

  try {
    const { conversation, message } = await aiChatService.send(content, conversationId.value, locale.value)
    messages.value.push(message)
    conversationId.value = conversation.id
    conversations.value = [conversation, ...conversations.value.filter((c) => c.id !== conversation.id)]
  } catch (e) {
    // El servidor no guardó nada: el texto vuelve al cuadro para reintentar.
    messages.value = messages.value.filter((m) => m.id !== pending.id)
    input.value = content
    error.value = errorText(e)
  } finally {
    thinking.value = false
    scrollToBottom()
  }
}

function newChat() {
  if (thinking.value) return
  conversationId.value = null
  messages.value = []
  error.value = ''
  showHistory.value = false
}

async function openConversation(id: number) {
  if (thinking.value) return
  error.value = ''
  try {
    messages.value = (await aiChatService.conversation(id)).messages
    conversationId.value = id
    showHistory.value = false
    scrollToBottom()
  } catch {
    error.value = t('chat.errors.load')
  }
}

async function removeConversation(id: number) {
  if (thinking.value || !window.confirm(t('chat.deleteConfirm'))) return
  try {
    await aiChatService.remove(id)
    conversations.value = conversations.value.filter((c) => c.id !== id)
    if (conversationId.value === id) {
      conversationId.value = null
      messages.value = []
    }
  } catch {
    error.value = t('chat.errors.generic')
  }
}

function handleKeyDown(e: KeyboardEvent) {
  if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
    e.preventDefault()
    send(input.value)
  }
}

onMounted(async () => {
  fetchUser()
  try {
    ;[settings.value, conversations.value] = await Promise.all([aiChatService.settings(), aiChatService.conversations()])
  } catch {
    error.value = t('chat.errors.load')
  }
  // Pregunta elegida en Inicio: se envía una vez y se quita de la URL.
  const question = route.query.q
  if (typeof question === 'string' && question) {
    router.replace({ path: '/chat' })
    send(question)
  }
})
</script>

<template>
  <DashboardLayout>
    <!-- Alto fijo: cabecera (4rem), márgenes y, en móvil, la barra inferior. -->
    <div class="flex h-[calc(100dvh-11.5rem)] min-h-96 gap-6 sm:h-[calc(100dvh-12rem)] lg:h-[calc(100dvh-9rem)]">
      <aside
        :class="['min-h-0 w-full shrink-0 flex-col gap-3 rounded-2xl border border-border bg-card p-3 lg:flex lg:w-64', showHistory ? 'flex' : 'hidden']"
        :aria-label="$t('chat.history')"
      >
        <Button variant="outline" class="w-full" @click="newChat"><Plus />{{ $t('chat.newChat') }}</Button>
        <p class="px-2 pt-1 text-xs font-medium text-muted-foreground">{{ $t('chat.history') }}</p>
        <div class="min-h-0 flex-1 overflow-y-auto">
          <p v-if="conversations.length === 0" class="px-2 py-3 text-sm text-muted-foreground">{{ $t('chat.noHistory') }}</p>
          <div v-for="c in conversations" :key="c.id" :class="['flex items-center rounded-xl pr-1', c.id === conversationId ? 'bg-accent text-accent-foreground' : 'text-foreground hover:bg-muted']">
            <button type="button" class="min-h-11 min-w-0 flex-1 truncate px-3 text-left text-sm" @click="openConversation(c.id)">{{ c.title }}</button>
            <Button variant="ghost" size="icon-xs" class="text-muted-foreground hover:text-destructive" :aria-label="`${$t('chat.delete')}: ${c.title}`" @click="removeConversation(c.id)"><Trash2 /></Button>
          </div>
        </div>
      </aside>

      <section :class="['min-w-0 flex-1 flex-col overflow-hidden rounded-2xl border border-border bg-card lg:flex', showHistory ? 'hidden' : 'flex']">
        <header class="flex items-center gap-3 border-b border-border px-4 py-3 sm:px-5">
          <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-accent text-accent-foreground"><Sparkles class="size-5" aria-hidden="true" /></span>
          <div class="min-w-0 flex-1">
            <h1 class="truncate font-semibold text-foreground">{{ $t('chat.title') }}</h1>
            <p class="hidden truncate text-sm text-muted-foreground sm:block">{{ $t('chat.subtitle') }}</p>
          </div>
          <Button variant="ghost" size="icon" class="text-muted-foreground lg:hidden" :aria-label="$t('chat.history')" :title="$t('chat.history')" @click="showHistory = true"><History class="size-5" /></Button>
          <Button variant="ghost" size="icon" class="text-muted-foreground" :disabled="!settings" :aria-label="$t('chat.settings')" :title="$t('chat.settings')" @click="showSettings = true"><SlidersHorizontal class="size-5" /></Button>
        </header>

        <div ref="scrollContainer" class="min-h-0 flex-1 overflow-y-auto px-4 py-5 sm:px-6" aria-live="polite">
          <div v-if="messages.length === 0 && !thinking" class="mx-auto flex min-h-full max-w-2xl flex-col justify-center gap-6">
            <div class="text-center">
              <h2 class="text-xl font-semibold tracking-tight text-foreground sm:text-2xl">{{ $t('chat.emptyTitle') }}</h2>
              <p class="mx-auto mt-2 max-w-lg text-sm leading-relaxed text-muted-foreground">{{ $t('chat.welcome') }}</p>
            </div>
            <div v-if="!isDisabled" class="grid gap-2 sm:grid-cols-2">
              <button
                v-for="s in STARTERS" :key="s" type="button"
                class="min-h-12 rounded-xl border border-border px-4 py-3 text-left text-sm text-foreground transition-colors hover:border-primary/60 hover:bg-muted/50"
                @click="send($t(`chat.starters.${s}`))"
              >
                {{ $t(`chat.starters.${s}`) }}
              </button>
            </div>
          </div>

          <div v-else class="mx-auto flex max-w-3xl flex-col gap-5">
            <div v-for="m in messages" :key="m.id" :class="['flex items-start gap-3', m.role === 'user' ? 'flex-row-reverse' : '']">
              <Avatar class="size-8 max-sm:hidden">
                <template v-if="m.role === 'user'">
                  <AvatarImage v-if="user?.avatar" :src="user.avatar" :alt="user.name || ''" />
                  <AvatarFallback class="text-xs font-medium">{{ getInitials(user?.name) }}</AvatarFallback>
                </template>
                <AvatarFallback v-else class="bg-accent text-accent-foreground"><Sparkles class="size-4" /></AvatarFallback>
              </Avatar>
              <!-- Siempre como texto (nunca v-html): la respuesta del modelo no puede inyectar HTML. -->
              <div :class="['max-w-[88%] rounded-2xl px-4 py-3 text-sm leading-relaxed break-words whitespace-pre-line sm:max-w-[80%]', m.role === 'user' ? 'rounded-tr-sm bg-primary text-primary-foreground' : 'rounded-tl-sm bg-muted text-foreground']">{{ m.content }}</div>
            </div>
            <div v-if="thinking" class="flex items-center gap-3 text-sm text-muted-foreground" role="status">
              <span class="flex gap-1 rounded-2xl bg-muted px-4 py-3.5" aria-hidden="true">
                <span v-for="d in [0, 150, 300]" :key="d" class="size-1.5 animate-bounce rounded-full bg-muted-foreground" :style="{ animationDelay: `${d}ms` }" />
              </span>
              {{ $t('chat.thinking') }}
            </div>
          </div>
        </div>

        <footer class="border-t border-border p-3 sm:px-5 sm:py-4">
          <div class="mx-auto max-w-3xl">
            <p v-if="error || isDisabled" role="alert" class="pb-2 text-sm text-destructive">{{ error || $t('chat.disabled') }}</p>
            <div class="flex items-end gap-2 rounded-2xl border border-input bg-background p-1.5 focus-within:border-ring focus-within:ring-3 focus-within:ring-ring/30">
              <textarea
                v-model="input" rows="1" :placeholder="$t('chat.placeholder')" :aria-label="$t('chat.placeholder')" :maxlength="MAX_LENGTH" :disabled="isDisabled"
                class="field-sizing-content max-h-32 min-h-10 w-full resize-none bg-transparent px-3 py-2 text-base outline-none placeholder:text-muted-foreground md:text-sm"
                @keydown="handleKeyDown"
              />
              <Button size="icon" :disabled="!input.trim() || thinking || isDisabled" :aria-label="$t('chat.send')" @click="send(input)"><ArrowUp class="size-5" /></Button>
            </div>
            <p class="pt-2 text-center text-xs text-muted-foreground">{{ $t('chat.disclaimer') }}</p>
          </div>
        </footer>
      </section>
    </div>
    <AssistantSettingsDialog v-if="settings" v-model:open="showSettings" :settings="settings" @saved="settings = $event" />
  </DashboardLayout>
</template>
