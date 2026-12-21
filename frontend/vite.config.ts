import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'

// backend (REST API) for the dev server proxy: the 'app' container in compose.yaml
const backend = process.env.BACKEND_URL ?? 'http://localhost:8080'

export default defineConfig({
  // images are static files in public/ (referenced relatively, e.g. 'img/...'), not modules to bundle
  plugins: [vue({ template: { transformAssetUrls: false } })],
  // relative asset paths: the build works in any directory of the web server (common.basePath)
  base: './',
  server: {
    port: 5173,
    // the browser only talks to the dev server: same origin, so the PHP session cookie just works; as on the web
    // server, everything of the backend (REST API, API docs, generated PDFs) is below /backend
    proxy: {
      '/backend': backend,
    },
    // file change events do not reach a Docker container from the Windows file system
    watch: process.env.VITE_POLLING === 'true' ? { usePolling: true, interval: 300 } : undefined,
  },
})
