<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import SellerEditorModal from '../components/SellerEditorModal.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPhpDate } from '../format'
import type { ItemCounts, SellerEditResult, SellerList } from '../types'

const list = ref<SellerList | null>(null)
const editSellerId = ref<number | null>(null)

const atHome = (counts: ItemCounts) => counts.created + counts.labeled
const total = (counts: ItemCounts) => atHome(counts) + counts.transfered + counts.sold

/** sellers, newest first (the backend sends them ordered by id descending) */
const sellers = computed(() =>
  Object.entries(list.value?.details ?? {})
    .map(([id, details]) => ({ id: Number(id), ...details }))
    .sort((a, b) => b.id - a.id),
)

async function load(): Promise<void> {
  try {
    list.value = await api.sellers()
  } catch {
    errorDialog()
  }
}

function onSaved(seller: SellerEditResult['seller']): void {
  const details = list.value?.details[String(editSellerId.value)]
  if (details && list.value) {
    list.value.sum.limits.actual += seller.limit - details.limit
    list.value.sum.limits.requested += seller.limit_request - details.limit_request
    Object.assign(details, seller)
  }
  editSellerId.value = null
}

onMounted(load)
</script>

<template>
  <h1 class="mb-4">Verkäufer verwalten</h1>

  <div class="table-responsive">
    <table class="table table-striped align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Nachname</th>
          <th>Vorname</th>
          <th>E-Mail</th>
          <th class="text-center"><img src="img/icons/house.png" title="eingetragen / gelabelt" alt="zu Hause"></th>
          <th class="text-center"><img src="img/icons/shop.png" title="abgegeben" alt="abgegeben"></th>
          <th class="text-center"><img src="img/icons/coins.png" title="verkauft" alt="verkauft"></th>
          <th class="text-center">
            <img src="img/icons/sum.png" title="eingetragen / gelabelt / abgegeben / verkauft" alt="Summe">
          </th>
          <th class="text-center"><img src="img/icons/stop.png" title="limit" alt="Limit"></th>
          <th class="text-center"><img src="img/icons/road_sign.png" title="limitwunsch" alt="Limitwunsch"></th>
          <th class="text-center" title="Spenden / Mehrfachverkauf erlaubt">erlaubt</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="seller in sellers" :key="seller.id">
          <td>{{ seller.id }}</td>
          <td>{{ seller.last_name }}</td>
          <td>{{ seller.first_name }}</td>
          <td>{{ seller.mail }}</td>
          <td class="text-center">{{ atHome(seller.count_items) }}</td>
          <td class="text-center">{{ seller.count_items.transfered }}</td>
          <td class="text-center">{{ seller.count_items.sold }}</td>
          <td class="text-center"><b>{{ total(seller.count_items) }}</b></td>
          <td class="text-center">
            <span v-if="seller.limit_till" class="badge rounded-pill text-bg-secondary"
                  :title="`bis ${formatPhpDate(seller.limit_till)}`">{{ seller.limit }}</span>
            <span v-else>{{ seller.limit }}</span>
          </td>
          <td class="text-center">
            <span :class="{ 'badge rounded-pill text-bg-warning': seller.limit_request > seller.limit }">
              {{ seller.limit_request }}
            </span>
          </td>
          <td class="text-center text-nowrap">
            <span v-if="seller.donation_enabled" class="badge text-bg-info me-1" title="Spenden erlaubt">Spenden</span>
            <span v-if="seller.multi_sale_enabled" class="badge text-bg-info" title="Mehrfachverkauf erlaubt">mehrfach</span>
          </td>
          <td class="text-center">
            <img src="img/icons/pencil.png" class="cursor-pointer" :title="`Verkäufer ${seller.id} bearbeiten`"
                 alt="bearbeiten" @click="editSellerId = seller.id">
          </td>
        </tr>
        <tr v-if="list">
          <th colspan="4"></th>
          <td class="text-center">{{ atHome(list.sum.items) }}</td>
          <td class="text-center">{{ list.sum.items.transfered }}</td>
          <td class="text-center">{{ list.sum.items.sold }}</td>
          <td class="text-center"><b>{{ total(list.sum.items) }}</b></td>
          <td class="text-center">{{ list.sum.limits.actual }}</td>
          <td class="text-center">{{ list.sum.limits.requested }}</td>
          <td></td>
          <td></td>
        </tr>
      </tbody>
    </table>
  </div>

  <SellerEditorModal v-if="editSellerId !== null" :seller-id="editSellerId"
                     @close="editSellerId = null" @saved="onSaved" />
</template>
