<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { HttpError } from '../api'
import CodeScanner from '../components/CodeScanner.vue'
import IconLabel from '../components/IconLabel.vue'
import { acceptStateOf, idOfCode, sellerMatches, transferResultTexts, type AcceptState } from '../cart'
import { formatPrice } from '../format'
import { register } from '../state'
import type { Item, LocalTransfer, Seller, TransferResult } from '../types'

const props = defineProps<{ active: boolean }>()
const emit = defineEmits<{ setup: [] }>()

const search = ref('')
const seller = ref<Seller | null>(null)
/** ids of the items to accept now (the open items, all selected at first) */
const selected = ref<Set<number>>(new Set())
const busy = ref(false)
const message = ref<string | null>(null)
const done = ref<LocalTransfer | null>(null)
/** the camera reads the labels: a label chooses its seller */
const scanning = ref(false)

// the view stays mounted while another page is shown: no camera there
watch(() => props.active, (active) => {
  if (!active) {
    scanning.value = false
  }
})

const sellers = computed(() =>
  [...register.sellers].filter((s) => sellerMatches(s, search.value)).sort((a, b) => a.id - b.id),
)

/** open items (not yet accepted, not sold) per seller id */
const openCounts = computed(() => {
  const counts = new Map<number, number>()
  const queued = register.queuedTransferIds
  for (const item of register.items) {
    if (acceptStateOf(item, queued) === 'open') {
      counts.set(item.seller, (counts.get(item.seller) ?? 0) + 1)
    }
  }
  return counts
})

const items = computed<{ item: Item; state: AcceptState }[]>(() => {
  if (seller.value === null) {
    return []
  }
  const queued = register.queuedTransferIds
  // open items first: they are the ones to check
  const order: Record<AcceptState, number> = { open: 0, accepted: 1, sold: 2 }
  return register.catalog.itemsOfSeller(seller.value.id)
    .map((item) => ({ item, state: acceptStateOf(item, queued) }))
    .sort((a, b) => order[a.state] - order[b.state] || a.item.id - b.item.id)
})

const openItems = computed(() => items.value.filter((entry) => entry.state === 'open'))
const chosen = computed(() => openItems.value.filter((entry) => selected.value.has(entry.item.id)))
const chosenSum = computed(() => chosen.value.reduce((sum, entry) => sum + entry.item.price, 0))

const stateTexts: Record<AcceptState, { text: string; css: string }> = {
  open: { text: '', css: '' },
  accepted: { text: 'bereits angenommen', css: 'text-bg-success' },
  sold: { text: 'verkauft', css: 'text-bg-secondary' },
}

const problems = computed(() => {
  const transfer = done.value
  if (!transfer?.results) {
    return []
  }
  return transfer.lines
    .map((line, index) => ({ line, result: transfer.results![index] as TransferResult }))
    .filter((entry) => entry.result === 'unknown' || entry.result === 'invalid')
})

function choose(chosenSeller: Seller) {
  seller.value = chosenSeller
  // all open items are accepted unless deselected
  selected.value = new Set(openItems.value.map((entry) => entry.item.id))
  message.value = null
}

/** a scanned label: opens the seller of the item */
function chooseByLabel(code: string) {
  const id = idOfCode(code)
  const item = id === null ? undefined : register.catalog.item(id)
  const found = item === undefined ? undefined : register.sellers.find((s) => s.id === item.seller)
  if (found === undefined) {
    message.value = `${code}: Artikel nicht gefunden.`
    return
  }
  scanning.value = false
  choose(found)
}

function toggle(id: number) {
  const next = new Set(selected.value)
  if (next.has(id)) {
    next.delete(id)
  } else {
    next.add(id)
  }
  selected.value = next
}

function selectAll(all: boolean) {
  selected.value = new Set(all ? openItems.value.map((entry) => entry.item.id) : [])
}

async function accept() {
  if (chosen.value.length === 0 || busy.value) {
    return
  }
  busy.value = true
  message.value = null
  try {
    done.value = await register.acceptItems(chosen.value.map((entry) => register.catalog.transferLineOf(entry.item)))
  } catch (error) {
    message.value = error instanceof HttpError ? `Die Website hat die Annahme abgelehnt (HTTP ${error.status}).` : String(error)
  } finally {
    busy.value = false
  }
}

function nextSeller() {
  done.value = null
  seller.value = null
  search.value = ''
  selected.value = new Set()
  message.value = null
}
</script>

<template>
  <div v-if="register.connection === null" class="alert alert-info">
    Die Kasse ist noch nicht eingerichtet.
    <button type="button" class="btn btn-link p-0 align-baseline" @click="emit('setup')">Zu den Einstellungen</button>
  </div>
  <div v-else-if="!register.online" class="alert alert-warning py-2">
    <b>Offline-Modus:</b> die Annahmen werden gespeichert und gesendet, sobald die Website erreichbar ist.
  </div>

  <!-- result of the acceptance -->
  <div v-if="done" class="card mx-auto" style="max-width: 40rem">
    <div class="card-body">
      <h2 class="h5">
        Annahme {{ seller?.name }}
        <span v-if="done.state === 'queued'" class="badge text-bg-warning ms-1">offline gespeichert</span>
      </h2>
      <p class="total mb-2">{{ done.lines.length - problems.length }} Spiele angenommen</p>
      <div v-if="problems.length" class="alert alert-danger">
        Nicht angenommen:
        <ul class="mb-0">
          <li v-for="(entry, index) in problems" :key="index">
            {{ entry.line.barcodeId }} {{ entry.line.name }}: {{ transferResultTexts[entry.result] }}
          </li>
        </ul>
      </div>
      <button type="button" class="btn btn-primary btn-pay w-100" @click="nextSeller">Nächster Verkäufer</button>
    </div>
  </div>

  <!-- 1. choose the seller -->
  <template v-else-if="seller === null">
    <div class="d-flex gap-2 mb-3">
      <input v-model="search" type="search" class="form-control code-input" placeholder="Verkäufer: Name oder Nummer"
             autocomplete="off" spellcheck="false" aria-label="Verkäufer suchen" :disabled="register.connection === null">
      <button type="button" class="btn px-3" :class="scanning ? 'btn-primary' : 'btn-outline-primary'"
              title="Etikett eines Spiels scannen: öffnet seinen Verkäufer"
              :disabled="register.connection === null" :aria-pressed="scanning" @click="scanning = !scanning">
        <IconLabel icon="scan" label="Scannen" />
      </button>
    </div>
    <CodeScanner v-if="scanning" @code="chooseByLabel" @close="scanning = false" />
    <div v-if="message" class="alert alert-danger py-2">{{ message }}</div>
    <p v-if="register.sellers.length === 0" class="text-body-secondary">Keine Verkäufer geladen.</p>
    <div class="list-group">
      <button v-for="s in sellers" :key="s.id" type="button"
              class="list-group-item list-group-item-action d-flex gap-3 align-items-center" @click="choose(s)">
        <span class="text-body-secondary amount" style="min-width: 3rem">Nr. {{ s.id }}</span>
        <span class="flex-grow-1">{{ s.name }}</span>
        <span v-if="openCounts.get(s.id)" class="badge text-bg-primary">{{ openCounts.get(s.id) }} offen</span>
        <span v-else class="badge text-bg-light border">nichts offen</span>
      </button>
    </div>
  </template>

  <!-- 2. the items of the seller -->
  <template v-else>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
      <h2 class="h5 mb-0 me-auto">{{ seller.name }} <span class="text-body-secondary fw-normal">(Nr. {{ seller.id }})</span></h2>
      <button type="button" class="btn btn-outline-secondary" @click="nextSeller">Anderer Verkäufer</button>
    </div>
    <div v-if="message" class="alert alert-danger py-2">{{ message }}</div>

    <p v-if="items.length === 0" class="text-body-secondary">Der Verkäufer hat keine Spiele eingetragen.</p>
    <div v-else class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th style="width: 3rem">
              <input class="form-check-input" type="checkbox" aria-label="alle offenen Spiele auswählen"
                     :checked="openItems.length > 0 && chosen.length === openItems.length"
                     :indeterminate="chosen.length > 0 && chosen.length < openItems.length"
                     :disabled="openItems.length === 0" @change="selectAll(($event.target as HTMLInputElement).checked)">
            </th>
            <th>Spiel</th>
            <th class="text-end">Preis</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="{ item, state } in items" :key="item.id" :class="{ 'text-body-secondary': state !== 'open' }"
              @click="state === 'open' && toggle(item.id)">
            <td>
              <input v-if="state === 'open'" class="form-check-input" type="checkbox" :checked="selected.has(item.id)"
                     :aria-label="`${item.name} annehmen`" @click.stop @change="toggle(item.id)">
            </td>
            <td>
              <span class="text-body-secondary me-1">{{ item.barcode_id }}</span>{{ item.name }}
              <span v-if="state !== 'open'" class="badge ms-1" :class="stateTexts[state].css">{{ stateTexts[state].text }}</span>
              <span v-else-if="!item.labeled" class="badge text-bg-warning ms-1">nicht etikettiert</span>
            </td>
            <td class="text-end amount">{{ formatPrice(item.price) }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="fw-semibold">
            <td></td>
            <td>Summe der angenommenen Spiele ({{ chosen.length }} von {{ openItems.length }})</td>
            <td class="text-end amount">{{ formatPrice(chosenSum) }}</td>
          </tr>
        </tfoot>
      </table>
    </div>

    <button type="button" class="btn btn-success btn-pay w-100" :disabled="chosen.length === 0 || busy" @click="accept">
      {{ chosen.length }} Spiele annehmen{{ register.online ? '' : ' (offline)' }}
    </button>
  </template>
</template>
