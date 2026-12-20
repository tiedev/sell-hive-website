<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import { api } from '../api'
import { changeRefusedDialog, errorDialog, isChangeRefused } from '../dialogs'
import {
  centToEuroText, euroToCent, isPriceInRange, itemPriceRange, priceInvalidText, priceRangeText, priceStepTitle,
  stepItemPrice,
} from '../itemValidation'
import { session } from '../session'
import type { Item, ItemSaveResult } from '../types'

/** itemId: edit this item, without: add a new item */
const props = defineProps<{ itemId?: number }>()
const emit = defineEmits<{ close: []; saved: [item: Item]; changeRefused: [] }>()

const isNew = props.itemId === undefined

const form = reactive({
  name: '',
  publisher: '',
  price: '', // euro as text, e.g. "12,50"
  boxed_as_new: false,
  donation: false,
  multi_sale: false,
})
const result = ref<ItemSaveResult | null>(null)
const saving = ref(false)

const invalidText = 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.'

/** limits of the price from the settings of the admin */
const priceRange = computed(() => itemPriceRange(session.config.itemPriceMin, session.config.itemPriceMax))
/** the saved price is outside the limits (set later): it has to be adjusted to save the item */
const savedPriceOutOfRange = ref(false)

onMounted(async () => {
  if (props.itemId === undefined) {
    return
  }
  try {
    const item = await api.item(props.itemId)
    form.name = item.name
    form.publisher = item.publisher ?? ''
    form.price = centToEuroText(item.price)
    savedPriceOutOfRange.value = !isPriceInRange(item.price, priceRange.value)
    form.boxed_as_new = item.boxed_as_new
    form.donation = item.donation
    form.multi_sale = item.multi_sale
  } catch {
    emit('close')
    errorDialog()
  }
})

function state(field: keyof ItemSaveResult): string {
  if (!result.value) {
    return ''
  }
  return result.value[field] ? 'is-invalid' : 'is-valid'
}

async function save(): Promise<void> {
  if (saving.value) {
    return
  }
  saving.value = true
  const input = {
    name: form.name,
    publisher: form.publisher,
    price: euroToCent(form.price),
    boxed_as_new: form.boxed_as_new,
    // only if enabled for the seller, otherwise the backend refuses true
    ...(session.permissions.donation ? { donation: form.donation } : {}),
    ...(session.permissions.multiSale ? { multi_sale: form.multi_sale } : {}),
  }
  try {
    const answer = props.itemId === undefined
      ? await api.createItem(input)
      : await api.editItem(props.itemId, input)
    if (answer.valid && answer.item) {
      emit('saved', answer.item)
    } else {
      result.value = answer
    }
  } catch (error) {
    emit('close')
    if (isChangeRefused(error)) {
      changeRefusedDialog()
      emit('changeRefused')
    } else {
      errorDialog()
    }
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <BaseModal :title="isNew ? 'Spiel hinzufügen' : 'Spiel bearbeiten'" @close="emit('close')" @enter="save">
    <div v-if="result?.limit" class="alert alert-danger" role="alert">
      Du hast leider dein Limit an Spielen erreicht.
    </div>
    <div class="mb-3">
      <label class="form-label" for="itemName">Spielename</label>
      <input id="itemName" v-model="form.name" type="text" class="form-control" :class="state('name')"
             placeholder="gültige Zeichen (A-Za-z0-9 /_+&.-), max. 30 Zeichen" maxlength="30">
      <div class="invalid-feedback">{{ invalidText }}</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="itemPublisher">Verlag oder Autor</label>
      <input id="itemPublisher" v-model="form.publisher" type="text" class="form-control" :class="state('publisher')"
             placeholder="gültige Zeichen (A-Za-z0-9 /_+&.-), max. 20 Zeichen" maxlength="20">
      <div class="invalid-feedback">{{ invalidText }}</div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="itemPrice">Preis</label>
      <div class="input-group has-validation">
        <input id="itemPrice" v-model="form.price" type="text" inputmode="decimal" maxlength="6"
               class="form-control" :class="state('price')"
               :placeholder="`z. B. 12,50 (${priceRangeText(priceRange)})`" :title="priceStepTitle"
               @keydown.up.prevent="form.price = stepItemPrice(form.price, 1, priceRange)"
               @keydown.down.prevent="form.price = stepItemPrice(form.price, -1, priceRange)">
        <span class="input-group-text">€</span>
        <div class="invalid-feedback">{{ priceInvalidText(priceRange) }}</div>
      </div>
      <div v-if="savedPriceOutOfRange && !result" class="form-text text-warning-emphasis">
        Der gespeicherte Preis liegt außerhalb der aktuellen Preisgrenzen ({{ priceRangeText(priceRange) }}). Bitte
        anpassen, um das Spiel zu speichern.
      </div>
    </div>
    <div class="mb-3">
      <label class="form-label" for="itemBoxedAsNew">Ist das Spiel Originalverpackt (OVP)?</label>
      <select id="itemBoxedAsNew" v-model="form.boxed_as_new" class="form-select">
        <option :value="false">Nein, das Spiel ist nicht mehr eingeschweißt.</option>
        <option :value="true">Ja, das Spiel ist noch eingeschweißt.</option>
      </select>
    </div>
    <div v-if="session.permissions.donation" class="form-check mb-2">
      <input id="itemDonation" v-model="form.donation" type="checkbox" class="form-check-input"
             :class="state('donation')">
      <label class="form-check-label" for="itemDonation">Spenden annehmen</label>
      <div class="form-text">Die Kasse kann beim Verkauf einen beliebigen Betrag zusätzlich zum Preis annehmen.</div>
    </div>
    <div v-if="session.permissions.multiSale" class="form-check mb-2">
      <input id="itemMultiSale" v-model="form.multi_sale" type="checkbox" class="form-check-input"
             :class="state('multi_sale')">
      <label class="form-check-label" for="itemMultiSale">Mehrfach verkaufen</label>
      <div class="form-text">Das Spiel kann mehrfach verkauft werden, jeder Verkauf an der Kasse zählt einzeln.</div>
    </div>
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" :disabled="saving" @click="save">
        {{ isNew ? 'hinzufügen' : 'übernehmen' }}
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
