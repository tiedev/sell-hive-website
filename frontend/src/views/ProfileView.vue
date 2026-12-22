<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from '../components/AppIcon.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatIban, splitHouseNumber } from '../profileFormat'
import { session } from '../session'
import type { SellerProfile, SellerProfileField, SellerProfileInput, SellerProfileSaveResult } from '../types'

const profile = ref<SellerProfile | null>(null)
const form = reactive<Record<SellerProfileField, string>>({
  first_name: '', last_name: '', street: '', house_number: '', zip: '', city: '', iban: '', account_holder: '',
})
const result = ref<SellerProfileSaveResult | null>(null)
const saving = ref(false)
const saved = ref(false)
/** the form as loaded or saved last: the save button stands out as soon as the form differs */
const savedForm = ref('')
const dirty = computed(() => JSON.stringify(form) !== savedForm.value)

const invalidTexts: Record<SellerProfileField, string> = {
  first_name: 'Nur Buchstaben (auch mit Akzent), Leerzeichen, Bindestrich und Apostroph, max. 64 Zeichen.',
  last_name: 'Nur Buchstaben (auch mit Akzent), Leerzeichen, Bindestrich und Apostroph, max. 64 Zeichen.',
  street: 'Nur Buchstaben (auch mit Akzent), Zahlen, Leerzeichen und . - \' /, max. 128 Zeichen.',
  house_number: 'Nur Buchstaben, Zahlen, Leerzeichen und - /, max. 16 Zeichen.',
  zip: '3 bis 10 Zeichen: Ziffern, Buchstaben, Leerzeichen und Bindestrich.',
  city: 'Nur Buchstaben (auch mit Akzent), Leerzeichen und . - \' ( ) /, max. 64 Zeichen.',
  iban: 'Die IBAN ist nicht gültig (bitte Tippfehler prüfen).',
  account_holder: 'Nur Buchstaben (auch mit Akzent), Leerzeichen und . - & \', max. 70 Zeichen.',
}

/**
 * A street line filled by the browser contains the house number: it moves to the empty house number field. Only on
 * leaving the street field, so that typing "Straße des 17. Juni" is not split halfway.
 */
function moveHouseNumber(): void {
  const split = form.house_number.trim() === '' ? splitHouseNumber(form.street) : null
  if (split) {
    [form.street, form.house_number] = split
  }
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
  form.account_holder = loaded.account_holder ?? ''
  savedForm.value = JSON.stringify(form)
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
  <h1 class="mb-3">Daten</h1>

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

    <!-- the boxes on the left, the save button on the right (narrow screens: below), always at the bottom of the screen -->
    <form class="profile-form d-flex flex-column flex-lg-row gap-3" novalidate @submit.prevent="save">
      <div class="d-flex flex-column gap-3 flex-grow-1" style="max-width: 48rem">
        <!-- boxes like on the page "Etiketten" -->
        <fieldset class="card">
          <legend class="card-header h4 mb-0">Kontaktdaten</legend>
          <div class="card-body"><div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="profileMail">E-Mail-Adresse</label>
              <input id="profileMail" :value="profile.mail" type="email" class="form-control" name="email"
                     autocomplete="section-seller email" readonly disabled>
              <div class="form-text">Die E-Mail-Adresse ist dein Login und kann nicht geändert werden.</div>
            </div>
          </div></div>
        </fieldset>

        <fieldset class="card">
          <legend class="card-header h4 mb-0">Anschrift</legend>
          <div class="card-body"><div class="row g-3">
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
                     :disabled="profile.locked" @change="moveHouseNumber">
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
          </div></div>
        </fieldset>

        <fieldset class="card">
          <legend class="card-header h4 mb-0">Bankverbindung</legend>
          <div class="card-body"><div class="row g-3">
            <div class="col-12">
              <label class="form-label" for="profileIban">IBAN</label>
              <input id="profileIban" v-model="form.iban" type="text" class="form-control font-monospace"
                     :class="state('iban')" maxlength="42" name="iban"
                     placeholder="DE00 0000 0000 0000 0000 00" spellcheck="false"
                     :disabled="profile.locked">
              <div class="invalid-feedback">{{ invalidTexts.iban }}</div>
              <div class="form-text">Auf dieses Konto wird dein Verkaufserlös überwiesen.</div>
            </div>
            <div class="col-12">
              <label class="form-label" for="profileAccountHolder">
                Kontoinhaber <span class="text-body-secondary">(falls abweichend)</span>
              </label>
              <!-- no autocomplete: the browser would fill in the own name -->
              <input id="profileAccountHolder" v-model="form.account_holder" type="text" class="form-control"
                     :class="state('account_holder')" maxlength="70" name="account_holder" autocomplete="off"
                     :placeholder="[form.first_name, form.last_name].join(' ').trim()" :disabled="profile.locked">
              <div class="invalid-feedback">{{ invalidTexts.account_holder }}</div>
              <div class="form-text">Nur ausfüllen, wenn das Konto nicht auf deinen Namen läuft.</div>
            </div>
          </div></div>
        </fieldset>
      </div>

      <div v-if="!profile.locked" class="save-bar d-flex align-items-center gap-2">
        <span v-if="saved && !dirty" class="small text-success">Gespeichert.</span>
        <span v-else-if="result && !result.valid" class="small text-danger">
          Rot markierte Felder sind ungültig, es wurde nichts gespeichert.
        </span>
        <span v-else-if="dirty" class="small text-body-secondary">Ungespeicherte Änderungen</span>
        <!-- grey until something is changed -->
        <button type="submit" class="btn d-inline-flex align-items-center justify-content-center gap-2 text-nowrap"
                :class="dirty ? 'btn-primary shadow' : 'btn-secondary'" :disabled="!dirty || saving">
          <AppIcon name="save" :size="18" />
          speichern
        </button>
      </div>
    </form>
  </template>
</template>

<style scoped>
/* sticky: stays at the bottom of the screen while the form reaches below it, rests below the last box otherwise;
   narrow screens: a bar over the full width with the button on the left, wide screens: right of the boxes */
.save-bar {
  position: sticky;
  bottom: 0;
  z-index: 2;
  flex-direction: row-reverse;
  justify-content: flex-end;
  padding: 0.75rem 0;
  border-top: 1px solid var(--bs-border-color);
  background-color: var(--bs-body-bg);
}

@media (min-width: 992px) {
  .save-bar {
    bottom: 1rem;
    flex-direction: column;
    align-items: stretch !important;
    align-self: flex-end;
    width: 12rem;
    padding: 0;
    border-top: 0;
    background-color: transparent;
  }
}
</style>
