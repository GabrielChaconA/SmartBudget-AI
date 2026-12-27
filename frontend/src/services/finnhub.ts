import axios from 'axios'

// Las llaves viven en el backend (config/market.php): aquí solo se usa el proxy autenticado.
const BASE_URL = '/api/market/finnhub'

export interface FinnhubQuote {
  c: number; // Current price
  d: number; // Change
  dp: number; // Percent change
  h: number; // High
  l: number; // Low
  o: number; // Open
  pc: number; // Previous close
}

const cache = new Map<string, { data: FinnhubQuote, timestamp: number }>()
const CACHE_DURATION_MS = 60000 // 1 minute

export const finnhubService = {
  async getQuote(symbol: string): Promise<FinnhubQuote> {
    const cached = cache.get(symbol)
    if (cached && (Date.now() - cached.timestamp < CACHE_DURATION_MS)) {
      return cached.data
    }

    try {
      const response = await axios.get(`${BASE_URL}/quote`, {
        params: {
          symbol
        }
      })
      cache.set(symbol, { data: response.data, timestamp: Date.now() })
      return response.data
    } catch (error) {
      throw error
    }
  }
}
