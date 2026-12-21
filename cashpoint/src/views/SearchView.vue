<script setup lang="ts">
import { computed, ref } from 'vue'
import IconLabel from '../components/IconLabel.vue'
import { itemMatches, itemStatusOf, itemStatusOrder, itemStatusTexts, type ItemStatus } from '../cart'
import { formatPrice } from '../format'
import { register } from '../state'
import type { Item } from '../types'

type Column = 'seller' | 'id' | 'name' | 'publisher' | 'price' | 'status'

const columns: { key: Column; title: string; class?: string }[] = [
  { key: 'seller', title: 'V#', class: 'text-center' },
  { key: 'id', title: 'I#', class: 'text-center' },
  { key: 'name', title: 'Titel' },
  { key: 'publisher', title: 'Verlag' },
  { key: 'price', title: 'Preis', class: 'text-end' },
  { key: 'status', title: 'Status' },
]

const search = ref('')
const sortBy = ref<Column>('id')
const ascending = ref(true)
const loading = ref(false)
const message = ref<string | null>(null)

/** the items with their status on this device (sales and acceptances queued offline count) */
const entries = computed(() => {
  const queuedSold = register.queuedIds
  const queuedAccepted = register.queuedTransferIds
  return register.items.map((item) => ({
    item,
    sellerName: register.catalog.sellerName(item),
    status: itemStatusOf(item, queuedSold, queuedAccepted),
  }))
})

function sortValue(entry: { item: Item; status: ItemStatus }, column: Column): string | number {
  return column === 'status' ? itemStatusOrder.indexOf(entry.status) : entry.item[column] ?? ''
}

const rows = computed(() => {
  const filtered = entries.value.filter((entry) =>
    itemMatches(entry.item, entry.sellerName, search.value, formatPrice(entry.item.price)))
  const direction = ascending.value ? 1 : -1
  return filtered.sort((a, b) => {
    const x = sortValue(a, sortBy.value)
    const y = sortValue(b, sortBy.value)
    const compared = typeof x === 'number' && typeof y === 'number'
      ? x - y
      : String(x).localeCompare(String(y), 'de')
    return compared * direction
  })
})

function sort(column: Column): void {
  if (sortBy.value === column) {
    ascending.value = !ascending.value
  } else {
    sortBy.value = column
    ascending.value = true
  }
}

/** downloads items and sellers of the website again (online only; offline the data of the device is searched) */
async function refresh(): Promise<void> {
  loading.value = true
  message.value = null
  try {
    await register.refresh()
  } catch (error) {
    message.value = `Daten nicht abrufbar: ${String(error)}`
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <h1 class="h4 mb-0">Spiele suchen</h1>
    <button type="button" class="btn btn-outline-secondary" :disabled="loading || !register.online"
            :title="register.online ? 'Spiele und Verkäufer neu von der Website laden' : 'offline: nicht möglich'"
            @click="refresh">
      <IconLabel icon="refresh" label="Aktualisieren" />
    </button>
  </div>

  <div class="mb-2">
    <input v-model="search" type="search" class="form-control code-input search-input" placeholder="Suchen"
           autocomplete="off" spellcheck="false" aria-label="Spiele suchen">
  </div>
  <div v-if="message" class="alert alert-danger py-2">{{ message }}</div>
  <p class="small text-body-secondary mb-2">
    {{ rows.length }} von {{ entries.length }} Spielen · Daten vom
    {{ register.loadedAt ? new Date(register.loadedAt * 1000).toLocaleString('de-DE') : '–' }}
  </p>

  <div class="table-responsive">
    <table class="table table-striped table-hover align-middle">
      <thead>
        <tr>
          <th v-for="column in columns" :key="column.key" class="sortable text-nowrap" :class="column.class"
              @click="sort(column.key)">
            {{ column.title }}
            <span v-if="sortBy === column.key">{{ ascending ? '▲' : '▼' }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="entry in rows" :key="entry.item.id">
          <td class="text-center"><span :title="entry.sellerName">{{ entry.item.seller }}</span></td>
          <td class="text-center">{{ entry.item.id }}</td>
          <td>{{ entry.item.name }}</td>
          <td>{{ entry.item.publisher }}</td>
          <td class="text-end amount">{{ formatPrice(entry.item.price) }}</td>
          <td><span class="badge" :class="itemStatusTexts[entry.status].css">{{ itemStatusTexts[entry.status].text }}</span></td>
        </tr>
        <tr v-if="rows.length === 0">
          <td colspan="6" class="text-center text-body-secondary">Keine passenden Einträge gefunden</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.search-input {
  max-width: 28rem;
}

.sortable {
  cursor: pointer;
  user-select: none;
}
</style>
