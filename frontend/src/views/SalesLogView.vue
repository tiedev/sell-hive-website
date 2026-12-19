<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import type { SaleReport, SaleReportItem, SaleResult } from '../types'

const results: Record<SaleResult, { text: string; badge: string; title: string }> = {
  sold: { text: 'verkauft', badge: 'text-bg-success', title: 'Spiel wurde als verkauft markiert.' },
  already_sold: {
    text: 'bereits verkauft', badge: 'text-bg-warning',
    title: 'Spiel war schon verkauft (z. B. doppelte Meldung): die Verkaufszeit der ersten Meldung bleibt erhalten.',
  },
  unknown: { text: 'unbekannt', badge: 'text-bg-danger', title: 'Es gibt kein Spiel mit dieser Nummer.' },
  invalid: { text: 'ungültig', badge: 'text-bg-danger', title: 'Die gemeldete Nummer ist keine positive Zahl.' },
}

const reports = ref<SaleReport[]>([])
const loaded = ref(false)
const loading = ref(false)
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

const totals = computed(() => {
  const counts: Record<SaleResult, number> = { sold: 0, already_sold: 0, unknown: 0, invalid: 0 }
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
    <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load">aktualisieren</button>
  </div>

  <p class="text-body-secondary">
    Jede Meldung verkaufter Spiele durch die Kasse wird mit Zeitpunkt protokolliert, auch unbekannte, ungültige und
    doppelt gemeldete Nummern. Spielname und Preis entsprechen dem Stand zum Zeitpunkt der Meldung.
  </p>

  <template v-if="loaded">
    <div class="row row-cols-2 row-cols-md-5 g-3 mb-4">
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
            nur Auffälligkeiten (bereits verkauft, unbekannt, ungültig)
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
          </tr>
        </thead>
        <tbody v-for="{ report, items } in shownReports" :key="report.id">
          <tr class="table-light">
            <th colspan="5" class="fw-normal">
              <b>{{ dateTime.format(new Date(report.reported_at)) }}</b>
              <span class="text-body-secondary ms-2">
                Meldung {{ report.id }}<template v-if="report.client_ip"> von {{ report.client_ip }}</template>:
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
          </tr>
        </tbody>
      </table>
    </div>
  </template>
</template>
