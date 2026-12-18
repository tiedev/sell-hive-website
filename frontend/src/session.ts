import { reactive } from 'vue'
import { api } from './api'
import type { AppConfig } from './types'

export type Role = 'guest' | 'seller' | 'admin'

interface Session {
  loaded: boolean
  role: Role
  config: AppConfig
}

/** global state: who is logged in and the configuration of the backend */
export const session = reactive<Session>({
  loaded: false,
  role: 'guest',
  config: {
    online: true,
    displayTestModeInfo: false,
    enableRegistration: false,
    manyItemsMessage: false,
    tooMuchItemsMessage: false,
    itemsTransferred: false,
  },
})

export async function loadSession(): Promise<void> {
  const [config, auth] = await Promise.all([api.config(), api.auth()])
  session.config = config
  session.role = !auth.authenticated ? 'guest' : auth.admin ? 'admin' : 'seller'
  session.loaded = true
}

export function setRole(role: Role): void {
  session.role = role
}

/** start page for a role */
export function homeOf(role: Role): string {
  return role === 'admin' ? '/sellers' : role === 'seller' ? '/items' : '/'
}
