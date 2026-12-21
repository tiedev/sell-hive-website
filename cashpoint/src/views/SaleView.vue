<script setup lang="ts">
import { computed, nextTick, onMounted, ref, watch } from 'vue'
import { HttpError, UnreachableError } from '../api'
import CodeScanner from '../components/CodeScanner.vue'
import IconLabel from '../components/IconLabel.vue'
import {
  addProblemTexts, centsOf, chargedTotal, donationQuickAmounts, idOfCode, problemOfAdd, resultTexts, totalOf,
} from '../cart'
import { formatPrice } from '../format'
import { register } from '../state'
import type { LocalSale, Payment, SaleLine, SaleResult } from '../types'

const props = defineProps<{ active: boolean }>()
const emit = defineEmits<{ setup: [] }>()

/** asks the status of a running card payment this often (ms), like the website expects */
const POLL_MS = 2000

const codeInput = ref<HTMLInputElement | null>(null)
const code = ref('')
const message = ref<{ text: string; css: string } | null>(null)
const busy = ref(false)
/** the camera reads the labels */
const scanning = ref(false)

// the view stays mounted while another page is shown: no camera there
watch(() => props.active, (active) => {
  if (!active) {
    scanning.value = false
  }
})

/** cart: the items of the current customer, with the donation as typed (euro) */
const cart = ref<SaleLine[]>([])
const donationTexts = ref<string[]>([])
/** results of the check of a card payment (HTTP 409), per line */
const lineProblems = ref<(string | null)[]>([])

/** card: a card payment runs at the Solo; done: result of the sale */
const phase = ref<'cart' | 'card' | 'done'>('cart')
const payment = ref<Payment | null>(null)
const paymentNote = ref<string | null>(null)
const done = ref<{ sale: LocalSale; charged: number } | null>(null)
const given = ref('')

const donations = computed(() => donationTexts.value.map((text) => centsOf(text)))
const donationsValid = computed(() => donations.value.every((cents) => cents !== null))
const lines = computed<SaleLine[]>(() =>
  cart.value.map((line, index) => ({ ...line, donation: donations.value[index] ?? 0 })),
)
const total = computed(() => totalOf(lines.value))
const canPay = computed(() => cart.value.length > 0 && donationsValid.value && !busy.value)

const change = computed(() => {
  const cents = centsOf(given.value)
  return done.value === null || cents === null || cents === 0 ? null : cents - done.value.charged
})

const problems = computed(() => {
  const sale = done.value?.sale
  if (!sale?.results) {
    return []
  }
  return sale.lines
    .map((line, index) => ({ line, result: sale.results![index] as SaleResult }))
    .filter((entry) => entry.result !== 'sold')
})

onMounted(focusCode)

function focusCode() {
  nextTick(() => codeInput.value?.focus())
}

function show(text: string, css = 'alert-danger') {
  message.value = { text, css }
}

async function addItem() {
  const typed = code.value.trim()
  if (typed === '') {
    return
  }
  code.value = ''
  focusCode()
  await addCode(typed)
}

/** puts the item with this code (typed or scanned) into the cart */
async function addCode(typed: string) {
  const id = idOfCode(typed)
  if (id === null) {
    show(`${typed}: ${addProblemTexts.invalid_code}`)
    return
  }
  let item = register.catalog.item(id)
  if (item === undefined && register.online) {
    // registered after the last download?
    await register.refresh().catch(() => undefined)
    item = register.catalog.item(id)
  }
  const problem = problemOfAdd(item, cart.value, register.queuedIds)
  if (problem !== null || item === undefined) {
    show(`${typed}: ${addProblemTexts[problem ?? 'unknown']}`)
    return
  }
  cart.value.push(register.catalog.lineOf(item))
  donationTexts.value.push('')
  lineProblems.value = []
  message.value = null
}

function removeLine(index: number) {
  cart.value.splice(index, 1)
  donationTexts.value.splice(index, 1)
  lineProblems.value = []
  focusCode()
}

function acceptsDonation(line: SaleLine): boolean {
  return register.catalog.item(line.id)?.donation === true
}

/** quick button: sets the donation of the line to whole euros, a second tap on the chosen amount removes it */
function chooseDonation(index: number, euros: number) {
  donationTexts.value[index] = donations.value[index] === euros * 100 ? '' : String(euros)
  focusCode()
}

async function payCash() {
  if (!canPay.value) {
    return
  }
  busy.value = true
  message.value = null
  try {
    const sale = await register.sellCash(lines.value)
    finish(sale)
  } catch (error) {
    show(error instanceof HttpError ? `Die Website hat den Verkauf abgelehnt (HTTP ${error.status}).` : String(error))
  } finally {
    busy.value = false
  }
}

async function payCard() {
  if (!canPay.value) {
    return
  }
  busy.value = true
  message.value = null
  lineProblems.value = []
  try {
    payment.value = await register.startPayment(lines.value)
    phase.value = 'card'
    paymentNote.value = null
    pollPayment(payment.value.id)
  } catch (error) {
    cardError(error)
  } finally {
    busy.value = false
  }
}

function cardError(error: unknown) {
  if (error instanceof UnreachableError) {
    show('Die Website ist nicht erreichbar: keine Kartenzahlung möglich, bitte bar kassieren.')
    return
  }
  if (!(error instanceof HttpError)) {
    show(String(error))
    return
  }
  const body = (error.body ?? {}) as { items?: { id: number; result: SaleResult }[]; sumup?: string; detail?: string }
  if (error.status === 409 && Array.isArray(body.items)) {
    lineProblems.value = cart.value.map((_, index) => {
      const result = body.items![index]?.result
      return result && result !== 'sold' ? resultTexts[result] : null
    })
    show('Nicht alle Artikel können verkauft werden, bitte die markierten entfernen.')
  } else if (body.sumup) {
    show(`Kartenzahlung nicht möglich: ${sumUpText(body.sumup)}${body.detail ? ` (${body.detail})` : ''}`)
  } else {
    show(`Kartenzahlung nicht möglich (HTTP ${error.status}).`)
  }
}

function sumUpText(code: string): string {
  const texts: Record<string, string> = {
    not_configured: 'SumUp ist auf der Website nicht eingerichtet',
    no_reader: 'der Kasse ist kein Terminal zugeordnet',
    reader_offline: 'das Terminal ist offline',
    reader_busy: 'das Terminal ist beschäftigt (Zahlung in der letzten Minute gestartet)',
    unreachable: 'SumUp ist nicht erreichbar',
  }
  return texts[code] ?? code
}

async function pollPayment(id: number) {
  while (phase.value === 'card' && payment.value?.id === id) {
    await new Promise((resolve) => setTimeout(resolve, POLL_MS))
    try {
      const current = await register.paymentStatus(id)
      payment.value = current
      paymentNote.value = null
      if (current.status === 'successful') {
        finish(await register.recordCardSale(current, lines.value))
        return
      }
      if (current.status !== 'pending') {
        phase.value = 'cart'
        show(`Kartenzahlung nicht erfolgreich${current.failure_reason ? `: ${current.failure_reason}` : ''}.`)
        return
      }
    } catch (error) {
      // keep asking: the result of the payment must not get lost
      paymentNote.value = error instanceof UnreachableError
        ? 'Verbindung zur Website unterbrochen, der Status wird weiter abgefragt …'
        : `Status nicht abrufbar (${String(error)}), wird weiter abgefragt …`
    }
  }
}

async function cancelCard() {
  if (payment.value === null) {
    return
  }
  try {
    await register.cancelPayment(payment.value.id)
    paymentNote.value = 'Abbruch an das Terminal gesendet …'
  } catch (error) {
    paymentNote.value = `Abbruch nicht möglich: ${error instanceof HttpError ? `HTTP ${error.status}` : String(error)}`
  }
}

function finish(sale: LocalSale) {
  done.value = { sale, charged: chargedTotal(sale.lines, sale.results) }
  phase.value = 'done'
  given.value = ''
}

function nextCustomer() {
  cart.value = []
  donationTexts.value = []
  lineProblems.value = []
  done.value = null
  payment.value = null
  phase.value = 'cart'
  message.value = null
  focusCode()
}
</script>

<template>
  <div v-if="register.connection === null" class="alert alert-info">
    Die Kasse ist noch nicht eingerichtet.
    <button type="button" class="btn btn-link p-0 align-baseline" @click="emit('setup')">Zu den Einstellungen</button>
  </div>
  <div v-else-if="register.invalidSecret" class="alert alert-danger">
    Die Website kennt den Schlüssel dieser Kasse nicht (mehr).
    <button type="button" class="btn btn-link p-0 align-baseline" @click="emit('setup')">Zu den Einstellungen</button>
  </div>
  <div v-else-if="!register.online" class="alert alert-warning py-2">
    <b>Offline-Modus:</b> nur Barzahlung, die Verkäufe werden gespeichert und gesendet, sobald die Website erreichbar
    ist. Daten vom {{ register.loadedAt ? new Date(register.loadedAt * 1000).toLocaleString('de-DE') : '–' }}.
  </div>

  <!-- result of the sale -->
  <div v-if="phase === 'done' && done" class="card mx-auto" style="max-width: 40rem">
    <div class="card-body">
      <h2 class="h5">
        {{ done.sale.payment === 'card' ? 'Mit Karte bezahlt' : 'Bar kassieren' }}
        <span v-if="done.sale.state === 'queued'" class="badge text-bg-warning ms-1">offline gespeichert</span>
      </h2>
      <p class="total mb-2">{{ formatPrice(done.charged) }}</p>
      <div v-if="problems.length" class="alert alert-danger">
        Nicht verkauft (nicht berechnen):
        <ul class="mb-0">
          <li v-for="(entry, index) in problems" :key="index">
            {{ entry.line.barcodeId }} {{ entry.line.name }}: {{ resultTexts[entry.result] }}
          </li>
        </ul>
      </div>
      <div v-if="done.sale.payment === 'cash'" class="row g-2 align-items-center mb-3">
        <label class="col-auto col-form-label" for="given">Gegeben</label>
        <div class="col-5 col-sm-4">
          <input id="given" v-model="given" type="text" inputmode="decimal" class="form-control form-control-lg"
                 placeholder="z. B. 20" autocomplete="off">
        </div>
        <div v-if="change !== null" class="col-auto fs-5">
          Rückgeld: <b class="amount" :class="{ 'text-danger': change < 0 }">{{ formatPrice(change) }}</b>
        </div>
      </div>
      <p v-if="done.sale.transactionCode" class="text-body-secondary small">SumUp: {{ done.sale.transactionCode }}</p>
      <p v-if="done.sale.error" class="text-danger small">{{ done.sale.error }}</p>
      <button type="button" class="btn btn-primary btn-pay w-100" @click="nextCustomer">Nächster Kunde</button>
    </div>
  </div>

  <!-- card payment running -->
  <div v-else-if="phase === 'card' && payment" class="card mx-auto text-center" style="max-width: 40rem">
    <div class="card-body">
      <div class="spinner-border text-primary mb-3" role="status" aria-hidden="true"></div>
      <h2 class="h5">Bitte am Terminal bezahlen</h2>
      <p class="total">{{ formatPrice(payment.amount) }}</p>
      <p v-if="paymentNote" class="text-warning-emphasis">{{ paymentNote }}</p>
      <button type="button" class="btn btn-outline-danger" @click="cancelCard">Zahlung abbrechen</button>
    </div>
  </div>

  <!-- cart -->
  <template v-else>
    <form class="d-flex gap-2 mb-2" @submit.prevent="addItem">
      <input ref="codeInput" v-model="code" type="text" class="form-control code-input" placeholder="Artikel-Code, z. B. I211"
             autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="enter"
             :disabled="register.connection === null">
      <button type="submit" class="btn btn-outline-primary px-3" title="In den Warenkorb"
              :disabled="register.connection === null">
        <IconLabel icon="cartAdd" label="Hinzufügen" />
      </button>
      <button type="button" class="btn px-3" :class="scanning ? 'btn-primary' : 'btn-outline-primary'" title="Etikett scannen"
              :disabled="register.connection === null" :aria-pressed="scanning" @click="scanning = !scanning">
        <IconLabel icon="scan" label="Scannen" />
      </button>
    </form>
    <CodeScanner v-if="scanning" @code="addCode" @close="scanning = false" />
    <div v-if="message" class="alert py-2" :class="message.css">{{ message.text }}</div>

    <div class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th>Artikel</th>
            <th class="text-end">Preis</th>
            <th class="text-end">Spende</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="cart.length === 0">
            <td colspan="4" class="text-body-secondary">Artikel scannen oder Code eingeben.</td>
          </tr>
          <template v-for="(line, index) in cart" :key="index">
            <tr :class="{ 'table-danger': lineProblems[index], 'donation-line': acceptsDonation(line) }">
              <td>
                <div><span class="text-body-secondary me-1">{{ line.barcodeId }}</span>{{ line.name }}</div>
                <div class="small text-body-secondary">{{ line.sellerName }}</div>
                <div v-if="lineProblems[index]" class="small text-danger">{{ lineProblems[index] }}</div>
              </td>
              <td class="text-end amount">{{ formatPrice(line.price) }}</td>
              <td class="text-end" style="width: 7rem">
                <input v-if="acceptsDonation(line)" v-model="donationTexts[index]" type="text" inputmode="decimal"
                       class="form-control form-control-sm text-end" placeholder="0,00" aria-label="Spende in Euro"
                       :class="{ 'is-invalid': donations[index] === null }">
              </td>
              <td class="text-end">
                <button type="button" class="btn btn-sm btn-outline-secondary" title="entfernen" aria-label="entfernen"
                        @click="removeLine(index)">✕</button>
              </td>
            </tr>
            <tr v-if="acceptsDonation(line)" :class="{ 'table-danger': lineProblems[index] }">
              <td colspan="4" class="pt-0">
                <div class="d-flex flex-wrap gap-1" role="group" :aria-label="`Spende für ${line.barcodeId}`">
                  <button v-for="euros in donationQuickAmounts" :key="euros" type="button"
                          class="btn btn-sm donation-quick"
                          :class="donations[index] === euros * 100 ? 'btn-info' : 'btn-outline-info'"
                          :aria-pressed="donations[index] === euros * 100" :title="`${euros} € Spende`"
                          @click="chooseDonation(index, euros)">
                    {{ euros }} €
                  </button>
                </div>
              </td>
            </tr>
          </template>
        </tbody>
      </table>
    </div>

    <div class="d-flex justify-content-between align-items-baseline mb-3">
      <span class="text-body-secondary">{{ cart.length }} Artikel</span>
      <span class="total">{{ formatPrice(total) }}</span>
    </div>
    <div class="row g-2">
      <div class="col">
        <button type="button" class="btn btn-success btn-pay w-100" :disabled="!canPay" @click="payCash">
          <IconLabel icon="cash" :label="register.online ? 'Manuel' : 'Manuel (offline)'" :size="26" keep-text />
        </button>
      </div>
      <div v-if="register.cardPayment" class="col">
        <button type="button" class="btn btn-primary btn-pay w-100" :disabled="!canPay" @click="payCard">
          <IconLabel icon="card" label="SumUp" :size="26" keep-text />
        </button>
      </div>
    </div>
  </template>
</template>
