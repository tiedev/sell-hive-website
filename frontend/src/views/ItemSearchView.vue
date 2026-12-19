<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import type { Item } from '../types'

type Column = 'seller' | 'id' | 'name' | 'publisher' | 'price'

const columns: { key: Column; title: string; class?: string }[] = [
  { key: 'seller', title: 'V#', class: 'text-center' },
  { key: 'id', title: 'I#', class: 'text-center' },
  { key: 'name', title: 'Titel' },
  { key: 'publisher', title: 'Verlag' },
  { key: 'price', title: 'Preis', class: 'text-end' },
]

const items = ref<Item[]>([])
const search = ref('')
const sortBy = ref<Column>('id')
const ascending = ref(true)

const rows = computed(() => {
  const term = search.value.trim().toLowerCase()
  const filtered = term
    ? items.value.filter((item) =>
      [item.seller, item.id, item.name, item.publisher, formatPrice(item.price), item.boxed_as_new ? 'ja' : 'nein']
        .some((value) => String(value ?? '').toLowerCase().includes(term)))
    : items.value
  const direction = ascending.value ? 1 : -1
  return [...filtered].sort((a, b) => {
    const x = a[sortBy.value] ?? ''
    const y = b[sortBy.value] ?? ''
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

onMounted(async () => {
  try {
    items.value = await api.allItems()
  } catch {
    errorDialog()
  }
})
</script>

<template>
  <h1 class="mb-4">Spiele</h1>

  <div class="d-flex justify-content-end mb-2">
    <input v-model="search" type="search" class="form-control w-auto" placeholder="Suchen">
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
        </tr>
      </thead>
      <tbody>
        <tr v-for="item in rows" :key="item.id">
          <td class="text-center">{{ item.seller }}</td>
          <td class="text-center">{{ item.id }}</td>
          <td>{{ item.name }}</td>
          <td>{{ item.publisher }}</td>
          <td class="text-end">{{ formatPrice(item.price) }}</td>
          <td class="text-center">{{ item.boxed_as_new ? 'ja' : 'nein' }}</td>
        </tr>
        <tr v-if="rows.length === 0">
          <td colspan="6" class="text-center text-muted">Keine passenden Einträge gefunden</td>
        </tr>
      </tbody>
    </table>
  </div>
</template>
