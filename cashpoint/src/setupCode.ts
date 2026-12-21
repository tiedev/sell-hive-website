// QR code for the setup of the app: shown on the page "Kassen" of the website (frontend/src/cashpointSetupCode.ts),
// JSON with the address of the website and the secret of the cashpoint, e.g.
// {"type":"sell-hive-cashpoint","url":"https://example.org/flohmarkt","secret":"..."}
import type { Connection } from './register'

export const SETUP_CODE_TYPE = 'sell-hive-cashpoint'

/** the connection in the text of a scanned QR code; null: not a QR code of a cashpoint */
export function connectionOfSetupCode(text: string): Connection | null {
  let value: unknown
  try {
    value = JSON.parse(text)
  } catch {
    return null
  }
  if (typeof value !== 'object' || value === null) {
    return null
  }
  const { type, url, secret } = value as Record<string, unknown>
  if (type !== SETUP_CODE_TYPE || typeof url !== 'string' || typeof secret !== 'string') {
    return null
  }
  const cleanUrl = url.trim().replace(/\/+$/, '')
  const cleanSecret = secret.trim()
  // the same rules as for typed values (SetupView) and for the header of the secret (api.ts)
  if (!/^https?:\/\/\S+$/.test(cleanUrl) || !/^[\x21-\x7e]+$/.test(cleanSecret)) {
    return null
  }
  return { url: cleanUrl, secret: cleanSecret }
}
