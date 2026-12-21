<script setup lang="ts">
import { computed, ref } from 'vue'
import { chargedTotal, hasProblems, resultTexts, transferProblems, transferResultTexts } from '../cart'
import { formatPrice, formatTime } from '../format'
import { register } from '../state'
import type { LocalSale, LocalTransfer } from '../types'

const tab = ref<'sales' | 'transfers'>('sales')
const open = ref<string | null>(null)
const sending = ref(false)

const sums = computed(() => {
  let cash = 0
  let card = 0
  for (const sale of register.sales) {
    if (sale.state === 'rejected') {
      continue
    }
    const charged = sale.payment === 'card' ? sale.total : chargedTotal(sale.lines, sale.results)
    if (sale.payment === 'card') {
      card += charged
    } else {
      cash += charged
    }
  }
  return { cash, card }
})

function badge(sale: LocalSale): { text: string; css: string } {
  if (sale.state === 'queued') {
    return { text: 'wartet auf Senden', css: 'text-bg-warning' }
  }
  if (sale.state === 'rejected') {
    return { text: 'abgelehnt', css: 'text-bg-danger' }
  }
  if (hasProblems(sale) || sale.error) {
    return { text: 'nicht alles verkauft', css: 'text-bg-danger' }
  }
  return { text: 'gebucht', css: 'text-bg-success' }
}

function transferBadge(transfer: LocalTransfer): { text: string; css: string } {
  if (transfer.state === 'queued') {
    return { text: 'wartet auf Senden', css: 'text-bg-warning' }
  }
  if (transfer.state === 'rejected') {
    return { text: 'abgelehnt', css: 'text-bg-danger' }
  }
  return transferProblems(transfer) > 0 ? { text: 'nicht alles angenommen', css: 'text-bg-danger' } : { text: 'gemeldet', css: 'text-bg-success' }
}

async function sendNow() {
  sending.value = true
  try {
    await register.tick()
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
    <div>Bar: <b class="amount">{{ formatPrice(sums.cash) }}</b></div>
    <div>Karte: <b class="amount">{{ formatPrice(sums.card) }}</b></div>
    <div class="ms-auto">
      <button v-if="register.queuedCount" type="button" class="btn btn-warning" :disabled="sending || register.forcedOffline"
              @click="sendNow">
        {{ register.queuedCount }} offline gespeichert: jetzt senden
      </button>
    </div>
  </div>
  <p v-if="register.queuedCount && register.forcedOffline" class="text-body-secondary small">
    Der Offline-Modus ist manuell eingeschaltet (Einstellungen): Verkäufe und Annahmen werden erst danach gesendet.
  </p>

  <ul class="nav nav-tabs mb-3">
    <li class="nav-item">
      <button type="button" class="nav-link" :class="{ active: tab === 'sales' }" @click="tab = 'sales'">
        Verkäufe ({{ register.sales.length }})
      </button>
    </li>
    <li class="nav-item">
      <button type="button" class="nav-link" :class="{ active: tab === 'transfers' }" @click="tab = 'transfers'">
        Annahmen ({{ register.transfers.length }})
      </button>
    </li>
  </ul>

  <template v-if="tab === 'transfers'">
    <p v-if="register.transfers.length === 0" class="text-body-secondary">Noch keine Annahmen auf diesem Gerät.</p>
    <div class="list-group">
      <template v-for="transfer in register.transfers" :key="transfer.id">
        <button type="button" class="list-group-item list-group-item-action d-flex gap-2 align-items-center"
                @click="open = open === transfer.id ? null : transfer.id">
          <span class="amount text-body-secondary">{{ formatTime(transfer.at) }}</span>
          <span>{{ transfer.lines.length }} Artikel<template v-if="transfer.lines[0]">, {{ transfer.lines[0].sellerName }}</template></span>
          <span class="badge ms-auto" :class="transferBadge(transfer).css">{{ transferBadge(transfer).text }}</span>
        </button>
        <div v-if="open === transfer.id" class="list-group-item bg-body-tertiary small">
          <div v-for="(line, index) in transfer.lines" :key="index" class="d-flex gap-2">
            <span class="text-body-secondary">{{ line.barcodeId }}</span>
            <span>{{ line.name }}</span>
            <span class="text-body-secondary">({{ line.sellerName }})</span>
            <span v-if="transfer.results" class="ms-auto"
                  :class="transfer.results[index] === 'unknown' || transfer.results[index] === 'invalid' ? 'text-danger' : 'text-body-secondary'">
              {{ transferResultTexts[transfer.results[index]] }}
            </span>
          </div>
          <div v-if="transfer.error" class="text-danger mt-1">{{ transfer.error }}</div>
        </div>
      </template>
    </div>
  </template>

  <template v-else>
    <p v-if="register.sales.length === 0" class="text-body-secondary">Noch keine Verkäufe auf diesem Gerät.</p>
    <div class="list-group">
      <template v-for="sale in register.sales" :key="sale.id">
        <button type="button" class="list-group-item list-group-item-action d-flex gap-2 align-items-center"
                @click="open = open === sale.id ? null : sale.id">
          <span class="amount text-body-secondary">{{ formatTime(sale.soldAt) }}</span>
          <span>{{ sale.payment === 'card' ? 'Karte' : 'Bar' }}, {{ sale.lines.length }} Artikel</span>
          <span class="badge ms-auto" :class="badge(sale).css">{{ badge(sale).text }}</span>
          <b class="amount">{{ formatPrice(sale.payment === 'card' ? sale.total : chargedTotal(sale.lines, sale.results)) }}</b>
        </button>
        <div v-if="open === sale.id" class="list-group-item bg-body-tertiary small">
          <div v-for="(line, index) in sale.lines" :key="index" class="d-flex gap-2">
            <span class="text-body-secondary">{{ line.barcodeId }}</span>
            <span>{{ line.name }}</span>
            <span class="text-body-secondary">({{ line.sellerName }})</span>
            <span v-if="sale.results && sale.results[index] !== 'sold'" class="text-danger">{{ resultTexts[sale.results[index]] }}</span>
            <span class="ms-auto amount">
              {{ formatPrice(line.price) }}<template v-if="line.donation"> + {{ formatPrice(line.donation) }} Spende</template>
            </span>
          </div>
          <div v-if="sale.transactionCode" class="text-body-secondary mt-1">SumUp: {{ sale.transactionCode }}</div>
          <div v-if="sale.error" class="text-danger mt-1">{{ sale.error }}</div>
          <div class="text-body-secondary mt-1">Verkaufs-ID: {{ sale.id }}</div>
        </div>
      </template>
    </div>
  </template>
</template>
