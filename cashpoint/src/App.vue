<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { register, savedConnection, savedForcedOffline } from './state'
import SaleView from './views/SaleView.vue'
import AcceptView from './views/AcceptView.vue'
import HistoryView from './views/HistoryView.vue'
import SetupView from './views/SetupView.vue'

/** the cashpoint asks the website this often (heartbeat, queued sales, data), seconds */
const TICK_SECONDS = 15

type View = 'sale' | 'accept' | 'history' | 'setup'
const view = ref<View>('sale')
const started = ref(false)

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
  <nav class="navbar navbar-expand bg-body-tertiary border-bottom px-2">
    <span class="navbar-brand d-flex align-items-center gap-2 me-2">
      <img src="favicon.svg" alt="" width="28" height="28">
      <span class="d-none d-sm-inline">Kasse</span>
      <span v-if="register.info" class="fw-semibold">{{ register.info.cashpoint.name }}</span>
    </span>
    <ul class="navbar-nav me-auto">
      <li class="nav-item">
        <button type="button" class="nav-link" :class="{ active: view === 'sale' }" @click="view = 'sale'">Kasse</button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link" :class="{ active: view === 'accept' }" @click="view = 'accept'">Annahme</button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link" :class="{ active: view === 'history' }" @click="view = 'history'">
          Verlauf
          <span v-if="register.queuedCount" class="badge text-bg-warning" title="offline verkauft oder angenommen, noch nicht gesendet">
            {{ register.queuedCount }}
          </span>
        </button>
      </li>
      <li class="nav-item">
        <button type="button" class="nav-link" :class="{ active: view === 'setup' }" @click="view = 'setup'">Einrichtung</button>
      </li>
    </ul>
    <span class="badge fs-6" :class="status.css" :title="register.lastProblem ?? ''">{{ status.text }}</span>
  </nav>

  <main class="container-fluid py-3">
    <p v-if="!started" class="text-body-secondary">Lädt …</p>
    <template v-else>
      <!-- v-show: a running card payment, the cart and the acceptance stay when switching to another view -->
      <!-- (the div: v-show does not work on a component with several root elements) -->
      <div v-show="view === 'sale'"><SaleView :active="view === 'sale'" @setup="view = 'setup'" /></div>
      <div v-show="view === 'accept'"><AcceptView :active="view === 'accept'" @setup="view = 'setup'" /></div>
      <HistoryView v-if="view === 'history'" />
      <SetupView v-else-if="view === 'setup'" @done="view = 'sale'" />
    </template>
  </main>
</template>
