<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import { ApiError, api } from '../api'
import { errorDialog } from '../dialogs'
import { phpDateToIso, tomorrowIso } from '../format'
import { formatIban } from '../profileFormat'
import type { Seller, SellerEditResult } from '../types'

const props = defineProps<{ sellerId: number }>()
const emit = defineEmits<{ close: []; saved: [seller: SellerEditResult['seller']] }>()

const form = reactive({
  limitRequest: 0, limit: 0, limitTill: '', donationEnabled: false, multiSaleEnabled: false, listingFeePercent: 100,
})
const invalid = ref(false)
/** name, address, IBAN and account holder as entered by the seller (read only) */
const profile = ref<Seller | null>(null)

onMounted(async () => {
  try {
    const seller = await api.seller(props.sellerId)
    profile.value = seller
    form.limitRequest = seller.limit_request
    form.limit = seller.limit
    form.limitTill = phpDateToIso(seller.limit_till)
    form.donationEnabled = seller.donation_enabled
    form.multiSaleEnabled = seller.multi_sale_enabled
    form.listingFeePercent = seller.listing_fee_percent
  } catch {
    emit('close')
    errorDialog()
  }
})

async function save(): Promise<void> {
  try {
    const result = await api.editSeller(props.sellerId, {
      limitRequest: form.limitRequest,
      limit: form.limit,
      limitTill: form.limitTill || null,
      donationEnabled: form.donationEnabled,
      multiSaleEnabled: form.multiSaleEnabled,
      listingFeePercent: form.listingFeePercent,
    })
    emit('saved', result.seller)
  } catch (error) {
    // the backend answers invalid input with HTTP 400 (without details)
    if (error instanceof ApiError && error.status === 400) {
      invalid.value = true
    } else {
      emit('close')
      errorDialog()
    }
  }
}
</script>

<template>
  <BaseModal title="Verkäufer bearbeiten" @close="emit('close')" @enter="save">
    <div v-if="profile" class="mb-3 small">
      <div class="fw-bold">Angaben des Verkäufers</div>
      <template v-if="profile.first_name || profile.last_name || profile.street || profile.iban">
        <div>{{ [profile.first_name, profile.last_name].filter(Boolean).join(' ') || '–' }}</div>
        <div>{{ [profile.street, profile.house_number].filter(Boolean).join(' ') || '–' }}</div>
        <div>{{ [profile.zip, profile.city].filter(Boolean).join(' ') || '–' }}</div>
        <div class="font-monospace">IBAN {{ formatIban(profile.iban) || '–' }}</div>
        <div v-if="profile.account_holder">Kontoinhaber {{ profile.account_holder }}</div>
      </template>
      <div v-else class="text-body-secondary">noch keine Angaben</div>
      <div v-if="!profile.profile_complete" class="text-warning-emphasis">Angaben unvollständig</div>
    </div>
    <div v-if="invalid" class="alert alert-danger" role="alert">
      Bitte die Eingaben prüfen: Limitwunsch und Limit müssen Zahlen ab 0 sein, „gültig bis" muss leer sein oder in
      der Zukunft liegen, die Einstellgebühren eine ganze Zahl von 0 bis 500 %.
    </div>
    <div class="mb-3">
      <label class="form-label" for="sellerLimitRequest">Limitwunsch</label>
      <input id="sellerLimitRequest" v-model.number="form.limitRequest" type="number" min="0" class="form-control">
    </div>
    <div class="mb-3">
      <label class="form-label" for="sellerLimit">Limit</label>
      <input id="sellerLimit" v-model.number="form.limit" type="number" min="0" class="form-control">
    </div>
    <div class="mb-3">
      <label class="form-label" for="sellerLimitTill">gültig bis</label>
      <input id="sellerLimitTill" v-model="form.limitTill" type="date" :min="tomorrowIso()" class="form-control">
    </div>
    <div class="mb-3">
      <label class="form-label" for="sellerListingFeePercent">Einstellgebühren</label>
      <div class="input-group">
        <input id="sellerListingFeePercent" v-model.number="form.listingFeePercent" type="number" min="0" max="500"
               step="1" class="form-control text-end">
        <span class="input-group-text">%</span>
      </div>
      <div class="form-text">
        Anteil der Einstellgebühren laut Seite „Gebühren“: 100 % = normal, z. B. 50 % = halbe Gebühr, 0 % = keine.
        Die Verkaufsgebühren bleiben unverändert.
      </div>
    </div>
    <div class="form-check mb-2">
      <input id="sellerDonationEnabled" v-model="form.donationEnabled" type="checkbox" class="form-check-input">
      <label class="form-check-label" for="sellerDonationEnabled">Spenden erlauben</label>
      <div class="form-text">Der Verkäufer kann Spiele markieren, für die die Kasse eine Spende annimmt.</div>
    </div>
    <div class="form-check mb-2">
      <input id="sellerMultiSaleEnabled" v-model="form.multiSaleEnabled" type="checkbox" class="form-check-input">
      <label class="form-check-label" for="sellerMultiSaleEnabled">Mehrfachverkauf erlauben</label>
      <div class="form-text">Der Verkäufer kann Spiele markieren, die mehrfach verkauft werden können.</div>
    </div>
    <p class="small text-muted mb-0">
      Wird eine Erlaubnis entzogen, bleiben die Markierungen der Spiele erhalten, wirken aber nicht mehr.
    </p>
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" @click="save">abschicken</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
