<script setup lang="ts">
import { ref } from 'vue'
import { HttpError, UnreachableError } from '../api'
import CodeScanner from '../components/CodeScanner.vue'
import IconLabel from '../components/IconLabel.vue'
import { defaultSiteUrl, formatTime } from '../format'
import { connectionOfSetupCode } from '../setupCode'
import { register, saveConnection, saveForcedOffline } from '../state'

const emit = defineEmits<{ done: [] }>()

const url = ref(register.connection?.url ?? defaultSiteUrl())
const secret = ref(register.connection?.secret ?? '')
const showSecret = ref(false)
const busy = ref(false)
const message = ref<{ text: string; css: string } | null>(null)
/** the camera reads the QR code of the cashpoint (page "Kassen" of the website) */
const scanning = ref(false)

/** a scanned QR code: fills in address and secret (also over values already entered) and connects at once */
async function onSetupCode(text: string) {
  const connection = connectionOfSetupCode(text)
  if (connection === null) {
    message.value = { text: 'Das ist kein QR-Code einer Kasse (Seite „Kassen“ der Website).', css: 'alert-danger' }
    return
  }
  url.value = connection.url
  secret.value = connection.secret
  scanning.value = false
  await connect()
}

async function connect() {
  const connection = { url: url.value.trim().replace(/\/+$/, ''), secret: secret.value.trim() }
  if (!/^https?:\/\/\S+$/.test(connection.url) || connection.secret === '') {
    message.value = { text: 'Bitte die Adresse der Website (mit http:// oder https://) und den Schlüssel eingeben.', css: 'alert-danger' }
    return
  }
  const firstSetup = register.connection === null
  busy.value = true
  message.value = null
  try {
    const info = await register.test(connection)
    await register.setConnection(connection)
    saveConnection(connection)
    message.value = {
      text: `Verbunden als Kasse „${info.cashpoint.name}“, ${register.catalog.size} Artikel geladen`
        + (info.card_payment ? ', Kartenzahlung möglich.' : ', ohne Kartenzahlung.'),
      css: 'alert-success',
    }
    if (firstSetup) {
      emit('done')
    }
  } catch (error) {
    message.value = { text: connectionError(error), css: 'alert-danger' }
  } finally {
    busy.value = false
  }
}

function connectionError(error: unknown): string {
  if (error instanceof UnreachableError) {
    return 'Die Website ist unter dieser Adresse nicht erreichbar.'
  }
  if (error instanceof HttpError) {
    return error.status === 403 ? 'Der Schlüssel ist ungültig (Seite „Kassen“ der Website).' : `Fehler der Website (HTTP ${error.status}).`
  }
  if (error instanceof Error && error.message === 'queued sales') {
    return 'Es gibt noch offline Verkäufe oder Annahmen, die nicht gesendet sind: erst senden (Verlauf), dann die Kasse wechseln bzw. die Daten löschen.'
  }
  return String(error)
}

async function reload() {
  busy.value = true
  message.value = null
  try {
    await register.tick(true)
    message.value = register.reachable
      ? { text: `${register.catalog.size} Artikel geladen.`, css: 'alert-success' }
      : { text: 'Die Website ist nicht erreichbar.', css: 'alert-danger' }
  } finally {
    busy.value = false
  }
}

async function toggleOffline(event: Event) {
  const forced = (event.target as HTMLInputElement).checked
  saveForcedOffline(forced)
  await register.setForcedOffline(forced)
}

async function clearData() {
  if (!confirm('Alle Daten dieser Kasse auf dem Gerät löschen (Artikel, Verkäufer, Verlauf der Verkäufe und Annahmen)? Die Einrichtung bleibt.')) {
    return
  }
  try {
    await register.clearData()
    message.value = { text: 'Daten gelöscht.', css: 'alert-success' }
  } catch (error) {
    message.value = { text: connectionError(error), css: 'alert-danger' }
  }
}
</script>

<template>
  <div class="mx-auto" style="max-width: 40rem">
    <h2 class="h5">Verbindung zur Website</h2>
    <p class="small text-body-secondary">
      Die Kasse wird auf der Seite „Kassen“ der Website angelegt, dort stehen ihr Schlüssel und ein QR-Code: gescannt
      trägt er Adresse und Schlüssel hier ein und verbindet die Kasse.
    </p>
    <form @submit.prevent="connect">
      <div class="mb-3">
        <label class="form-label" for="url">Adresse der Website</label>
        <input id="url" v-model="url" type="url" class="form-control" placeholder="https://example.org/flohmarkt"
               autocomplete="url" spellcheck="false">
      </div>
      <div class="mb-3">
        <label class="form-label" for="secret">Schlüssel der Kasse</label>
        <div class="input-group">
          <input id="secret" v-model="secret" :type="showSecret ? 'text' : 'password'" class="form-control"
                 autocomplete="off" spellcheck="false">
          <button type="button" class="btn btn-outline-secondary" :title="showSecret ? 'verbergen' : 'anzeigen'"
                  @click="showSecret = !showSecret">
            <IconLabel :icon="showSecret ? 'eyeOff' : 'eye'" :label="showSecret ? 'verbergen' : 'anzeigen'" />
          </button>
        </div>
      </div>
      <div class="d-flex flex-wrap gap-2">
        <button type="button" class="btn" :class="scanning ? 'btn-primary' : 'btn-outline-primary'" title="QR-Code scannen"
                :disabled="busy" :aria-pressed="scanning" @click="scanning = !scanning">
          <IconLabel icon="qr" label="QR-Code scannen" keep-text />
        </button>
        <button type="submit" class="btn btn-primary" :disabled="busy">
          <IconLabel icon="connect" label="Verbinden" keep-text />
        </button>
      </div>
    </form>
    <CodeScanner v-if="scanning" raw class="mt-3" @code="onSetupCode" @close="scanning = false" />

    <div v-if="message" class="alert mt-3" :class="message.css">{{ message.text }}</div>

    <template v-if="register.connection">
      <h2 class="h5 mt-4">Daten auf dem Gerät</h2>
      <p>
        {{ register.catalog.size }} Artikel, {{ register.sellers.length }} Verkäufer<template v-if="register.loadedAt">,
        geladen {{ formatTime(register.loadedAt) }}</template>.
        Online werden sie alle 3 Minuten neu geladen.
      </p>
      <div class="d-flex flex-wrap gap-2 mb-3">
        <button type="button" class="btn btn-outline-primary" :disabled="busy || register.forcedOffline" title="Jetzt neu laden"
                @click="reload">
          <IconLabel icon="refresh" label="Jetzt neu laden" keep-text />
        </button>
        <button type="button" class="btn btn-outline-danger" title="Daten löschen" :disabled="busy" @click="clearData">
          <IconLabel icon="trash" label="Daten löschen" keep-text />
        </button>
      </div>

      <h2 class="h5 mt-4">Offline-Modus</h2>
      <p class="small text-body-secondary">
        Ist die Website nicht erreichbar, schaltet die Kasse von selbst in den Offline-Modus und zurück. Hier lässt er
        sich auch fest einschalten, z. B. bei einer sehr langsamen Verbindung: dann wird nur bar mit den Daten auf dem
        Gerät kassiert, gesendet wird erst nach dem Ausschalten.
      </p>
      <div class="form-check form-switch">
        <input id="forcedOffline" class="form-check-input" type="checkbox" role="switch" :checked="register.forcedOffline"
               @change="toggleOffline">
        <label class="form-check-label" for="forcedOffline">Offline-Modus fest einschalten</label>
      </div>
    </template>
  </div>
</template>
