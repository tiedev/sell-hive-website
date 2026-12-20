<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue'
import { HttpError } from '../api'
import { acceptProblemTexts, idOfCode, isAcceptedHere, problemOfAccept, transferResultTexts } from '../cart'
import { register } from '../state'
import type { LocalTransfer, TransferLine, TransferResult } from '../types'

const emit = defineEmits<{ setup: [] }>()

const codeInput = ref<HTMLInputElement | null>(null)
const code = ref('')
const message = ref<{ text: string; css: string } | null>(null)
const busy = ref(false)

/** the items of the current acceptance */
const list = ref<TransferLine[]>([])
/** the seller of the last scanned item: their items are shown with their state */
const sellerId = ref<number | null>(null)
const done = ref<LocalTransfer | null>(null)

type ItemState = 'accepted' | 'now' | 'missing' | 'sold'

const sellerItems = computed(() => {
  if (sellerId.value === null) {
    return []
  }
  const inList = new Set(list.value.map((line) => line.id))
  const queued = register.queuedTransferIds
  return register.catalog.itemsOfSeller(sellerId.value).map((item) => {
    let state: ItemState = 'missing'
    if (inList.has(item.id)) {
      state = 'now'
    } else if (isAcceptedHere(item, queued)) {
      state = 'accepted'
    } else if (item.sold) {
      state = 'sold'
    }
    return { item, state }
  })
})

const sellerName = computed(() => {
  const first = sellerId.value === null ? undefined : register.catalog.itemsOfSeller(sellerId.value)[0]
  return first ? register.catalog.sellerName(first) : ''
})

const missing = computed(() => sellerItems.value.filter((entry) => entry.state === 'missing').length)

const stateTexts: Record<ItemState, { text: string; css: string }> = {
  accepted: { text: 'angenommen', css: 'text-bg-success' },
  now: { text: 'in dieser Annahme', css: 'text-bg-primary' },
  missing: { text: 'fehlt', css: 'text-bg-light border' },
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

const acceptedCount = computed(() => {
  const transfer = done.value
  if (transfer === null) {
    return 0
  }
  return transfer.results === undefined
    ? transfer.lines.length
    : transfer.results.filter((result) => result === 'transfered' || result === 'already_transfered').length
})

onMounted(focusCode)

function focusCode() {
  nextTick(() => codeInput.value?.focus())
}

async function addItem() {
  const typed = code.value.trim()
  if (typed === '') {
    return
  }
  code.value = ''
  focusCode()
  const id = idOfCode(typed)
  if (id === null) {
    message.value = { text: `${typed}: ${acceptProblemTexts.invalid_code}`, css: 'alert-danger' }
    return
  }
  let item = register.catalog.item(id)
  if (item === undefined && register.online) {
    // registered after the last download?
    await register.refresh().catch(() => undefined)
    item = register.catalog.item(id)
  }
  if (item !== undefined) {
    sellerId.value = item.seller
  }
  const problem = problemOfAccept(item, list.value, register.queuedTransferIds)
  if (problem !== null || item === undefined) {
    message.value = { text: `${typed}: ${acceptProblemTexts[problem ?? 'unknown']}`, css: 'alert-danger' }
    return
  }
  list.value.push(register.catalog.transferLineOf(item))
  message.value = item.labeled
    ? null
    : { text: `${typed}: Der Artikel ist laut Website nicht etikettiert, bitte das Etikett prüfen.`, css: 'alert-warning' }
}

function removeLine(index: number) {
  list.value.splice(index, 1)
  focusCode()
}

async function accept() {
  if (list.value.length === 0 || busy.value) {
    return
  }
  busy.value = true
  message.value = null
  try {
    done.value = await register.acceptItems(list.value)
  } catch (error) {
    message.value = {
      text: error instanceof HttpError ? `Die Website hat die Annahme abgelehnt (HTTP ${error.status}).` : String(error),
      css: 'alert-danger',
    }
  } finally {
    busy.value = false
  }
}

function next() {
  list.value = []
  sellerId.value = null
  done.value = null
  message.value = null
  focusCode()
}
</script>

<template>
  <div v-if="register.connection === null" class="alert alert-info">
    Die Kasse ist noch nicht eingerichtet.
    <button type="button" class="btn btn-link p-0 align-baseline" @click="emit('setup')">Zur Einrichtung</button>
  </div>
  <div v-else-if="!register.online" class="alert alert-warning py-2">
    <b>Offline-Modus:</b> die Annahmen werden gespeichert und gesendet, sobald die Website erreichbar ist.
  </div>

  <!-- result of the acceptance -->
  <div v-if="done" class="card mx-auto" style="max-width: 40rem">
    <div class="card-body">
      <h2 class="h5">
        Annahme
        <span v-if="done.state === 'queued'" class="badge text-bg-warning ms-1">offline gespeichert</span>
      </h2>
      <p class="total mb-2">{{ acceptedCount }} Artikel angenommen</p>
      <div v-if="problems.length" class="alert alert-danger">
        Nicht angenommen:
        <ul class="mb-0">
          <li v-for="(entry, index) in problems" :key="index">
            {{ entry.line.barcodeId }} {{ entry.line.name }}: {{ transferResultTexts[entry.result] }}
          </li>
        </ul>
      </div>
      <p v-if="missing > 0" class="text-warning-emphasis">
        Von {{ sellerName }} fehlen noch {{ missing }} Artikel.
      </p>
      <button type="button" class="btn btn-primary btn-pay w-100" @click="next">Nächste Annahme</button>
    </div>
  </div>

  <template v-else>
    <form class="d-flex gap-2 mb-2" @submit.prevent="addItem">
      <input ref="codeInput" v-model="code" type="text" class="form-control code-input" placeholder="Artikel-Code, z. B. I211"
             autocomplete="off" autocapitalize="characters" spellcheck="false" enterkeyhint="enter"
             :disabled="register.connection === null">
      <button type="submit" class="btn btn-outline-primary px-4" :disabled="register.connection === null">+</button>
    </form>
    <div v-if="message" class="alert py-2" :class="message.css">{{ message.text }}</div>

    <div class="row g-3">
      <div class="col-md-6">
        <h2 class="h6">Diese Annahme ({{ list.length }} Artikel)</h2>
        <ul class="list-group mb-3">
          <li v-if="list.length === 0" class="list-group-item text-body-secondary">Artikel der Abgabe scannen.</li>
          <li v-for="(line, index) in list" :key="line.id" class="list-group-item d-flex gap-2 align-items-center">
            <div class="flex-grow-1">
              <div><span class="text-body-secondary me-1">{{ line.barcodeId }}</span>{{ line.name }}</div>
              <div class="small text-body-secondary">{{ line.sellerName }}</div>
            </div>
            <button type="button" class="btn btn-sm btn-outline-secondary" title="entfernen" aria-label="entfernen"
                    @click="removeLine(index)">✕</button>
          </li>
        </ul>
        <button type="button" class="btn btn-success btn-pay w-100" :disabled="list.length === 0 || busy" @click="accept">
          Annahme bestätigen{{ register.online ? '' : ' (offline)' }}
        </button>
      </div>

      <div v-if="sellerId !== null" class="col-md-6">
        <h2 class="h6">
          Artikel von {{ sellerName }}
          <span v-if="missing" class="badge text-bg-warning">{{ missing }} fehlen</span>
        </h2>
        <ul class="list-group list-group-flush small">
          <li v-for="{ item, state } in sellerItems" :key="item.id" class="list-group-item d-flex gap-2 align-items-center px-0">
            <span class="text-body-secondary">{{ item.barcode_id }}</span>
            <span class="flex-grow-1">{{ item.name }}<template v-if="!item.labeled"> (nicht etikettiert)</template></span>
            <span class="badge" :class="stateTexts[state].css">{{ stateTexts[state].text }}</span>
          </li>
        </ul>
      </div>
    </div>
  </template>
</template>
