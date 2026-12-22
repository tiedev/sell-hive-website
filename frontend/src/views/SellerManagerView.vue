<script setup lang="ts">
import AppIcon from '../components/AppIcon.vue'
import { computed, onMounted, ref } from 'vue'
import SellerEditorModal from '../components/SellerEditorModal.vue'
import { api } from '../api'
import { saveBlob } from '../download'
import { errorDialog } from '../dialogs'
import { formatPhpDate } from '../format'
import { homeOf, setRole } from '../session'
import { useRouter } from 'vue-router'
import type { ItemCounts, SellerEditResult, SellerList } from '../types'

const list = ref<SellerList | null>(null)
const editSellerId = ref<number | null>(null)
const pdfSellerId = ref<number | null>(null)
const loading = ref(false)
const router = useRouter()

/** the admin logs in as the seller: the website looks the same as for the seller, "Admin" in the navbar goes back */
async function loginAsSeller(sellerId: number): Promise<void> {
  try {
    await api.loginAsSeller(sellerId)
    await setRole('seller')
    await router.push(homeOf('seller'))
  } catch {
    errorDialog()
  }
}

const atHome = (counts: ItemCounts) => counts.created + counts.labeled
const total = (counts: ItemCounts) => atHome(counts) + counts.transfered + counts.sold

/** sellers, newest first (the backend sends them ordered by id descending) */
const sellers = computed(() =>
  Object.entries(list.value?.details ?? {})
    .map(([id, details]) => ({ id: Number(id), ...details }))
    .sort((a, b) => b.id - a.id),
)

async function load(): Promise<void> {
  loading.value = true
  try {
    list.value = await api.sellers()
  } catch {
    errorDialog()
  } finally {
    loading.value = false
  }
}

/** settlement PDF of one seller, e.g. to hand it out */
async function downloadSettlement(sellerId: number): Promise<void> {
  if (pdfSellerId.value !== null) {
    return
  }
  pdfSellerId.value = sellerId
  try {
    saveBlob(await api.sellerSettlementPdf(sellerId), `abrechnung-${String(sellerId).padStart(3, '0')}.pdf`)
  } catch {
    errorDialog()
  } finally {
    pdfSellerId.value = null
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
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <h1 class="mb-0">Verkäufer verwalten</h1>
    <button type="button" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2 text-nowrap" :disabled="loading"
            @click="load">
      <AppIcon name="refresh" :size="18" />
      aktualisieren
    </button>
  </div>

  <div class="table-responsive">
    <table class="table table-striped align-middle">
      <thead>
        <tr>
          <th>#</th>
          <th>Nachname</th>
          <th>Vorname</th>
          <th>E-Mail</th>
          <th title="Spenden / Mehrfachverkauf erlaubt, abweichende Einstellgebühren">Eigenschaften</th>
          <th class="text-center count-col"><AppIcon name="house" title="eingetragen / gelabelt" /></th>
          <th class="text-center count-col"><AppIcon name="shop" title="abgegeben" /></th>
          <th class="text-center count-col"><AppIcon name="coins" title="verkauft" /></th>
          <!-- the number columns all of the same width -->
          <th class="text-center count-col">
            <AppIcon name="sum" title="eingetragen / gelabelt / abgegeben / verkauft" />
          </th>
          <th class="text-center count-col"><AppIcon name="limit" title="Limit" /></th>
          <th class="text-center count-col"><AppIcon name="signpost" title="Limitwunsch" /></th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="seller in sellers" :key="seller.id">
          <td>{{ seller.id }}</td>
          <td>{{ seller.last_name }}</td>
          <td>{{ seller.first_name }}</td>
          <td>{{ seller.mail }}</td>
          <td>
            <!-- below each other where the table is narrow -->
            <div class="d-flex flex-wrap gap-1">
              <span v-if="seller.donation_enabled" class="badge text-bg-info" title="Spenden erlaubt">Spenden</span>
              <span v-if="seller.multi_sale_enabled" class="badge text-bg-info" title="Mehrfachverkauf erlaubt">mehrfach</span>
              <span v-if="seller.listing_fee_percent !== 100" class="badge text-bg-info"
                    title="Einstellgebühren in Prozent der Gebührenregeln">Gebühren: {{ seller.listing_fee_percent }}%</span>
            </div>
          </td>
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
            <button type="button" class="btn btn-link btn-sm p-0 me-2" :title="`Abrechnung von Verkäufer ${seller.id} (PDF)`"
                    :aria-label="`Abrechnung von Verkäufer ${seller.id} (PDF)`" :disabled="pdfSellerId !== null"
                    @click="downloadSettlement(seller.id)">
              <AppIcon name="receipt" :size="18" />
            </button>
            <button type="button" class="btn btn-link btn-sm p-0 me-2" :title="`Verkäufer ${seller.id} bearbeiten`"
                    :aria-label="`Verkäufer ${seller.id} bearbeiten`" @click="editSellerId = seller.id">
              <AppIcon name="pencil" :size="18" />
            </button>
            <!-- last: leaves the admin view -->
            <button type="button" class="btn btn-link btn-sm p-0" :title="`Als Verkäufer ${seller.id} anmelden`"
                    :aria-label="`Als Verkäufer ${seller.id} anmelden`" @click="loginAsSeller(seller.id)">
              <AppIcon name="login" :size="18" />
            </button>
          </td>
        </tr>
        <tr v-if="list">
          <th colspan="5"></th>
          <td class="text-center">{{ atHome(list.sum.items) }}</td>
          <td class="text-center">{{ list.sum.items.transfered }}</td>
          <td class="text-center">{{ list.sum.items.sold }}</td>
          <td class="text-center"><b>{{ total(list.sum.items) }}</b></td>
          <td class="text-center">{{ list.sum.limits.actual }}</td>
          <td class="text-center">{{ list.sum.limits.requested }}</td>
          <td></td>
        </tr>
      </tbody>
    </table>
  </div>

  <SellerEditorModal v-if="editSellerId !== null" :seller-id="editSellerId"
                     @close="editSellerId = null" @saved="onSaved" />
</template>

<style scoped>
.count-col {
  width: 4rem;
}
</style>
