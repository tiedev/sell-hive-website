<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import BaseModal from '../components/BaseModal.vue'
import { setupCodeSvg } from '../cashpointSetupCode'
import { api, ApiError, backendUrl } from '../api'
import { confirmDialog, errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import type { Cashpoint, Payment, PaymentStatus, SumUpError, SumUpReader } from '../types'

// cashpoints with their own secret, the SumUp Solo terminals (pairing, assignment), the last card payments
const loaded = ref(false)
const sumUpConfigured = ref(false)
const cashpoints = ref<Cashpoint[]>([])
const readers = ref<SumUpReader[]>([])
const readersLoading = ref(false)
const readersError = ref('')
const payments = ref<Payment[]>([])

/** secrets shown in plain text, by cashpoint id */
const visible = reactive<Record<number, boolean>>({})
const copied = ref<number | null>(null)
/** QR code for the setup of the cashpoint app (popup) */
const setupCode = ref<{ name: string; svg: string } | null>(null)

const newName = ref('')
const newNameInvalid = ref(false)
const editing = ref<number | null>(null)
const editName = ref('')
const editNameInvalid = ref(false)
const assignError = reactive<Record<number, string>>({})

const pairing = reactive({ code: '', name: '', codeInvalid: false, nameInvalid: false, error: '', busy: false })

const dateTime = new Intl.DateTimeFormat('de-DE', { dateStyle: 'short', timeStyle: 'medium' })

const statusTexts: Record<PaymentStatus, { text: string; badge: string }> = {
  pending: { text: 'läuft', badge: 'text-bg-info' },
  successful: { text: 'bezahlt', badge: 'text-bg-success' },
  failed: { text: 'fehlgeschlagen', badge: 'text-bg-warning' },
  error: { text: 'nicht gestartet', badge: 'text-bg-danger' },
}

const MASK = '••••••••••••••••'

/** paired terminals, for the selection at the cashpoints */
const pairedReaders = computed(() => readers.value.filter((reader) => reader.status === 'paired'))

onMounted(async () => {
  try {
    await Promise.all([loadCashpoints(), loadPayments()])
    loaded.value = true
  } catch {
    errorDialog()
    return
  }
  if (sumUpConfigured.value) {
    await loadReaders()
  }
})

async function loadCashpoints(): Promise<void> {
  const list = await api.cashpoints()
  sumUpConfigured.value = list.sumup_configured
  cashpoints.value = list.cashpoints
}

async function loadPayments(): Promise<void> {
  payments.value = await api.cardPayments()
}

/** text of a SumUp error answer for the admin */
function sumUpErrorText(error: unknown): string {
  const body = error instanceof ApiError ? error.body as SumUpError | undefined : undefined
  if (!body?.sumup) {
    return 'SumUp ist nicht erreichbar oder hat einen Fehler gemeldet.'
  }
  switch (body.sumup) {
    case 'not_configured':
      return 'SumUp ist nicht eingerichtet (Seite „Einstellungen“).'
    case 'unauthorized':
      return 'SumUp lehnt den API-Key ab: bitte API-Key und Merchant-Code in den Einstellungen prüfen.'
    case 'unreachable':
      return 'SumUp ist nicht erreichbar.'
    default:
      return `SumUp meldet: ${body.detail ?? body.sumup}`
  }
}

async function loadReaders(): Promise<void> {
  readersLoading.value = true
  readersError.value = ''
  try {
    readers.value = await api.sumUpReaders()
  } catch (error) {
    readersError.value = sumUpErrorText(error)
  } finally {
    readersLoading.value = false
  }
}

async function refresh(): Promise<void> {
  try {
    await Promise.all([loadCashpoints(), loadPayments()])
  } catch {
    errorDialog()
  }
  if (sumUpConfigured.value) {
    await loadReaders()
  }
}

// --- cashpoints --------------------------------------------------------------------------

async function create(): Promise<void> {
  try {
    const result = await api.createCashpoint(newName.value.trim())
    newNameInvalid.value = !result.valid
    if (result.valid) {
      newName.value = ''
      await loadCashpoints()
    }
  } catch {
    errorDialog()
  }
}

function startEdit(cashpoint: Cashpoint): void {
  editing.value = cashpoint.id
  editName.value = cashpoint.name
  editNameInvalid.value = false
}

async function saveName(cashpoint: Cashpoint): Promise<void> {
  try {
    const result = await api.editCashpoint(cashpoint.id, { name: editName.value.trim() })
    editNameInvalid.value = !result.valid
    if (result.valid) {
      editing.value = null
      await loadCashpoints()
    }
  } catch {
    errorDialog()
  }
}

async function assign(cashpoint: Cashpoint, readerId: string): Promise<void> {
  delete assignError[cashpoint.id]
  try {
    const result = await api.editCashpoint(cashpoint.id, { sumup_reader_id: readerId || null })
    if (!result.valid) {
      assignError[cashpoint.id] = result.sumup_reader_id === 'in_use'
        ? 'Dieses Terminal gehört schon zu einer anderen Kasse.' : 'Ungültiges Terminal.'
    }
    await loadCashpoints()
  } catch {
    errorDialog()
  }
}

async function newSecret(cashpoint: Cashpoint): Promise<void> {
  const yes = await confirmDialog(`Soll <b>${escapeHtml(cashpoint.name)}</b> einen neuen Schlüssel bekommen?<br>`
    + 'Der bisherige Schlüssel gilt sofort nicht mehr, er muss in der Kasse ersetzt werden.')
  if (!yes) {
    return
  }
  try {
    await api.editCashpoint(cashpoint.id, { new_secret: true })
    visible[cashpoint.id] = true
    await loadCashpoints()
  } catch {
    errorDialog()
  }
}

async function copySecret(cashpoint: Cashpoint): Promise<void> {
  try {
    await navigator.clipboard.writeText(cashpoint.secret)
    copied.value = cashpoint.id
    setTimeout(() => (copied.value = null), 2000)
  } catch {
    // no clipboard access (e.g. no HTTPS): show it and copy it by hand
    visible[cashpoint.id] = true
  }
}

/** popup with the QR code of the cashpoint: the app reads address and secret from it (page "Einstellungen") */
async function showSetupCode(cashpoint: Cashpoint): Promise<void> {
  try {
    setupCode.value = { name: cashpoint.name, svg: await setupCodeSvg(backendAddress, cashpoint.secret) }
  } catch {
    errorDialog()
  }
}

async function remove(cashpoint: Cashpoint): Promise<void> {
  const yes = await confirmDialog(`Soll die Kasse <b>${escapeHtml(cashpoint.name)}</b> gelöscht werden?<br>`
    + 'Ihr Schlüssel gilt sofort nicht mehr. Verkaufslog und Kartenzahlungen behalten ihre Einträge (ohne Kasse).')
  if (!yes) {
    return
  }
  try {
    await api.deleteCashpoint(cashpoint.id)
    await loadCashpoints()
  } catch {
    errorDialog()
  }
}

/**
 * address of the backend as the cashpoint app needs it (it calls backend/cashpoint/... below): the directory of the
 * REST API, in production the same as the website; the dev server proxies the API, so compose.yaml tells it the
 * address of the 'app' container (VITE_BACKEND_PUBLIC_URL)
 */
const backendAddress = (import.meta.env.VITE_BACKEND_PUBLIC_URL
  || new URL(backendUrl('.'), window.location.href).href).replace(/\/+$/, '')

// --- SumUp terminals ------------------------------------------------------------------------

async function pair(): Promise<void> {
  if (pairing.busy) {
    return
  }
  pairing.busy = true
  pairing.error = ''
  try {
    const result = await api.pairReader(pairing.code.trim(), pairing.name.trim())
    pairing.codeInvalid = !!result.pairing_code
    pairing.nameInvalid = !!result.name
    if (result.valid) {
      pairing.code = ''
      pairing.name = ''
      await loadReaders()
    }
  } catch (error) {
    pairing.error = sumUpErrorText(error)
  } finally {
    pairing.busy = false
  }
}

async function unpair(reader: SumUpReader): Promise<void> {
  const yes = await confirmDialog(`Soll das Terminal <b>${escapeHtml(reader.name)}</b> entkoppelt werden?<br>`
    + 'Es wird auch von seiner Kasse entfernt. Am Solo danach: Verbindungen › API › Trennen.')
  if (!yes) {
    return
  }
  try {
    await api.unpairReader(reader.id)
  } catch (error) {
    readersError.value = sumUpErrorText(error)
  }
  await Promise.all([loadReaders(), loadCashpoints().catch(() => errorDialog())])
}

function cashpointOf(reader: SumUpReader): Cashpoint | undefined {
  return cashpoints.value.find((cashpoint) => cashpoint.sumup_reader_id === reader.id)
}

function readerName(readerId: string | null): string {
  if (readerId === null) {
    return ''
  }
  return readers.value.find((reader) => reader.id === readerId)?.name ?? readerId
}

function escapeHtml(text: string): string {
  return text.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`)
}
</script>

<template>
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="mb-0">Kassen</h1>
    <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 text-nowrap" :disabled="readersLoading"
            @click="refresh">
      <AppIcon name="refresh" :size="18" />
      aktualisieren
    </button>
  </div>

  <p class="text-body-secondary">
    Jede Kasse meldet sich mit ihrem eigenen Schlüssel an (HTTP-Header <code>X-Cashpoint-Secret</code>). So ist bei jedem Verkauf
    bekannt, von welcher Kasse er kommt, und eine Kasse mit SumUp-Terminal kann Kartenzahlungen starten. Wer einen
    Schlüssel kennt, kann die Schnittstelle der Kasse nutzen: nach einem neuen Schlüssel muss er in der Kasse ersetzt
    werden. In der Kassen-App werden die Adresse, <code class="text-break">{{ backendAddress }}</code>, und
    der Schlüssel eingetragen.
  </p>

  <template v-if="loaded">
    <h2 class="h4 mt-4">Kassen</h2>
    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>Name</th>
            <th style="min-width: 22rem">Schlüssel</th>
            <th style="min-width: 14rem">SumUp-Terminal</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="cashpoint in cashpoints" :key="cashpoint.id">
            <td>
              <form v-if="editing === cashpoint.id" class="d-flex gap-2" novalidate @submit.prevent="saveName(cashpoint)">
                <input v-model="editName" type="text" class="form-control form-control-sm" maxlength="64"
                       :class="{ 'is-invalid': editNameInvalid }" aria-label="Name der Kasse">
                <button type="submit" class="btn btn-sm btn-primary">speichern</button>
                <button type="button" class="btn btn-sm btn-outline-secondary" @click="editing = null">abbrechen</button>
              </form>
              <template v-else>{{ cashpoint.name }}</template>
            </td>
            <td>
              <div class="input-group input-group-sm">
                <input :value="visible[cashpoint.id] ? cashpoint.secret : MASK" type="text" readonly
                       class="form-control font-monospace" :aria-label="`Schlüssel von ${cashpoint.name}`">
                <button type="button" class="btn btn-outline-secondary"
                        :title="visible[cashpoint.id] ? 'verbergen' : 'anzeigen'"
                        :aria-label="visible[cashpoint.id] ? 'verbergen' : 'anzeigen'"
                        @click="visible[cashpoint.id] = !visible[cashpoint.id]">
                  <AppIcon :name="visible[cashpoint.id] ? 'eyeOff' : 'eye'" :size="16" />
                </button>
                <button type="button" class="btn btn-outline-secondary" title="kopieren" aria-label="kopieren"
                        @click="copySecret(cashpoint)">
                  <AppIcon name="copy" :size="16" />
                </button>
                <button type="button" class="btn btn-outline-secondary" title="neuen Schlüssel erzeugen"
                        aria-label="neuen Schlüssel erzeugen" @click="newSecret(cashpoint)">
                  <AppIcon name="refresh" :size="16" />
                </button>
                <button type="button" class="btn btn-outline-secondary" title="QR-Code zum Einrichten der Kassen-App"
                        aria-label="QR-Code zum Einrichten der Kassen-App" @click="showSetupCode(cashpoint)">
                  <AppIcon name="qr" :size="16" />
                </button>
              </div>
              <div v-if="copied === cashpoint.id" class="form-text text-success">Kopiert.</div>
            </td>
            <td>
              <select class="form-select form-select-sm" :value="cashpoint.sumup_reader_id ?? ''"
                      :disabled="!sumUpConfigured" :aria-label="`SumUp-Terminal von ${cashpoint.name}`"
                      @change="assign(cashpoint, ($event.target as HTMLSelectElement).value)">
                <option value="">– keins (nur bar) –</option>
                <option v-for="reader in pairedReaders" :key="reader.id" :value="reader.id">{{ reader.name }}</option>
                <!-- assigned, but not (or no longer) in the list of SumUp -->
                <option v-if="cashpoint.sumup_reader_id && !pairedReaders.some((r) => r.id === cashpoint.sumup_reader_id)"
                        :value="cashpoint.sumup_reader_id">{{ readerName(cashpoint.sumup_reader_id) }} (nicht gekoppelt)</option>
              </select>
              <div v-if="assignError[cashpoint.id]" class="small text-danger">{{ assignError[cashpoint.id] }}</div>
            </td>
            <td class="text-end text-nowrap">
              <button type="button" class="btn btn-sm btn-outline-secondary me-2" :disabled="editing !== null"
                      @click="startEdit(cashpoint)">umbenennen</button>
              <button type="button" class="btn btn-sm btn-outline-danger" @click="remove(cashpoint)">löschen</button>
            </td>
          </tr>
          <tr v-if="cashpoints.length === 0">
            <td colspan="4" class="text-body-secondary">Noch keine Kasse angelegt.</td>
          </tr>
        </tbody>
      </table>
    </div>

    <form class="row g-2 align-items-start mb-5" style="max-width: 32rem" novalidate @submit.prevent="create">
      <div class="col">
        <input v-model="newName" type="text" class="form-control" placeholder="Name, z. B. Kasse 1" maxlength="64"
               :class="{ 'is-invalid': newNameInvalid }" aria-label="Name der neuen Kasse">
        <div class="invalid-feedback">1 bis 64 Zeichen.</div>
      </div>
      <div class="col-auto">
        <button type="submit" class="btn btn-primary">Kasse anlegen</button>
      </div>
    </form>

    <h2 class="h4">SumUp-Terminals</h2>
    <div v-if="!sumUpConfigured" class="alert alert-secondary">
      Kartenzahlungen mit SumUp sind optional. Dafür in den
      <RouterLink to="/settings">Einstellungen</RouterLink> API-Key, Merchant-Code, App-ID und Affiliate-Key des
      SumUp-Kontos eintragen. Unterstützt wird das Terminal SumUp Solo.
    </div>
    <template v-else>
      <p class="text-body-secondary">
        SumUp Solo des SumUp-Kontos. Ein Terminal gehört zu höchstens einer Kasse: die Kasse schickt die Spiele an das
        Backend, der Betrag erscheint auf ihrem Terminal, nach der erfolgreichen Zahlung werden die Spiele verkauft.
      </p>
      <div v-if="readersError" class="alert alert-danger">{{ readersError }}</div>
      <div class="table-responsive">
        <table class="table align-middle">
          <thead>
            <tr>
              <th>Name</th>
              <th>Gerät</th>
              <th>Zustand</th>
              <th>Kasse</th>
              <th></th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="reader in readers" :key="reader.id">
              <td>{{ reader.name }}<div class="small text-body-secondary font-monospace">{{ reader.id }}</div></td>
              <td>{{ reader.model ?? '–' }}<template v-if="reader.identifier"> · {{ reader.identifier }}</template></td>
              <td>
                <span v-if="reader.status !== 'paired'" class="badge text-bg-warning">
                  {{ reader.status === 'processing' ? 'Kopplung am Solo bestätigen' : reader.status === 'expired' ? 'Kopplung abgelaufen' : reader.status }}
                </span>
                <template v-else>
                  <span v-if="reader.online === true" class="badge text-bg-success">online</span>
                  <span v-else-if="reader.online === false" class="badge text-bg-secondary">offline</span>
                  <span v-else class="badge text-bg-light">unbekannt</span>
                  <span v-if="reader.state" class="small text-body-secondary ms-2">{{ reader.state }}</span>
                  <span v-if="reader.battery_level !== null" class="small text-body-secondary ms-2">
                    Akku {{ Math.round(reader.battery_level) }} %
                  </span>
                </template>
              </td>
              <td>{{ cashpointOf(reader)?.name ?? '–' }}</td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-danger" @click="unpair(reader)">entkoppeln</button>
              </td>
            </tr>
            <tr v-if="readers.length === 0 && !readersLoading && !readersError">
              <td colspan="5" class="text-body-secondary">Noch kein Terminal gekoppelt.</td>
            </tr>
            <tr v-if="readersLoading">
              <td colspan="5" class="text-body-secondary">
                <span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Terminals werden geladen …
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <h3 class="h6 mt-3">Terminal koppeln</h3>
      <p class="small text-body-secondary mb-2">
        Am abgemeldeten Solo: Verbindungen › API › Verbinden. Der angezeigte Code gilt 5 Minuten. Danach die Kopplung am
        Solo bestätigen und hier aktualisieren.
      </p>
      <form class="row g-2 align-items-start mb-5" style="max-width: 40rem" novalidate @submit.prevent="pair">
        <div class="col-sm-4">
          <input v-model="pairing.code" type="text" class="form-control font-monospace text-uppercase"
                 placeholder="Code" maxlength="9" autocomplete="off" spellcheck="false"
                 :class="{ 'is-invalid': pairing.codeInvalid }" aria-label="Kopplungscode">
          <div class="invalid-feedback">8 oder 9 Buchstaben und Ziffern.</div>
        </div>
        <div class="col-sm">
          <input v-model="pairing.name" type="text" class="form-control" placeholder="Name, z. B. Solo Kasse 1"
                 maxlength="64" :class="{ 'is-invalid': pairing.nameInvalid }" aria-label="Name des Terminals">
          <div class="invalid-feedback">1 bis 64 Zeichen.</div>
        </div>
        <div class="col-auto">
          <button type="submit" class="btn btn-primary" :disabled="pairing.busy">koppeln</button>
        </div>
        <div v-if="pairing.error" class="col-12 text-danger small">{{ pairing.error }}</div>
      </form>
    </template>

    <h2 class="h4">Letzte Kartenzahlungen</h2>
    <p v-if="payments.length === 0" class="text-body-secondary">Noch keine Kartenzahlungen.</p>
    <div v-else class="table-responsive">
      <table class="table table-sm align-middle">
        <thead>
          <tr>
            <th>Zeit</th>
            <th>Kasse</th>
            <th class="text-end">Spiele</th>
            <th class="text-end">Betrag</th>
            <th>Status</th>
            <th>SumUp</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="payment in payments" :key="payment.id">
            <td>{{ dateTime.format(new Date(payment.created_at)) }}</td>
            <td>{{ payment.cashpoint_name ?? '–' }}</td>
            <td class="text-end">{{ payment.items.length }}</td>
            <td class="text-end">
              {{ formatPrice(payment.amount) }}
              <div v-if="payment.donation > 0" class="small text-body-secondary">inkl. {{ formatPrice(payment.donation) }} Spende</div>
            </td>
            <td><span class="badge" :class="statusTexts[payment.status].badge">{{ statusTexts[payment.status].text }}</span></td>
            <td class="small">{{ payment.transaction_code ?? payment.failure_reason ?? '–' }}</td>
          </tr>
        </tbody>
      </table>
    </div>
  </template>

  <BaseModal v-if="setupCode" :title="`QR-Code der Kasse „${setupCode.name}“`" @close="setupCode = null"
             @enter="setupCode = null">
    <!-- SVG generated by the qrcode library (only rectangles, no text of the input) -->
    <div class="setup-code mx-auto mb-3" v-html="setupCode.svg"></div>
    <p class="mb-2">
      In der Kassen-App auf der Seite „Einstellungen“ <b>QR-Code scannen</b> antippen und diesen Code vor die Kamera
      halten: Adresse und Schlüssel werden eingetragen, dann <b>Verbinden</b>.
    </p>
    <p class="small text-body-secondary mb-0">
      Adresse: {{ backendAddress }}
    </p>
  </BaseModal>
</template>

<style scoped>
.setup-code {
  max-width: 18rem;
}

.setup-code :deep(svg) {
  display: block;
  width: 100%;
  height: auto;
}
</style>
