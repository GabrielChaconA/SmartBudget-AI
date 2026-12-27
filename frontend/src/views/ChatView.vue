<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { ArrowUp, History, Plus, Settings, Sparkles, Trash2 } from '@lucide/vue'
import { isAxiosError } from 'axios'
import { useI18n } from 'vue-i18n'
import DashboardLayout from '@/components/DashboardLayout.vue'
import AssistantSettingsDialog from '@/components/chat/AssistantSettingsDialog.vue'
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import { useUser } from '@/composables/useUser'
import { getInitials } from '@/lib/utils'
import { aiChatService, type AiSettings, type ChatMessage, type ConversationSummary } from '@/services/aiChat'

const MAX_LENGTH = 1000
const STARTERS = ['debt', 'invest', 'spending', 'price']

const { t, locale } = useI18n()
const { user, fetchUser } = useUser()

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
})
</script>

<template>
  <DashboardLayout>
    <div class="mx-auto flex h-[calc(100vh-9.5rem)] max-w-3xl flex-col lg:h-[calc(100vh-7rem)]">
      <header class="flex items-center gap-3 pb-4">
        <span class="flex size-10 shrink-0 items-center justify-center rounded-xl bg-primary/15 text-primary">
          <Sparkles class="size-5" />
        </span>
        <div class="min-w-0 flex-1">
          <h1 class="text-lg font-semibold tracking-tight text-foreground">{{ $t('chat.title') }}</h1>
          <p class="hidden text-sm text-muted-foreground sm:block">{{ $t('chat.subtitle') }}</p>
        </div>
        <Button variant="ghost" size="icon" :aria-label="$t('chat.newChat')" :title="$t('chat.newChat')" @click="newChat">
          <Plus class="size-5" />
        </Button>
        <Button variant="ghost" size="icon" :aria-label="$t('chat.history')" :title="$t('chat.history')" :aria-expanded="showHistory" @click="showHistory = !showHistory">
          <History class="size-5" />
        </Button>
        <Button variant="ghost" size="icon" :disabled="!settings" :aria-label="$t('chat.settings')" :title="$t('chat.settings')" @click="showSettings = true">
          <Settings class="size-5" />
        </Button>
      </header>

      <section v-if="showHistory" class="mb-4 max-h-56 shrink-0 overflow-y-auto rounded-2xl border border-border bg-card p-2" :aria-label="$t('chat.history')">
        <p v-if="conversations.length === 0" class="p-3 text-sm text-muted-foreground">{{ $t('chat.noHistory') }}</p>
        <div v-for="c in conversations" :key="c.id" class="flex items-center gap-1">
          <button
            type="button"
            :class="['min-w-0 flex-1 truncate rounded-xl px-3 py-2 text-left text-sm hover:bg-muted', c.id === conversationId ? 'bg-muted font-medium' : '']"
            @click="openConversation(c.id)"
          >
            {{ c.title }}
          </button>
          <Button variant="ghost" size="icon" class="shrink-0 text-muted-foreground hover:text-destructive" :aria-label="$t('chat.delete')" @click="removeConversation(c.id)">
            <Trash2 class="size-4" />
          </Button>
        </div>
      </section>

      <div ref="scrollContainer" class="flex-1 space-y-5 overflow-y-auto rounded-2xl border border-border bg-card/40 p-4 sm:p-6" aria-live="polite">
        <p v-if="messages.length === 0" class="text-sm leading-relaxed text-muted-foreground">{{ $t('chat.welcome') }}</p>

        <div v-for="m in messages" :key="m.id" :class="['flex items-start gap-3', m.role === 'user' ? 'flex-row-reverse' : '']">
          <Avatar class="size-8 border border-border">
            <template v-if="m.role === 'user'">
              <AvatarImage v-if="user?.avatar" :src="user.avatar" :alt="user.name || ''" />
              <AvatarFallback class="text-xs font-medium">{{ getInitials(user?.name) }}</AvatarFallback>
            </template>
            <AvatarFallback v-else class="bg-primary/15 text-primary"><Sparkles class="size-4" /></AvatarFallback>
          </Avatar>
          <!-- Siempre como texto (nunca v-html): la respuesta del modelo no puede inyectar HTML. -->
          <div
            :class="[
              'max-w-[80%] whitespace-pre-line break-words rounded-2xl px-4 py-3 text-sm leading-relaxed',
              m.role === 'user' ? 'rounded-tr-sm bg-primary text-primary-foreground' : 'rounded-tl-sm bg-muted text-foreground'
            ]"
          >{{ m.content }}</div>
        </div>

        <div v-if="thinking" class="flex items-center gap-3" role="status" :aria-label="$t('chat.thinking')">
          <Avatar class="size-8 border border-border">
            <AvatarFallback class="bg-primary/15 text-primary"><Sparkles class="size-4" /></AvatarFallback>
          </Avatar>
          <div class="flex items-center gap-1 rounded-2xl rounded-tl-sm bg-muted px-4 py-3">
            <span class="size-2 animate-bounce rounded-full bg-muted-foreground [animation-delay:-0.3s]" />
            <span class="size-2 animate-bounce rounded-full bg-muted-foreground [animation-delay:-0.15s]" />
            <span class="size-2 animate-bounce rounded-full bg-muted-foreground" />
          </div>
        </div>
      </div>

      <div v-if="messages.length === 0 && !isDisabled" class="flex flex-wrap gap-2 pt-4">
        <Button v-for="s in STARTERS" :key="s" variant="outline" size="sm" class="rounded-full" @click="send($t(`chat.starters.${s}`))">
          {{ $t(`chat.starters.${s}`) }}
        </Button>
      </div>

      <div class="pt-4">
        <p v-if="error || isDisabled" role="alert" class="px-1 pb-2 text-sm text-destructive">{{ error || $t('chat.disabled') }}</p>
        <div class="flex items-end gap-2 rounded-2xl border border-input bg-background p-2 focus-within:ring-2 focus-within:ring-ring">
          <textarea
            v-model="input"
            :placeholder="$t('chat.placeholder')"
            :aria-label="$t('chat.placeholder')"
            :maxlength="MAX_LENGTH"
            :disabled="isDisabled"
            class="max-h-32 min-h-10 w-full resize-none bg-transparent px-2 py-2 text-sm outline-none placeholder:text-muted-foreground"
            rows="1"
            @keydown="handleKeyDown"
          />
          <Button class="size-9 shrink-0 rounded-full p-0" size="icon" :disabled="!input.trim() || thinking || isDisabled" :aria-label="$t('chat.send')" @click="send(input)">
            <ArrowUp class="size-4" />
          </Button>
        </div>
        <p class="px-1 pt-2 text-center text-xs text-muted-foreground">{{ $t('chat.disclaimer') }}</p>
      </div>
    </div>

    <AssistantSettingsDialog v-if="settings" v-model:open="showSettings" :settings="settings" @saved="settings = $event" />
  </DashboardLayout>
</template>
