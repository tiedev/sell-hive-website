import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

export default defineConfig({
  // images are static files in public/ (e.g. 'favicon.svg'), not modules to bundle
  plugins: [vue({ template: { transformAssetUrls: false } })],
  // relative asset paths: the build works in the Android app (Capacitor) and in any directory of a web server
  base: './',
  server: {
    port: 5174,
    // no proxy: the cashpoint calls the website directly (address entered in the app), like in the Android app;
    // the backend allows this for the cashpoint endpoints (CORS)
    // file change events do not reach a Docker container from the Windows file system
    watch: process.env.VITE_POLLING === 'true' ? { usePolling: true, interval: 300 } : undefined,
  },
})
