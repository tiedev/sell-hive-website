<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api, backendUrl } from '../api'
import { errorDialog } from '../dialogs'
import { session } from '../session'
import type { SettingField, Settings, SettingsSaveResult } from '../types'

const loaded = ref(false)
const form = reactive({
  online: true,
  test_mode_until: '',
  registration_enabled: false,
  many_items_message: false,
  too_much_items_message: false,
  seller_limit_max_step: '',
  seller_limit_auto_accept: '',
  seller_limit_init_till: '',
  cashpoint_secret: '',
  seller_limit_secret: '',
})
const result = ref<SettingsSaveResult | null>(null)
const saving = ref(false)
const saved = ref(false)

const invalidTexts: Partial<Record<SettingField, string>> = {
  test_mode_until: 'Gültiges Datum oder leer.',
  seller_limit_max_step: 'Ganze Zahl von 1 bis 1000.',
  seller_limit_auto_accept: 'Ganze Zahl von 0 bis 1000.',
  seller_limit_init_till: 'Gültiges Datum oder leer.',
  cashpoint_secret: '8 bis 128 Zeichen: Buchstaben (ohne Umlaute), Ziffern und . _ ~ -',
  seller_limit_secret: '8 bis 128 Zeichen: Buchstaben (ohne Umlaute), Ziffern und . _ ~ -',
}

function fill(settings: Settings): void {
  form.online = settings.online
  form.test_mode_until = settings.test_mode_until ?? ''
  form.registration_enabled = settings.registration_enabled
  form.many_items_message = settings.many_items_message
  form.too_much_items_message = settings.too_much_items_message
  form.seller_limit_max_step = String(settings.seller_limit_max_step)
  form.seller_limit_auto_accept = String(settings.seller_limit_auto_accept)
  form.seller_limit_init_till = settings.seller_limit_init_till ?? ''
  form.cashpoint_secret = settings.cashpoint_secret
  form.seller_limit_secret = settings.seller_limit_secret
}

onMounted(async () => {
  try {
    fill(await api.settings())
    loaded.value = true
  } catch {
    errorDialog()
  }
})

/** a new random secret (40 hex digits, as the backend generates it); takes effect when saved */
function generateSecret(field: 'cashpoint_secret' | 'seller_limit_secret'): void {
  const bytes = crypto.getRandomValues(new Uint8Array(20))
  form[field] = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
}

/** absolute URL of an endpoint with the secret, as the cashpoint or the job calls it */
function secretUrl(path: string, secret: string): string {
  return new URL(backendUrl(path + encodeURIComponent(secret.trim())), window.location.href).href
}

function state(field: SettingField): string {
  return result.value?.[field] ? 'is-invalid' : ''
}

async function save(): Promise<void> {
  if (saving.value) {
    return
  }
  saving.value = true
  saved.value = false
  try {
    const answer = await api.saveSettings({
      online: form.online,
      test_mode_until: form.test_mode_until || null,
      registration_enabled: form.registration_enabled,
      many_items_message: form.many_items_message,
      too_much_items_message: form.too_much_items_message,
      seller_limit_max_step: form.seller_limit_max_step.trim(),
      seller_limit_auto_accept: form.seller_limit_auto_accept.trim(),
      seller_limit_init_till: form.seller_limit_init_till || null,
      cashpoint_secret: form.cashpoint_secret.trim(),
      seller_limit_secret: form.seller_limit_secret.trim(),
    })
    result.value = answer
    if (answer.valid && answer.settings) {
      fill(answer.settings)
      saved.value = true
      // the frontend settings of this session (start page, registration form, offline)
      session.config = await api.config()
    }
  } catch {
    errorDialog()
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <h1 class="mb-3">Einstellungen</h1>

  <form v-if="loaded" style="max-width: 48rem" novalidate @submit.prevent="save">
    <h2 class="h5 mb-3">Website</h2>

    <div class="mb-3 form-check form-switch">
      <input id="settingOnline" v-model="form.online" type="checkbox" role="switch" class="form-check-input">
      <label class="form-check-label" for="settingOnline">Website online</label>
      <div class="form-text">
        Offline zeigt die Website nur einen Hinweis. Die Administration kann sich weiterhin anmelden.
      </div>
    </div>

    <div class="mb-3 form-check form-switch">
      <input id="settingRegistration" v-model="form.registration_enabled" type="checkbox" role="switch"
             class="form-check-input">
      <label class="form-check-label" for="settingRegistration">Registrierung möglich</label>
    </div>

    <div class="mb-4">
      <label class="form-label" for="settingTestModeUntil">Testbetrieb bis voraussichtlich</label>
      <input id="settingTestModeUntil" v-model="form.test_mode_until" type="date" class="form-control"
             :class="state('test_mode_until')" style="max-width: 12rem">
      <div class="invalid-feedback">{{ invalidTexts.test_mode_until }}</div>
      <div class="form-text">
        Die Startseite weist bis einschließlich zu diesem Tag auf den Testbetrieb hin und nennt das Datum.
        Danach verschwindet der Hinweis von selbst. Leer: kein Testbetrieb.
      </div>
    </div>

    <h2 class="h5 mb-3">Hinweise auf der Startseite</h2>

    <div class="mb-2 form-check form-switch">
      <input id="settingManyItems" v-model="form.many_items_message" type="checkbox" role="switch"
             class="form-check-input">
      <label class="form-check-label" for="settingManyItems">
        Viele Anmeldungen: Kontingente nur noch in kleinen Schritten
      </label>
    </div>

    <div class="mb-4 form-check form-switch">
      <input id="settingTooMuchItems" v-model="form.too_much_items_message" type="checkbox" role="switch"
             class="form-check-input">
      <label class="form-check-label" for="settingTooMuchItems">Keine weitere Erhöhung der Kontingente</label>
    </div>

    <h2 class="h5 mb-3">Kontingent der Verkäufer</h2>

    <div class="mb-3">
      <label class="form-label" for="settingMaxStep">Maximales Wunschkontingent</label>
      <input id="settingMaxStep" v-model="form.seller_limit_max_step" type="text" inputmode="numeric"
             class="form-control" :class="state('seller_limit_max_step')" style="max-width: 10rem">
      <div class="invalid-feedback">{{ invalidTexts.seller_limit_max_step }}</div>
      <div class="form-text">
        So viele Spiele darf ein Verkäufer bei der Registrierung höchstens wünschen. Bei einer späteren Anfrage
        darf er höchstens so viele Spiele mehr wünschen, als er schon eingetragen hat.
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label" for="settingAutoAccept">Automatisch gewährtes Kontingent</label>
      <input id="settingAutoAccept" v-model="form.seller_limit_auto_accept" type="text" inputmode="numeric"
             class="form-control" :class="state('seller_limit_auto_accept')" style="max-width: 10rem">
      <div class="invalid-feedback">{{ invalidTexts.seller_limit_auto_accept }}</div>
      <div class="form-text">
        Ein Wunschkontingent bis zu diesem Wert wird bei der Registrierung sofort gewährt. Wünscht sich jemand mehr,
        erhält er zunächst diesen Wert, und die Anfrage geht per Mail an die Administration (0: jede Anfrage).
      </div>
    </div>

    <div class="mb-3">
      <label class="form-label" for="settingInitTill">Kontingent neuer Verkäufer gilt bis</label>
      <input id="settingInitTill" v-model="form.seller_limit_init_till" type="date" class="form-control"
             :class="state('seller_limit_init_till')" style="max-width: 12rem">
      <div class="invalid-feedback">{{ invalidTexts.seller_limit_init_till }}</div>
      <div class="form-text">
        Nach diesem Tag setzt der geplante Job das Kontingent auf die Zahl der eingetragenen Spiele zurück.
        Gilt für Verkäufer, die sich ab jetzt registrieren. Leer: kein Zurücksetzen.
      </div>
    </div>

    <h2 class="h5 mb-3">Zugangsschlüssel</h2>
    <p class="small text-muted">
      Die Kasse und der geplante Job melden sich mit diesen Schlüsseln an, sie stehen im Pfad der Adresse. Wer einen
      Schlüssel kennt, kann die Schnittstelle nutzen. Nach einer Änderung müssen Kasse bzw. Job angepasst werden.
    </p>

    <div class="mb-3">
      <label class="form-label" for="settingCashpointSecret">Schlüssel der Kasse</label>
      <div class="input-group">
        <input id="settingCashpointSecret" v-model="form.cashpoint_secret" type="text" class="form-control font-monospace"
               :class="state('cashpoint_secret')" autocomplete="off" spellcheck="false">
        <button type="button" class="btn btn-outline-secondary" @click="generateSecret('cashpoint_secret')">
          neu erzeugen
        </button>
        <div class="invalid-feedback">{{ invalidTexts.cashpoint_secret }}</div>
      </div>
      <div class="form-text text-break">
        z. B. {{ secretUrl('backend/cashpoint/export/items/', form.cashpoint_secret) }}
      </div>
    </div>

    <div class="mb-4">
      <label class="form-label" for="settingSellerLimitSecret">Schlüssel des Jobs „Kontingente zurücksetzen“</label>
      <div class="input-group">
        <input id="settingSellerLimitSecret" v-model="form.seller_limit_secret" type="text"
               class="form-control font-monospace" :class="state('seller_limit_secret')" autocomplete="off"
               spellcheck="false">
        <button type="button" class="btn btn-outline-secondary" @click="generateSecret('seller_limit_secret')">
          neu erzeugen
        </button>
        <div class="invalid-feedback">{{ invalidTexts.seller_limit_secret }}</div>
      </div>
      <div class="form-text text-break">
        DELETE {{ secretUrl('backend/seller/limit/', form.seller_limit_secret) }}
      </div>
    </div>

    <div class="d-flex align-items-center gap-3">
      <button type="submit" class="btn btn-primary" :disabled="saving">speichern</button>
      <span v-if="saved" class="text-success">Gespeichert.</span>
      <span v-else-if="result && !result.valid" class="text-danger">
        Rot markierte Felder sind ungültig, es wurde nichts gespeichert.
      </span>
    </div>
  </form>
</template>
