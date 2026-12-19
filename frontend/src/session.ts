import { reactive } from 'vue'
import { api } from './api'
import type { AppConfig, AuthState } from './types'

export type Role = 'guest' | 'seller' | 'admin'

interface Session {
  loaded: boolean
  role: Role
  /** enabled for the logged in seller by the admin: may mark items */
  permissions: { donation: boolean; multiSale: boolean }
  config: AppConfig
}

/** global state: who is logged in and the configuration of the backend */
export const session = reactive<Session>({
  loaded: false,
  role: 'guest',
  permissions: { donation: false, multiSale: false },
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
  setPermissions(auth)
  session.loaded = true
}

export function setRole(role: Role): void {
  session.role = role
  setPermissions({ authenticated: role !== 'guest', admin: role === 'admin' })
  if (role === 'seller') {
    // after the login: what the admin has enabled for the seller
    api.auth().then(setPermissions).catch(() => {})
  }
}

function setPermissions(auth: AuthState): void {
  session.permissions = { donation: !!auth.donation_enabled, multiSale: !!auth.multi_sale_enabled }
}

/** start page for a role */
export function homeOf(role: Role): string {
  return role === 'admin' ? '/sellers' : role === 'seller' ? '/items' : '/'
}
