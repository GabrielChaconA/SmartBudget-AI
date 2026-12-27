import axios from 'axios'

export interface ChatMessage {
  id: number | string
  role: 'user' | 'assistant'
  content: string
}

export interface ConversationSummary {
  id: number
  title: string
  updated_at: string
}

export interface AiSettings {
  ai_enabled: boolean
  monthly_income: number
  payday: number
  declared_debt: number
}

export const aiChatService = {
  async send(message: string, conversationId: number | null, language: string) {
    const { data } = await axios.post<{ conversation: ConversationSummary; message: ChatMessage }>('/api/ai/chat', {
      message,
      conversation_id: conversationId,
      language,
    })
    return data
  },
  async conversations() {
    return (await axios.get<ConversationSummary[]>('/api/ai/conversations')).data
  },
  async conversation(id: number) {
    return (await axios.get<ConversationSummary & { messages: ChatMessage[] }>(`/api/ai/conversations/${id}`)).data
  },
  async remove(id: number) {
    await axios.delete(`/api/ai/conversations/${id}`)
  },
  async settings() {
    return (await axios.get<AiSettings>('/api/ai/settings')).data
  },
  async updateSettings(settings: AiSettings) {
    return (await axios.put<AiSettings>('/api/ai/settings', settings)).data
  },
}
