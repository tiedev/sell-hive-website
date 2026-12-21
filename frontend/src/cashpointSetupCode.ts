import QRCode from 'qrcode'

// QR code for the setup of the cashpoint app (page "Kassen"): JSON with the address of the website and the secret of
// the cashpoint, read by the app on its page "Einstellungen" (cashpoint/src/setupCode.ts)

export const SETUP_CODE_TYPE = 'sell-hive-cashpoint'

export function setupCodeText(url: string, secret: string): string {
  return JSON.stringify({ type: SETUP_CODE_TYPE, url, secret })
}

/** the QR code as SVG markup (generated, contains no input as text) */
export function setupCodeSvg(url: string, secret: string): Promise<string> {
  return QRCode.toString(setupCodeText(url, secret), { type: 'svg', errorCorrectionLevel: 'M', margin: 4 })
}
