import { reactive } from 'vue'
import { Register, type Connection } from './register'
import { IdbStore } from './store'

const CONNECTION_KEY = 'sell-hive-cashpoint.connection'
const OFFLINE_KEY = 'sell-hive-cashpoint.forcedOffline'

/** the cashpoint of the app (reactive: the views show its state) */
export const register = reactive(new Register(new IdbStore())) as Register

export function savedConnection(): Connection | null {
  try {
    const value = JSON.parse(localStorage.getItem(CONNECTION_KEY) ?? 'null')
    return value && typeof value.url === 'string' && typeof value.secret === 'string' ? value : null
  } catch {
    return null
  }
}

export function saveConnection(connection: Connection): void {
  localStorage.setItem(CONNECTION_KEY, JSON.stringify(connection))
}

export function savedForcedOffline(): boolean {
  return localStorage.getItem(OFFLINE_KEY) === '1'
}

export function saveForcedOffline(forced: boolean): void {
  localStorage.setItem(OFFLINE_KEY, forced ? '1' : '0')
}
