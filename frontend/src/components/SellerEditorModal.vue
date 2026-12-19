<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import { ApiError, api } from '../api'
import { errorDialog } from '../dialogs'
import { phpDateToIso, tomorrowIso } from '../format'
import type { SellerEditResult } from '../types'

const props = defineProps<{ sellerId: number }>()
const emit = defineEmits<{ close: []; saved: [seller: SellerEditResult['seller']] }>()

const form = reactive({ limitRequest: 0, limit: 0, limitTill: '' })
const invalid = ref(false)

onMounted(async () => {
  try {
    const seller = await api.seller(props.sellerId)
    form.limitRequest = seller.limit_request
    form.limit = seller.limit
    form.limitTill = phpDateToIso(seller.limit_till)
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
    <div v-if="invalid" class="alert alert-danger" role="alert">
      Bitte die Eingaben prüfen: Limitwunsch und Limit müssen Zahlen ab 0 sein, „gültig bis" muss leer sein oder in
      der Zukunft liegen.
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
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" @click="save">abschicken</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
