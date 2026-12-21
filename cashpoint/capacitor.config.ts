import type { CapacitorConfig } from '@capacitor/cli'

// Android app (Capacitor): the built web app (dist/) in a WebView, see cashpoint/README.md
const config: CapacitorConfig = {
  appId: 'org.sellhive.cashpoint',
  appName: 'Sell-Hive Kasse',
  webDir: 'dist',
}

export default config
