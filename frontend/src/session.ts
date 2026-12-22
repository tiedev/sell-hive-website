import { reactive } from 'vue'
import { api } from './api'
import type { AppConfig, AuthState } from './types'

export type Role = 'guest' | 'seller' | 'admin'

interface Session {
  loaded: boolean
  role: Role
  /** enabled for the logged in seller by the admin: may mark items */
  permissions: { donation: boolean; multiSale: boolean }
  /** the logged in seller has entered name, address and IBAN (page "Meine Daten") */
  profileComplete: boolean
  /** the admin is logged in as the seller (navbar: "Admin" goes back to the administration) */
  adminAsSeller: boolean
  config: AppConfig
}

/** global state: who is logged in and the configuration of the backend */
export const session = reactive<Session>({
  loaded: false,
  role: 'guest',
  permissions: { donation: false, multiSale: false },
  profileComplete: false,
  adminAsSeller: false,
  config: {
    online: true,
    enableRegistration: false,
    startTitle: '',
    noticeError: false,
    noticeErrorText: '',
    noticeWarning: false,
    noticeWarningText: '',
    noticeSuccess: false,
    noticeSuccessText: '',
    noticeInfo: false,
    noticeInfoText: '',
    startText: '',
    sellerLimitMaxStep: 300,
    sellerLimitAutoAccept: 10,
    itemPriceMin: null,
    itemPriceMax: null,
  },
})

export async function loadSession(): Promise<void> {
  const [config, auth] = await Promise.all([api.config(), api.auth()])
  session.config = config
  session.role = !auth.authenticated ? 'guest' : auth.admin ? 'admin' : 'seller'
  setPermissions(auth)
  session.loaded = true
}

export async function setRole(role: Role): Promise<void> {
  session.role = role
  setPermissions({ authenticated: role !== 'guest', admin: role === 'admin' })
  if (role === 'seller') {
    // after the login: what the admin has enabled for the seller, whether the profile is complete
    try {
      setPermissions(await api.auth())
    } catch {
      // keep the defaults
    }
  }
}

function setPermissions(auth: AuthState): void {
  session.permissions = { donation: !!auth.donation_enabled, multiSale: !!auth.multi_sale_enabled }
  session.profileComplete = !!auth.profile_complete
  session.adminAsSeller = !!auth.admin_as_seller
}

/** start page for a role: a seller without name, address and IBAN starts on the page "Meine Daten" */
export function homeOf(role: Role): string {
  if (role === 'seller') {
    return session.profileComplete ? '/items' : '/profile'
  }
  return role === 'admin' ? '/sellers' : '/'
}
