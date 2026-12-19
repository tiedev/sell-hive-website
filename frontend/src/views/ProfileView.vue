<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { session } from '../session'
import type { SellerProfile, SellerProfileField, SellerProfileInput, SellerProfileSaveResult } from '../types'

const profile = ref<SellerProfile | null>(null)
const form = reactive<Record<SellerProfileField, string>>({
  first_name: '', last_name: '', street: '', house_number: '', zip: '', city: '', iban: '',
})
const result = ref<SellerProfileSaveResult | null>(null)
const saving = ref(false)
const saved = ref(false)

const invalidTexts: Record<SellerProfileField, string> = {
  first_name: 'Nur Buchstaben (auch mit Akzent), Leerzeichen, Bindestrich und Apostroph, max. 64 Zeichen.',
  last_name: 'Nur Buchstaben (auch mit Akzent), Leerzeichen, Bindestrich und Apostroph, max. 64 Zeichen.',
  street: 'Nur Buchstaben (auch mit Akzent), Zahlen, Leerzeichen und . - \' /, max. 128 Zeichen.',
  house_number: 'Nur Buchstaben, Zahlen, Leerzeichen und - /, max. 16 Zeichen.',
  zip: '3 bis 10 Zeichen: Ziffern, Buchstaben, Leerzeichen und Bindestrich.',
  city: 'Nur Buchstaben (auch mit Akzent), Leerzeichen und . - \' ( ) /, max. 64 Zeichen.',
  iban: 'Die IBAN ist nicht gültig (bitte Tippfehler prüfen).',
}

/**
 * Browsers store street and house number as one line (autocomplete "address-line1") and fill it into the street
 * field: if the house number is still empty, a trailing number (e.g. "12a", "12 a", "12-14", "7/1") moves there.
 * Only on leaving the field, so that typing "Straße des 17. Juni" is not split halfway.
 */
function splitHouseNumber(): void {
  if (form.house_number.trim() !== '') {
    return
  }
  const match = form.street.trim().match(/^(.*\p{L}.*?)\s+(\d+(?:\s?[a-zA-Z])?(?:\s?[-\/]\s?\d+(?:\s?[a-zA-Z])?)?)$/u)
  if (match) {
    form.street = match[1]
    form.house_number = match[2]
  }
}

/** IBAN in groups of four, as printed on bank cards */
function formatIban(iban: string | null): string {
  return (iban ?? '').replace(/(.{4})/g, '$1 ').trim()
}

function fill(loaded: SellerProfile): void {
  profile.value = loaded
  form.first_name = loaded.first_name ?? ''
  form.last_name = loaded.last_name ?? ''
  form.street = loaded.street ?? ''
  form.house_number = loaded.house_number ?? ''
  form.zip = loaded.zip ?? ''
  form.city = loaded.city ?? ''
  form.iban = formatIban(loaded.iban)
  session.profileComplete = loaded.complete
}

onMounted(async () => {
  try {
    fill(await api.profile())
  } catch {
    errorDialog()
  }
})

function state(field: SellerProfileField): string {
  if (!result.value) {
    return ''
  }
  return result.value[field] ? 'is-invalid' : ''
}

async function save(): Promise<void> {
  if (saving.value || profile.value?.locked) {
    return
  }
  saving.value = true
  saved.value = false
  const input = Object.fromEntries(
    Object.entries(form).map(([field, value]) => [field, value.trim() || null]),
  ) as SellerProfileInput
  try {
    const answer = await api.saveProfile(input)
    result.value = answer
    if (answer.valid && answer.profile) {
      fill(answer.profile)
      saved.value = true
    }
  } catch {
    // 409: an item was handed over in the meantime
    errorDialog()
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <h1 class="mb-3">Meine Daten</h1>

  <template v-if="profile">
    <div v-if="profile.locked" class="alert alert-secondary" role="alert">
      Du hast bereits Spiele abgegeben, deine Angaben können deshalb nicht mehr geändert werden. Falls etwas nicht
      stimmt, wende dich bitte an die Organisation.
    </div>
    <div v-else-if="!profile.complete" class="alert alert-info" role="alert">
      Bitte vervollständige deine Angaben: wir brauchen sie für die Auszahlung des Verkaufserlöses. Du kannst sie
      ändern, bis du das erste Spiel abgegeben hast.
    </div>
    <p v-else class="text-body-secondary">
      Du kannst deine Angaben ändern, bis du das erste Spiel abgegeben hast.
    </p>

    <form class="row g-3" style="max-width: 48rem" novalidate @submit.prevent="save">
      <div class="col-12">
        <label class="form-label" for="profileMail">E-Mail-Adresse</label>
        <input id="profileMail" :value="profile.mail" type="email" class="form-control" name="email"
               autocomplete="section-seller email" readonly disabled>
        <div class="form-text">Die E-Mail-Adresse ist dein Login und kann nicht geändert werden.</div>
      </div>

      <div class="col-md-6">
        <label class="form-label" for="profileFirstName">Vorname</label>
        <input id="profileFirstName" v-model="form.first_name" type="text" class="form-control"
               :class="state('first_name')" maxlength="64" name="given-name"
               autocomplete="section-seller given-name" :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.first_name }}</div>
      </div>
      <div class="col-md-6">
        <label class="form-label" for="profileLastName">Name</label>
        <input id="profileLastName" v-model="form.last_name" type="text" class="form-control"
               :class="state('last_name')" maxlength="64" name="family-name"
               autocomplete="section-seller family-name" :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.last_name }}</div>
      </div>

      <div class="col-md-9">
        <label class="form-label" for="profileStreet">Straße</label>
        <input id="profileStreet" v-model="form.street" type="text" class="form-control" :class="state('street')"
               maxlength="128" name="address-line1" autocomplete="section-seller address-line1"
               :disabled="profile.locked" @change="splitHouseNumber">
        <div class="invalid-feedback">{{ invalidTexts.street }}</div>
      </div>
      <div class="col-md-3">
        <label class="form-label" for="profileHouseNumber">Hausnummer</label>
        <input id="profileHouseNumber" v-model="form.house_number" type="text" class="form-control"
               :class="state('house_number')" maxlength="16" name="house-number" autocomplete="off"
               :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.house_number }}</div>
      </div>

      <div class="col-md-3">
        <label class="form-label" for="profileZip">Postleitzahl</label>
        <input id="profileZip" v-model="form.zip" type="text" class="form-control" :class="state('zip')"
               maxlength="10" name="postal-code" autocomplete="section-seller postal-code"
               :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.zip }}</div>
      </div>
      <div class="col-md-9">
        <label class="form-label" for="profileCity">Ort</label>
        <input id="profileCity" v-model="form.city" type="text" class="form-control" :class="state('city')"
               maxlength="64" name="address-level2" autocomplete="section-seller address-level2"
               :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.city }}</div>
      </div>

      <div class="col-12">
        <label class="form-label" for="profileIban">IBAN</label>
        <input id="profileIban" v-model="form.iban" type="text" class="form-control font-monospace"
               :class="state('iban')" maxlength="42" name="iban"
               placeholder="DE00 0000 0000 0000 0000 00" spellcheck="false"
               :disabled="profile.locked">
        <div class="invalid-feedback">{{ invalidTexts.iban }}</div>
        <div class="form-text">Auf dieses Konto wird dein Verkaufserlös überwiesen.</div>
      </div>

      <div v-if="!profile.locked" class="col-12 d-flex align-items-center gap-3">
        <button type="submit" class="btn btn-primary" :disabled="saving">speichern</button>
        <span v-if="saved" class="text-success">Gespeichert.</span>
        <span v-else-if="result && !result.valid" class="text-danger">
          Rot markierte Felder sind ungültig, es wurde nichts gespeichert.
        </span>
      </div>
    </form>
  </template>
</template>
