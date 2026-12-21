<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import { itemStateOrder, itemStateReached, stateIconTitle, stateIcons } from '../itemState'
import type { Item, SellerDetails } from '../types'

type Column = 'seller' | 'id' | 'name' | 'publisher' | 'price' | 'state'

const columns: { key: Column; title: string; class?: string }[] = [
  { key: 'seller', title: 'V#', class: 'text-center' },
  { key: 'id', title: 'I#', class: 'text-center' },
  { key: 'name', title: 'Titel' },
  { key: 'publisher', title: 'Verlag' },
  { key: 'price', title: 'Preis', class: 'text-end' },
]

const items = ref<Item[]>([])
const sellers = ref<Record<string, SellerDetails>>({})
const loading = ref(false)
const search = ref('')
const sortBy = ref<Column>('id')
const ascending = ref(true)

/** tooltip of the seller number: name, or the mail while the seller has not entered a name */
function sellerTitle(sellerId: number): string {
  const seller = sellers.value[String(sellerId)]
  if (!seller) {
    return `Verkäufer ${sellerId}`
  }
  const name = [seller.first_name, seller.last_name].filter(Boolean).join(' ')
  return name || seller.mail
}

function sortValue(item: Item, column: Column): string | number {
  return column === 'state' ? itemStateOrder.indexOf(item.state) : item[column] ?? ''
}

const rows = computed(() => {
  const term = search.value.trim().toLowerCase()
  const filtered = term
    ? items.value.filter((item) =>
      [item.seller, item.id, item.name, item.publisher, formatPrice(item.price), item.boxed_as_new ? 'ja' : 'nein']
        .some((value) => String(value ?? '').toLowerCase().includes(term)))
    : items.value
  const direction = ascending.value ? 1 : -1
  return [...filtered].sort((a, b) => {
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

async function load(): Promise<void> {
  loading.value = true
  try {
    const [allItems, sellerList] = await Promise.all([api.allItems(), api.sellers()])
    items.value = allItems
    sellers.value = sellerList.details
  } catch {
    errorDialog()
  } finally {
    loading.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <h1 class="mb-0">Spiele suchen</h1>
    <button type="button" class="btn btn-outline-secondary" :disabled="loading" @click="load">Aktualisieren</button>
  </div>

  <div class="mb-2">
    <input v-model="search" type="search" class="form-control search-input" placeholder="Suchen"
           aria-label="Spiele suchen">
  </div>

  <div class="table-responsive">
    <table class="table table-striped table-hover">
      <thead>
        <tr>
          <th v-for="column in columns" :key="column.key" class="cursor-pointer user-select-none" :class="column.class"
              @click="sort(column.key)">
            {{ column.title }}
            <span v-if="sortBy === column.key">{{ ascending ? '▲' : '▼' }}</span>
          </th>
          <th class="text-center">Neu</th>
          <th class="cursor-pointer user-select-none text-nowrap" @click="sort('state')">
            Status
            <span v-if="sortBy === 'state'">{{ ascending ? '▲' : '▼' }}</span>
          </th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in rows" :key="item.id">
          <td class="text-center"><span :title="sellerTitle(item.seller)">{{ item.seller }}</span></td>
          <td class="text-center">{{ item.id }}</td>
          <td>{{ item.name }}</td>
          <td>{{ item.publisher }}</td>
          <td class="text-end">{{ formatPrice(item.price) }}</td>
          <td class="text-center">{{ item.boxed_as_new ? 'ja' : 'nein' }}</td>
          <td class="text-nowrap">
            <AppIcon v-for="icon in stateIcons" :key="icon.state" :name="icon.icon" class="me-1"
                     :inactive="!itemStateReached(item.state, icon.state)" :title="stateIconTitle(item.state, icon)" />
          </td>
        </tr>
        <tr v-if="rows.length === 0">
          <td colspan="7" class="text-center text-muted">Keine passenden Einträge gefunden</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.search-input {
  max-width: 28rem;
}
</style>
