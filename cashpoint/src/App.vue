<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { register, savedConnection, savedForcedOffline } from './state'
import SaleView from './views/SaleView.vue'
import AcceptView from './views/AcceptView.vue'
import HistoryView from './views/HistoryView.vue'
import SearchView from './views/SearchView.vue'
import SetupView from './views/SetupView.vue'

/** the cashpoint asks the website this often (heartbeat, queued sales, data), seconds */
const TICK_SECONDS = 15

type View = 'accept' | 'search' | 'sale' | 'history' | 'setup'
const view = ref<View>('sale')
const started = ref(false)
/** burger menu opened (narrow screens) */
const menuOpen = ref(false)

const views: { view: View; text: string }[] = [
  { view: 'accept', text: 'Annahme' },
  { view: 'search', text: 'Suche' },
  { view: 'sale', text: 'Verkauf' },
  { view: 'history', text: 'Verlauf' },
  { view: 'setup', text: 'Einstellungen' },
]

function go(next: View) {
  view.value = next
  menuOpen.value = false
}

const status = computed(() => {
  if (register.connection === null) {
    return { text: 'Nicht eingerichtet', css: 'text-bg-secondary' }
  }
  if (register.invalidSecret) {
    return { text: 'Schlüssel ungültig', css: 'text-bg-danger' }
  }
  if (register.forcedOffline) {
    return { text: 'Offline (manuell)', css: 'text-bg-warning' }
  }
  return register.reachable ? { text: 'Online', css: 'text-bg-success' } : { text: 'Offline', css: 'text-bg-warning' }
})

let timer: ReturnType<typeof setInterval> | undefined
const tick = () => register.tick()

onMounted(async () => {
  const connection = savedConnection()
  await register.start(connection, savedForcedOffline())
  started.value = true
  if (connection === null) {
    view.value = 'setup'
  }
  timer = setInterval(tick, TICK_SECONDS * 1000)
  window.addEventListener('online', tick)
  document.addEventListener('visibilitychange', onVisible)
})

onBeforeUnmount(() => {
  clearInterval(timer)
  window.removeEventListener('online', tick)
  document.removeEventListener('visibilitychange', onVisible)
})

function onVisible() {
  if (document.visibilityState === 'visible') {
    tick()
  }
}
</script>

<template>
  <!-- below md the pages are in a burger menu; Bootstrap's JavaScript is not used, Vue opens and closes it -->
  <nav class="navbar navbar-expand-md bg-body-tertiary border-bottom px-2">
    <div class="container-fluid px-0">
      <span class="navbar-brand d-flex align-items-center gap-2 me-2 brand">
        <img src="favicon.svg" alt="" width="28" height="28">
        <span class="d-none d-sm-inline">Kasse</span>
        <span v-if="register.info" class="fw-semibold text-truncate">{{ register.info.cashpoint.name }}</span>
      </span>
      <div class="d-flex align-items-center gap-2 ms-auto order-md-last">
        <span class="badge fs-6" :class="status.css" :title="register.lastProblem ?? ''">{{ status.text }}</span>
        <button type="button" class="navbar-toggler position-relative" aria-controls="menu" :aria-expanded="menuOpen"
                aria-label="Menü" @click="menuOpen = !menuOpen">
          <span class="navbar-toggler-icon"></span>
          <span v-if="register.queuedCount && !menuOpen"
                class="position-absolute top-0 start-100 translate-middle badge rounded-pill text-bg-warning">
            {{ register.queuedCount }}
          </span>
        </button>
      </div>
      <div id="menu" class="collapse navbar-collapse" :class="{ show: menuOpen }">
        <ul class="navbar-nav me-auto">
          <li v-for="entry in views" :key="entry.view" class="nav-item">
            <button type="button" class="nav-link" :class="{ active: view === entry.view }"
                    :aria-current="view === entry.view ? 'page' : undefined" @click="go(entry.view)">
              {{ entry.text }}
              <span v-if="entry.view === 'history' && register.queuedCount" class="badge text-bg-warning"
                    title="offline verkauft oder angenommen, noch nicht gesendet">
                {{ register.queuedCount }}
              </span>
            </button>
          </li>
        </ul>
      </div>
    </div>
  </nav>

  <main class="container-fluid py-3">
    <p v-if="!started" class="text-body-secondary">Lädt …</p>
    <template v-else>
      <!-- v-show: a running card payment, the cart, the acceptance and the search stay when switching to another view -->
      <!-- (the div: v-show does not work on a component with several root elements) -->
      <div v-show="view === 'sale'"><SaleView :active="view === 'sale'" @setup="go('setup')" /></div>
      <div v-show="view === 'accept'"><AcceptView :active="view === 'accept'" @setup="go('setup')" /></div>
      <div v-show="view === 'search'"><SearchView /></div>
      <HistoryView v-if="view === 'history'" />
      <SetupView v-else-if="view === 'setup'" @done="view = 'sale'" />
    </template>
  </main>
</template>
