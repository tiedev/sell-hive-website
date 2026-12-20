<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import AppIcon from '../components/AppIcon.vue'
import { itemStateReached, stateIconTitle, stateIcons } from '../itemState'
import type { Settlement } from '../types'

const settlement = ref<Settlement | null>(null)

/** columns only for sellers with items sold more than once / with donations */
const showSales = computed(() => !!settlement.value?.items.some((item) => item.multi_sale || item.sales > 1))
const showDonation = computed(() =>
  !!settlement.value?.items.some((item) => item.donation_accepted || item.donation > 0))
/** columns before the price column (for the sum rows) */
const columnsBeforePrice = 3

onMounted(async () => {
  try {
    settlement.value = await api.settlement()
  } catch {
    errorDialog()
  }
})
</script>

<template>
  <h1 class="mb-3">Abrechnung</h1>

  <p class="text-body-secondary">
    Für jedes bei der Abgabe angenommene Spiel fällt eine Einstellgebühr an, für jeden Verkauf zusätzlich eine
    Verkaufsgebühr, beide abhängig vom Verkaufspreis. Nicht abgegebene Spiele kosten nichts. Umsatz entsteht durch die verkauften Spiele; der Gewinn ist der Umsatz abzüglich
    der Gebühren.
    <template v-if="showDonation">
      Spenden, die an der Kasse zusätzlich zum Preis gegeben werden, zählen zum Gewinn; die Verkaufsgebühr wird auf
      Preis und Spende berechnet.
    </template>
    <template v-if="showSales">Mehrfach verkaufte Spiele zählen jeden Verkauf einzeln.</template>
  </p>

  <template v-if="settlement">
    <div class="row row-cols-2 row-cols-md-3 g-3 mb-4" :class="showDonation ? 'row-cols-xl-6' : 'row-cols-xl-5'">
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">verkaufte Spiele</div>
            <div class="fs-3">{{ settlement.sum.sold }} / {{ settlement.sum.items }}</div>
            <div v-if="showSales" class="small text-body-secondary">{{ settlement.sum.sales }} Verkäufe</div>
          </div>
        </div>
      </div>
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">Einstellgebühren</div>
            <div class="fs-3">{{ formatPrice(settlement.sum.listing_fee) }}</div>
          </div>
        </div>
      </div>
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">Verkaufsgebühren</div>
            <div class="fs-3">{{ formatPrice(settlement.sum.sale_fee) }}</div>
          </div>
        </div>
      </div>
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">Umsatz</div>
            <div class="fs-3">{{ formatPrice(settlement.sum.revenue) }}</div>
          </div>
        </div>
      </div>
      <div v-if="showDonation" class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">Spenden</div>
            <div class="fs-3">{{ formatPrice(settlement.sum.donation) }}</div>
          </div>
        </div>
      </div>
      <div class="col">
        <div class="card h-100" :class="settlement.sum.profit < 0 ? 'border-danger' : 'border-success'">
          <div class="card-body">
            <div class="text-body-secondary small">Gewinn</div>
            <div class="fs-3" :class="settlement.sum.profit < 0 ? 'text-danger' : 'text-success'">
              {{ formatPrice(settlement.sum.profit) }}
            </div>
          </div>
        </div>
      </div>
    </div>

    <p v-if="settlement.items.length === 0" class="text-body-secondary">Du hast noch keine Spiele eingestellt.</p>

    <div v-else class="table-responsive">
      <table class="table align-middle">
        <thead>
          <tr>
            <th class="text-end">#</th>
            <th>Spiel</th>
            <th>Verlag oder Autor</th>
            <th>Status</th>
            <th class="text-end">Preis</th>
            <th v-if="showSales" class="text-end">Verkäufe</th>
            <th class="text-end">Einstellgebühr</th>
            <th class="text-end">Verkaufsgebühr</th>
            <th class="text-end">Umsatz</th>
            <th v-if="showDonation" class="text-end">Spenden</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(item, index) in settlement.items" :key="item.id">
            <td class="text-end text-body-secondary">{{ index + 1 }}</td>
            <td>
              {{ item.name }}
              <span v-if="item.multi_sale" class="badge text-bg-info ms-1" title="kann mehrfach verkauft werden">
                mehrfach
              </span>
              <span v-if="item.donation_accepted" class="badge text-bg-info ms-1" title="nimmt Spenden an">
                Spenden
              </span>
            </td>
            <td>{{ item.publisher }}</td>
            <td class="text-nowrap">
              <AppIcon v-for="icon in stateIcons" :key="icon.state" :name="icon.icon" class="me-1"
                       :inactive="!itemStateReached(item.state, icon.state)" :title="stateIconTitle(item.state, icon)" />
            </td>
            <td class="text-end">{{ formatPrice(item.price) }}</td>
            <td v-if="showSales" class="text-end" :class="{ 'text-body-secondary': item.sales === 0 }">
              {{ item.sales }}
            </td>
            <td class="text-end">{{ formatPrice(item.listing_fee) }}</td>
            <td class="text-end" :class="{ 'text-body-secondary': item.sales === 0 }">
              {{ item.sales > 0 ? formatPrice(item.sale_fee) : '–' }}
            </td>
            <td class="text-end" :class="{ 'text-body-secondary': item.sales === 0 }">
              {{ item.sales > 0 ? formatPrice(item.revenue) : '–' }}
            </td>
            <td v-if="showDonation" class="text-end" :class="{ 'text-body-secondary': item.donation === 0 }">
              {{ item.donation > 0 ? formatPrice(item.donation) : '–' }}
            </td>
          </tr>
        </tbody>
        <tfoot class="fw-bold">
          <tr>
            <td></td>
            <td :colspan="columnsBeforePrice">Summe</td>
            <td class="text-end">{{ formatPrice(settlement.sum.price) }}</td>
            <td v-if="showSales" class="text-end">{{ settlement.sum.sales }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.listing_fee) }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.sale_fee) }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.revenue) }}</td>
            <td v-if="showDonation" class="text-end">{{ formatPrice(settlement.sum.donation) }}</td>
          </tr>
          <tr>
            <td></td>
            <td :colspan="columnsBeforePrice + 4 + (showSales ? 1 : 0) + (showDonation ? 1 : 0) - 1">
              Gewinn (Umsatz{{ showDonation ? ' + Spenden' : '' }} − Einstellgebühren − Verkaufsgebühren)
            </td>
            <td class="text-end" :class="settlement.sum.profit < 0 ? 'text-danger' : 'text-success'">
              {{ formatPrice(settlement.sum.profit) }}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </template>
</template>
