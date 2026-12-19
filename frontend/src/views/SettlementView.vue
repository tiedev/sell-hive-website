<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import { stateIconSrc, stateIconTitle, stateIcons } from '../itemState'
import type { Settlement } from '../types'

const settlement = ref<Settlement | null>(null)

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
    Für jedes eingestellte Spiel fällt eine Einstellgebühr an, für jedes verkaufte Spiel zusätzlich eine
    Verkaufsgebühr, beide abhängig vom Verkaufspreis. Umsatz entsteht durch die verkauften Spiele; der Gewinn ist der
    Umsatz abzüglich der Gebühren.
  </p>

  <template v-if="settlement">
    <div class="row row-cols-2 row-cols-md-3 row-cols-xl-5 g-3 mb-4">
      <div class="col">
        <div class="card h-100">
          <div class="card-body">
            <div class="text-body-secondary small">verkaufte Spiele</div>
            <div class="fs-3">{{ settlement.sum.sold }} / {{ settlement.sum.items }}</div>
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
            <th class="text-end">Einstellgebühr</th>
            <th class="text-end">Verkaufsgebühr</th>
            <th class="text-end">Umsatz</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="(item, index) in settlement.items" :key="item.id">
            <td class="text-end text-body-secondary">{{ index + 1 }}</td>
            <td>{{ item.name }}</td>
            <td>{{ item.publisher }}</td>
            <td class="text-nowrap">
              <img v-for="icon in stateIcons" :key="icon.state" :src="stateIconSrc(item.state, icon)"
                   :title="stateIconTitle(item.state, icon)" :alt="stateIconTitle(item.state, icon)"
                   width="24" height="24" class="me-1">
            </td>
            <td class="text-end">{{ formatPrice(item.price) }}</td>
            <td class="text-end">{{ formatPrice(item.listing_fee) }}</td>
            <td class="text-end" :class="{ 'text-body-secondary': item.state !== 'sold' }">
              {{ item.state === 'sold' ? formatPrice(item.sale_fee) : '–' }}
            </td>
            <td class="text-end" :class="{ 'text-body-secondary': item.state !== 'sold' }">
              {{ item.state === 'sold' ? formatPrice(item.revenue) : '–' }}
            </td>
          </tr>
        </tbody>
        <tfoot class="fw-bold">
          <tr>
            <td></td>
            <td colspan="3">Summe</td>
            <td class="text-end">{{ formatPrice(settlement.sum.price) }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.listing_fee) }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.sale_fee) }}</td>
            <td class="text-end">{{ formatPrice(settlement.sum.revenue) }}</td>
          </tr>
          <tr>
            <td></td>
            <td colspan="6">Gewinn (Umsatz − Einstellgebühren − Verkaufsgebühren)</td>
            <td class="text-end" :class="settlement.sum.profit < 0 ? 'text-danger' : 'text-success'">
              {{ formatPrice(settlement.sum.profit) }}
            </td>
          </tr>
        </tfoot>
      </table>
    </div>
  </template>
</template>
