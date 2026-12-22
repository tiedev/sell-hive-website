<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import SepaExportModal from '../components/SepaExportModal.vue'
import { api } from '../api'
import { saveBlob } from '../download'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import type { SaleReport, SaleReportItem, SaleResult } from '../types'

const results: Record<SaleResult, { text: string; badge: string; title: string }> = {
  sold: { text: 'verkauft', badge: 'text-bg-success', title: 'Spiel wurde als verkauft markiert.' },
  already_sold: {
    text: 'bereits verkauft', badge: 'text-bg-warning',
    title: 'Spiel war schon verkauft (z. B. doppelte Meldung) und ist nicht mehrfach verkaufbar: die Verkaufszeit der ersten Meldung bleibt erhalten.',
  },
  donation_denied: {
    text: 'Spende abgelehnt', badge: 'text-bg-danger',
    title: 'Für dieses Spiel wurde eine Spende gemeldet, es nimmt aber keine an: das Spiel wurde nicht verkauft.',
  },
  reserved: {
    text: 'reserviert', badge: 'text-bg-warning',
    title: 'Das Spiel war gerade in einer laufenden Kartenzahlung an einer anderen Kasse: es wurde nicht verkauft.',
  },
  unknown: { text: 'unbekannt', badge: 'text-bg-danger', title: 'Es gibt kein Spiel mit dieser Nummer.' },
  invalid: { text: 'ungültig', badge: 'text-bg-danger', title: 'Die gemeldete Nummer ist keine positive Zahl oder die Spende keine Zahl ab 0.' },
}

const reports = ref<SaleReport[]>([])
const loaded = ref(false)
const loading = ref(false)
/** dialog of the SEPA credit transfer of the payouts */
const sepaOpen = ref(false)
const pdfLoading = ref(false)
const excelLoading = ref(false)

/** settlement PDF of all sellers: overview (landscape), then one settlement per seller */
async function downloadSettlements(): Promise<void> {
  if (pdfLoading.value) {
    return
  }
  pdfLoading.value = true
  try {
    saveBlob(await api.settlementsPdf(), `abrechnungen-${new Date().toISOString().slice(0, 10)}.pdf`)
  } catch {
    errorDialog()
  } finally {
    pdfLoading.value = false
  }
}
async function downloadExcel(): Promise<void> {
  if (excelLoading.value) {
    return
  }
  excelLoading.value = true
  try {
    saveBlob(await api.sellerListExcel(), `verkaeufer-${new Date().toISOString().slice(0, 10)}.xlsx`)
  } catch {
    errorDialog()
  } finally {
    excelLoading.value = false
  }
}
const search = ref('')
const onlyProblems = ref(false)

const dateTime = new Intl.DateTimeFormat('de-DE', { dateStyle: 'medium', timeStyle: 'medium' })

onMounted(load)

async function load(): Promise<void> {
  loading.value = true
  try {
    reports.value = await api.salesLog()
    loaded.value = true
  } catch {
    errorDialog()
  } finally {
    loading.value = false
  }
}

function matches(item: SaleReportItem): boolean {
  if (onlyProblems.value && item.result === 'sold') {
    return false
  }
  const text = search.value.trim().toLowerCase()
  if (!text) {
    return true
  }
  return [item.reported_id, item.item_name, item.seller_name, item.seller_id]
    .some((value) => value !== null && String(value).toLowerCase().includes(text))
}

const filtering = computed(() => onlyProblems.value || search.value.trim() !== '')

/** reports with the entries matching the filter; reports without matching entries are hidden while filtering */
const shownReports = computed(() =>
  reports.value
    .map((report) => ({ report, items: report.items.filter(matches) }))
    .filter(({ items }) => items.length > 0 || !filtering.value))

/** sum of the accepted donations (of sold entries) */
const totalDonation = computed(() => reports.value
  .flatMap((report) => report.items)
  .filter((item) => item.result === 'sold')
  .reduce((sum, item) => sum + item.donation, 0))

const totals = computed(() => {
  const counts: Record<SaleResult, number> = { sold: 0, already_sold: 0, reserved: 0, donation_denied: 0, unknown: 0, invalid: 0 }
  for (const report of reports.value) {
    for (const item of report.items) {
      counts[item.result]++
    }
  }
  return counts
})

function countText(report: SaleReport): string {
  const counts = new Map<SaleResult, number>()
  for (const item of report.items) {
    counts.set(item.result, (counts.get(item.result) ?? 0) + 1)
  }
  if (counts.size === 0) {
    return 'keine Spiele gemeldet'
  }
  return [...counts].map(([result, count]) => `${count} ${results[result].text}`).join(', ')
}
</script>

<template>
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="mb-0">Verkaufslog</h1>
    <div class="d-flex flex-wrap gap-2">
      <!-- icon on the left, a spinner instead while the file is created -->
      <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 text-nowrap" :disabled="pdfLoading"
              title="Übersicht aller Verkäufer und die Abrechnung jedes Verkäufers (je eine Seite zum Ausgeben) als PDF"
              @click="downloadSettlements">
        <span v-if="pdfLoading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        <AppIcon v-else name="document" :size="18" />
        Abrechnungen (PDF)
      </button>
      <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 text-nowrap" :disabled="excelLoading"
              title="Liste aller Verkäufer mit Adresse, Bankverbindung, Anzahl der Spiele, Erlös, Gebühren und Auszahlungsbetrag als Excel-Datei"
              @click="downloadExcel">
        <span v-if="excelLoading" class="spinner-border spinner-border-sm" aria-hidden="true"></span>
        <AppIcon v-else name="table" :size="18" />
        Excel-Export (XLSX)
      </button>
      <button type="button" class="btn btn-outline-primary d-inline-flex align-items-center gap-2 text-nowrap"
              title="Auszahlungen an die Verkäufer als SEPA-XML exportieren" @click="sepaOpen = true">
        <AppIcon name="bank" :size="18" />
        SEPA-Export (XML)
      </button>
      <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 text-nowrap" :disabled="loading"
              @click="load">
        <AppIcon name="refresh" :size="18" />
        aktualisieren
      </button>
    </div>
  </div>

  <p class="text-body-secondary">
    Jede Meldung verkaufter Spiele durch die Kasse wird mit Zeitpunkt protokolliert, auch unbekannte, ungültige und
    doppelt gemeldete Nummern. Spielname und Preis entsprechen dem Stand zum Zeitpunkt der Meldung.
  </p>

  <template v-if="loaded">
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-6 g-3 mb-4">
      <!-- donations (if any), reports, one card per result -->
      <div v-if="totalDonation > 0" class="col">
        <div class="card h-100" title="Summe der angenommenen Spenden">
          <div class="card-body">
            <div class="text-body-secondary small">Spenden</div>
            <div class="fs-3">{{ formatPrice(totalDonation) }}</div>
          </div>
        </div>
      </div>
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">Meldungen</div>
            <div class="fs-3">{{ reports.length }}</div>
          </div>
        </div>
      </div>
      <div v-for="(result, key) in results" :key="key" class="col">
        <div class="card h-100" :title="result.title">
          <div class="card-body">
            <div class="text-body-secondary small">{{ result.text }}</div>
            <div class="fs-3">{{ totals[key] }}</div>
          </div>
        </div>
      </div>
    </div>

    <div class="row g-3 align-items-center mb-3">
      <div class="col-md-6">
        <input v-model="search" type="search" class="form-control" aria-label="Suche"
               placeholder="Suche nach Spiel-Nr., Spielname oder Verkäufer">
      </div>
      <div class="col-md-6">
        <div class="form-check">
          <input id="only-problems" v-model="onlyProblems" type="checkbox" class="form-check-input">
          <label for="only-problems" class="form-check-label">
            nur Auffälligkeiten (bereits verkauft, reserviert, Spende abgelehnt, unbekannt, ungültig)
          </label>
        </div>
      </div>
    </div>

    <p v-if="reports.length === 0" class="text-body-secondary">Die Kasse hat noch keine Verkäufe gemeldet.</p>
    <p v-else-if="shownReports.length === 0" class="text-body-secondary">Keine Einträge zu diesem Filter.</p>

    <div v-else class="table-responsive">
      <table class="table table-sm align-middle">
        <thead>
          <tr>
            <th>Spiel-Nr.</th>
            <th>Ergebnis</th>
            <th>Spiel</th>
            <th>Verkäufer</th>
            <th class="text-end">Preis</th>
            <th class="text-end">Spende</th>
          </tr>
        </thead>
        <tbody v-for="{ report, items } in shownReports" :key="report.id">
          <tr class="table-light">
            <th colspan="6" class="fw-normal">
              <b>{{ dateTime.format(new Date(report.created_at)) }}</b>
              <span class="text-body-secondary ms-2">
                Meldung {{ report.id }}<template v-if="report.cashpoint_name"> von {{ report.cashpoint_name }}</template><template
                  v-if="report.client_ip"> ({{ report.client_ip }})</template><template
                  v-if="report.sold_at">, offline verkauft {{ dateTime.format(new Date(report.sold_at)) }}</template><template
                  v-if="report.payment">, Kartenzahlung {{ formatPrice(report.payment.amount) }}<template
                  v-if="report.payment.transaction_code"> ({{ report.payment.transaction_code }})</template></template>:
                {{ countText(report) }}
              </span>
            </th>
          </tr>
          <tr v-for="(item, index) in items" :key="index">
            <td>{{ item.reported_id }}</td>
            <td>
              <span class="badge" :class="results[item.result].badge" :title="results[item.result].title">
                {{ results[item.result].text }}
              </span>
            </td>
            <td>{{ item.item_name ?? '–' }}</td>
            <td>
              <template v-if="item.seller_id !== null">
                {{ item.seller_id }}<template v-if="item.seller_name"> – {{ item.seller_name }}</template>
              </template>
              <template v-else>–</template>
            </td>
            <td class="text-end">{{ item.item_price !== null ? formatPrice(item.item_price) : '–' }}</td>
            <td class="text-end" :class="{ 'text-decoration-line-through text-body-secondary': item.donation > 0 && item.result !== 'sold' }">
              {{ item.donation > 0 ? formatPrice(item.donation) : '–' }}
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </template>
  <SepaExportModal v-if="sepaOpen" @close="sepaOpen = false" />
</template>
