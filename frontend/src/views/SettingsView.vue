<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref } from 'vue'
import BaseModal from '../components/BaseModal.vue'
import CredentialInput from '../components/CredentialInput.vue'
import RichTextEditor from '../components/RichTextEditor.vue'
import SaveBar from '../components/SaveBar.vue'
import SecretInput from '../components/SecretInput.vue'
import { api } from '../api'
import { errorDialog, infoDialog } from '../dialogs'
import { session } from '../session'
import { centToEuroText, euroToCent, priceStepTitle, stepEuroText } from '../itemValidation'
import type { SettingField, Settings, SettingsSaveResult } from '../types'

const loaded = ref(false)
const form = reactive({
  online: true,
  registration_enabled: false,
  start_title: '',
  notice_error: false,
  notice_error_text: '',
  notice_warning: false,
  notice_warning_text: '',
  notice_success: false,
  notice_success_text: '',
  notice_info: false,
  notice_info_text: '',
  start_text: '',
  seller_limit_max_step: '',
  seller_limit_auto_accept: '',
  seller_limit_init_till: '',
  seller_limit_secret: '',
  sepa_debtor_name: '',
  sepa_debtor_iban: '',
  sepa_debtor_bic: '',
  sepa_remittance: '',
  settlement_organizer: '',
  settlement_title: '',
  settlement_notice: '',
  settlement_vat_percent: '',
  settlement_transfer_until: '',
  item_price_min: '', // euro as text, e.g. "1,00", empty: no limit
  item_price_max: '',
  sumup_api_key: '',
  sumup_merchant_code: '',
  sumup_affiliate_app_id: '',
  sumup_affiliate_key: '',
})
const result = ref<SettingsSaveResult | null>(null)
const saving = ref(false)
const saved = ref(false)
/** the form as loaded or saved last: the save button stands out as soon as the form differs */
const savedForm = ref('')
const dirty = computed(() => JSON.stringify(form) !== savedForm.value)

const invalidTexts: Partial<Record<SettingField, string>> = {
  start_title: '1 bis 150 Zeichen, ohne Zeilenumbruch.',
  notice_error_text: 'Höchstens 5.000 Zeichen (mit Formatierung).',
  notice_warning_text: 'Höchstens 5.000 Zeichen (mit Formatierung).',
  notice_success_text: 'Höchstens 5.000 Zeichen (mit Formatierung).',
  notice_info_text: 'Höchstens 5.000 Zeichen (mit Formatierung).',
  start_text: 'Höchstens 15.000 Zeichen (mit Formatierung).',
  seller_limit_max_step: 'Ganze Zahl von 1 bis 1000.',
  seller_limit_auto_accept: 'Ganze Zahl von 0 bis 1000.',
  seller_limit_init_till: 'Gültiges Datum oder leer.',
  seller_limit_secret: '8 bis 128 Zeichen: Buchstaben (ohne Umlaute), Ziffern und . _ ~ -',
  sepa_debtor_name: 'Höchstens 70 Zeichen.',
  sepa_debtor_iban: 'Gültige IBAN oder leer.',
  sepa_debtor_bic: '8 oder 11 Zeichen oder leer.',
  sepa_remittance: '1 bis 100 Zeichen.',
  settlement_organizer: 'Höchstens 150 Zeichen, ohne Zeilenumbruch.',
  settlement_title: 'Höchstens 150 Zeichen, ohne Zeilenumbruch.',
  settlement_notice: 'Höchstens 250 Zeichen, ohne Zeilenumbruch.',
  settlement_vat_percent: 'Ganze Zahl von 0 bis 100.',
  settlement_transfer_until: 'Gültiges Datum oder leer.',
  item_price_min: 'In Schritten von 50 Cent von 0,50 € bis 327,50 € oder leer.',
  item_price_max: 'In Schritten von 50 Cent von 0,50 € bis 327,50 €, nicht unter dem Mindestpreis, oder leer.',
  sumup_api_key: 'Höchstens 200 Zeichen, ohne Zeilenumbruch.',
  sumup_merchant_code: 'Höchstens 32 Zeichen, ohne Zeilenumbruch.',
  sumup_affiliate_app_id: 'Höchstens 200 Zeichen, ohne Zeilenumbruch.',
  sumup_affiliate_key: 'Höchstens 200 Zeichen, ohne Zeilenumbruch.',
}

/** notices on the start page below the title, in this order (switch and text in the editor) */
const notices = [
  { show: 'notice_error', text: 'notice_error_text', label: 'Fehler anzeigen', box: 'roter' },
  { show: 'notice_warning', text: 'notice_warning_text', label: 'Warnung anzeigen', box: 'gelber' },
  { show: 'notice_success', text: 'notice_success_text', label: 'Erfolg anzeigen', box: 'grüner' },
  { show: 'notice_info', text: 'notice_info_text', label: 'Info anzeigen', box: 'blauer' },
] as const

function fill(settings: Settings): void {
  form.online = settings.online
  form.registration_enabled = settings.registration_enabled
  form.start_title = settings.start_title
  form.notice_error = settings.notice_error
  form.notice_error_text = settings.notice_error_text
  form.notice_warning = settings.notice_warning
  form.notice_warning_text = settings.notice_warning_text
  form.notice_success = settings.notice_success
  form.notice_success_text = settings.notice_success_text
  form.notice_info = settings.notice_info
  form.notice_info_text = settings.notice_info_text
  form.start_text = settings.start_text
  form.seller_limit_max_step = String(settings.seller_limit_max_step)
  form.seller_limit_auto_accept = String(settings.seller_limit_auto_accept)
  form.seller_limit_init_till = settings.seller_limit_init_till ?? ''
  form.seller_limit_secret = settings.seller_limit_secret
  form.sepa_debtor_name = settings.sepa_debtor_name
  form.sepa_debtor_iban = settings.sepa_debtor_iban ?? ''
  form.sepa_debtor_bic = settings.sepa_debtor_bic ?? ''
  form.sepa_remittance = settings.sepa_remittance
  form.settlement_organizer = settings.settlement_organizer
  form.settlement_title = settings.settlement_title
  form.settlement_notice = settings.settlement_notice
  form.settlement_vat_percent = String(settings.settlement_vat_percent)
  form.settlement_transfer_until = settings.settlement_transfer_until ?? ''
  form.item_price_min = settings.item_price_min === null ? '' : centToEuroText(settings.item_price_min)
  form.item_price_max = settings.item_price_max === null ? '' : centToEuroText(settings.item_price_max)
  form.sumup_api_key = settings.sumup_api_key
  form.sumup_merchant_code = settings.sumup_merchant_code
  form.sumup_affiliate_app_id = settings.sumup_affiliate_app_id
  form.sumup_affiliate_key = settings.sumup_affiliate_key
  savedForm.value = JSON.stringify(form)
}

onMounted(async () => {
  try {
    fill(await api.settings())
    loaded.value = true
  } catch {
    errorDialog()
  }
})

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
      registration_enabled: form.registration_enabled,
      start_title: form.start_title.trim(),
      notice_error: form.notice_error,
      notice_error_text: form.notice_error_text,
      notice_warning: form.notice_warning,
      notice_warning_text: form.notice_warning_text,
      notice_success: form.notice_success,
      notice_success_text: form.notice_success_text,
      notice_info: form.notice_info,
      notice_info_text: form.notice_info_text,
      start_text: form.start_text,
      seller_limit_max_step: form.seller_limit_max_step.trim(),
      seller_limit_auto_accept: form.seller_limit_auto_accept.trim(),
      seller_limit_init_till: form.seller_limit_init_till || null,
      seller_limit_secret: form.seller_limit_secret.trim(),
      sepa_debtor_name: form.sepa_debtor_name.trim(),
      sepa_debtor_iban: form.sepa_debtor_iban.trim() || null,
      sepa_debtor_bic: form.sepa_debtor_bic.trim() || null,
      sepa_remittance: form.sepa_remittance.trim(),
      settlement_organizer: form.settlement_organizer.trim(),
      settlement_title: form.settlement_title.trim(),
      settlement_notice: form.settlement_notice.trim(),
      settlement_vat_percent: form.settlement_vat_percent.trim(),
      settlement_transfer_until: form.settlement_transfer_until || null,
      item_price_min: priceSetting(form.item_price_min),
      item_price_max: priceSetting(form.item_price_max),
      sumup_api_key: form.sumup_api_key.trim(),
      sumup_merchant_code: form.sumup_merchant_code.trim(),
      sumup_affiliate_app_id: form.sumup_affiliate_app_id.trim(),
      sumup_affiliate_key: form.sumup_affiliate_key.trim(),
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

/** price limit for the backend: empty -> null (no limit), euro text -> cent, no number -> the text (invalid there) */
function priceSetting(text: string): number | string | null {
  const value = text.trim()
  if (value === '') {
    return null
  }
  const cent = euroToCent(value)
  return Number.isNaN(cent) ? value : cent
}

// --- reset of the operational data: dialog with the confirmation word --------------------------------------------
// the word is only checked here; the backend only requires the admin session
const RESET_WORD = 'ZURÜCKSETZEN'
const resetOpen = ref(false)
const resetWord = ref('')
const resetting = ref(false)
const resetWordInput = ref<HTMLInputElement>()
const resetWordMatches = computed(() => resetWord.value.trim() === RESET_WORD)

async function askReset(): Promise<void> {
  resetWord.value = ''
  resetOpen.value = true
  await nextTick()
  resetWordInput.value?.focus()
}

function closeReset(): void {
  if (!resetting.value) {
    resetOpen.value = false
  }
}

async function reset(): Promise<void> {
  if (!resetWordMatches.value || resetting.value) {
    return
  }
  resetting.value = true
  try {
    const deleted = await api.resetData()
    resetOpen.value = false
    infoDialog('Daten zurückgesetzt', `Gelöscht: ${deleted.seller} Verkäufer, ${deleted.item} Spiele, `
      + `${deleted.item_sale} Verkäufe und ${deleted.sale_report} Meldungen der Kasse. `
      + 'Einstellungen und Gebühren sind unverändert.')
  } catch {
    resetOpen.value = false
    errorDialog()
  } finally {
    resetting.value = false
  }
}
</script>

<template>
  <h1 class="mb-3">Einstellungen</h1>

  <form v-if="loaded" class="d-flex flex-column flex-lg-row gap-3" novalidate @submit.prevent="save">
    <div class="flex-grow-1" style="max-width: 48rem">
      <h2 class="h5 mb-3">Website</h2>

      <div class="mb-3 form-check form-switch">
        <input id="settingOnline" v-model="form.online" type="checkbox" role="switch" class="form-check-input">
        <label class="form-check-label" for="settingOnline">Website online</label>
        <div class="form-text">
          Offline zeigt die Website nur einen Hinweis. Die Administration kann sich weiterhin anmelden.
        </div>
      </div>

      <div class="mb-4 form-check form-switch">
        <input id="settingRegistration" v-model="form.registration_enabled" type="checkbox" role="switch"
               class="form-check-input">
        <label class="form-check-label" for="settingRegistration">Registrierung möglich</label>
      </div>

      <h2 class="h5 mb-3">Startseite</h2>

      <div class="mb-3">
        <label class="form-label" for="settingStartTitle">Titel</label>
        <input id="settingStartTitle" v-model="form.start_title" type="text" class="form-control"
               :class="state('start_title')" maxlength="150">
        <div class="invalid-feedback">{{ invalidTexts.start_title }}</div>
      </div>

      <template v-for="notice in notices" :key="notice.show">
        <div class="mb-1 form-check form-switch">
          <input :id="notice.show" v-model="form[notice.show]" type="checkbox" role="switch" class="form-check-input">
          <label class="form-check-label" :for="notice.show">{{ notice.label }}</label>
        </div>
        <div class="mb-3">
          <RichTextEditor v-model="form[notice.text]" :label="`Text: ${notice.label}`"
                          :invalid="!!result?.[notice.text]" min-height="5rem" />
          <div class="invalid-feedback">{{ invalidTexts[notice.text] }}</div>
          <div class="form-text">Erscheint auf der Startseite als {{ notice.box }} Kasten unter dem Titel.</div>
        </div>
      </template>

      <div class="mb-4">
        <div class="form-label">Text</div>
        <RichTextEditor v-model="form.start_text" label="Text der Startseite" :invalid="!!result?.start_text"
                        min-height="16rem" />
        <div class="invalid-feedback">{{ invalidTexts.start_text }}</div>
        <div class="form-text">
          <code>{sofortfreigabe}</code> wird auf der Startseite durch das automatisch gewährte Kontingent ersetzt
          (Einstellung unten, zurzeit {{ form.seller_limit_auto_accept || '–' }}). Links öffnen sich in einem neuen Tab.
        </div>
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

      <h2 class="h5 mb-3">Preise der Spiele</h2>
      <p class="small text-muted">
        Optionaler Mindest- und Höchstpreis für die Eingabe der Verkäufer (in Schritten von 50 Cent). Leer: keine Grenze.
        Bereits erfasste Preise bleiben unverändert, bis das Spiel bearbeitet wird; dann muss der Preis passen.
      </p>
      <div class="row g-3 mb-4">
        <div class="col-sm-6 col-md-4">
          <label for="settingPriceMin" class="form-label">Mindestpreis</label>
          <div class="input-group has-validation">
            <input id="settingPriceMin" v-model="form.item_price_min" type="text" inputmode="decimal" maxlength="6"
                   class="form-control" :class="state('item_price_min')" placeholder="keine Grenze" :title="priceStepTitle"
                   @keydown.up.prevent="form.item_price_min = stepEuroText(form.item_price_min, 1, 50, 32750)"
                   @keydown.down.prevent="form.item_price_min = stepEuroText(form.item_price_min, -1, 50, 32750)">
            <span class="input-group-text">€</span>
            <div class="invalid-feedback">{{ invalidTexts.item_price_min }}</div>
          </div>
        </div>
        <div class="col-sm-6 col-md-4">
          <label for="settingPriceMax" class="form-label">Höchstpreis</label>
          <div class="input-group has-validation">
            <input id="settingPriceMax" v-model="form.item_price_max" type="text" inputmode="decimal" maxlength="6"
                   class="form-control" :class="state('item_price_max')" placeholder="keine Grenze" :title="priceStepTitle"
                   @keydown.up.prevent="form.item_price_max = stepEuroText(form.item_price_max, 1, 50, 32750)"
                   @keydown.down.prevent="form.item_price_max = stepEuroText(form.item_price_max, -1, 50, 32750)">
            <span class="input-group-text">€</span>
            <div class="invalid-feedback">{{ invalidTexts.item_price_max }}</div>
          </div>
        </div>
      </div>

      <h2 class="h5 mb-3">SEPA-Sammelüberweisung der Auszahlungen</h2>
      <p class="small text-muted">
        Konto des Veranstalters für den SEPA-Export auf der Seite „Verkaufslog“. Name und IBAN werden für den Export
        benötigt.
      </p>

      <div class="mb-3">
        <label class="form-label" for="settingSepaName">Kontoinhaber</label>
        <input id="settingSepaName" v-model="form.sepa_debtor_name" type="text" class="form-control"
               :class="state('sepa_debtor_name')" maxlength="70" autocomplete="off">
        <div class="invalid-feedback">{{ invalidTexts.sepa_debtor_name }}</div>
      </div>

      <div class="row g-3 mb-3">
        <div class="col-md-8">
          <label class="form-label" for="settingSepaIban">IBAN</label>
          <input id="settingSepaIban" v-model="form.sepa_debtor_iban" type="text" class="form-control font-monospace"
                 :class="state('sepa_debtor_iban')" autocomplete="off" spellcheck="false">
          <div class="invalid-feedback">{{ invalidTexts.sepa_debtor_iban }}</div>
        </div>
        <div class="col-md-4">
          <label class="form-label" for="settingSepaBic">BIC (optional)</label>
          <input id="settingSepaBic" v-model="form.sepa_debtor_bic" type="text" class="form-control font-monospace"
                 :class="state('sepa_debtor_bic')" autocomplete="off" spellcheck="false">
          <div class="invalid-feedback">{{ invalidTexts.sepa_debtor_bic }}</div>
        </div>
      </div>

      <div class="mb-4">
        <label class="form-label" for="settingSepaRemittance">Verwendungszweck</label>
        <input id="settingSepaRemittance" v-model="form.sepa_remittance" type="text" class="form-control"
               :class="state('sepa_remittance')" maxlength="100">
        <div class="invalid-feedback">{{ invalidTexts.sepa_remittance }}</div>
        <div class="form-text">
          Die Verkäufernummer wird angehängt, z. B. „{{ form.sepa_remittance.trim() }} Verkäufer-Nr. 13“. Umlaute werden
          in der Datei umgeschrieben (ä → ae).
        </div>
      </div>

      <h2 class="h5 mb-3">Abrechnung der Verkäufer (PDF)</h2>
      <p class="small text-muted">
        Texte der Abrechnungen, die auf den Seiten „Verkaufslog“ (alle Verkäufer) und „Verkäufer“ (ein Verkäufer) als PDF
        erzeugt werden. Leere Felder werden weggelassen.
      </p>

      <div class="mb-3">
        <label for="settingSettlementOrganizer" class="form-label">Veranstalter mit Anschrift</label>
        <input id="settingSettlementOrganizer" v-model="form.settlement_organizer" type="text" class="form-control"
               :class="state('settlement_organizer')" maxlength="150">
        <div class="invalid-feedback">{{ invalidTexts.settlement_organizer }}</div>
      </div>

      <div class="mb-3">
        <label for="settingSettlementTitle" class="form-label">Titel</label>
        <input id="settingSettlementTitle" v-model="form.settlement_title" type="text" class="form-control"
               :class="state('settlement_title')" maxlength="150">
        <div class="invalid-feedback">{{ invalidTexts.settlement_title }}</div>
        <div class="form-text">Darunter folgen Verkäufernummer, Name und Datum.</div>
      </div>

      <div class="mb-3">
        <label for="settingSettlementNotice" class="form-label">Hinweis unter den Spielen</label>
        <input id="settingSettlementNotice" v-model="form.settlement_notice" type="text" class="form-control"
               :class="state('settlement_notice')" maxlength="250">
        <div class="invalid-feedback">{{ invalidTexts.settlement_notice }}</div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-sm-5 col-md-4">
          <label for="settingSettlementVat" class="form-label">MwSt.-Satz (%)</label>
          <input id="settingSettlementVat" v-model="form.settlement_vat_percent" type="text" inputmode="numeric"
                 class="form-control" :class="state('settlement_vat_percent')">
          <div class="invalid-feedback">{{ invalidTexts.settlement_vat_percent }}</div>
          <div class="form-text">
            In den Gebühren enthalten: „(inkl. {{ form.settlement_vat_percent.trim() || '…' }} % MwSt.)“, eigene Spalte in der Übersicht; 0: ohne.
          </div>
        </div>
        <div class="col-sm-7 col-md-5">
          <label for="settingSettlementTransferUntil" class="form-label">Überweisung bis</label>
          <input id="settingSettlementTransferUntil" v-model="form.settlement_transfer_until" type="date"
                 class="form-control" :class="state('settlement_transfer_until')">
          <div class="invalid-feedback">{{ invalidTexts.settlement_transfer_until }}</div>
          <div class="form-text">„Wir überweisen den Betrag bis … auf Ihr Konto“; leer: ohne Datum.</div>
        </div>
      </div>

      <h2 class="h5 mb-3">Kartenzahlung mit SumUp (optional)</h2>
      <p class="small text-muted">
        Zugang zum SumUp-Konto für Kartenzahlungen an den Kassen mit einem SumUp Solo. Sind alle vier Felder ausgefüllt,
        können auf der Seite <RouterLink to="/cashpoints">„Kassen“</RouterLink> Terminals gekoppelt und den Kassen
        zugeordnet werden. API-Key und Affiliate-Key (mit App-ID) werden im SumUp-Entwicklerportal erzeugt. Leer: keine
        Kartenzahlungen.
      </p>

      <div class="row g-3 mb-3">
        <div class="col-md-8">
          <CredentialInput id="settingSumUpApiKey" v-model="form.sumup_api_key" label="API-Key"
                           :invalid="!!result?.sumup_api_key" :invalid-text="invalidTexts.sumup_api_key ?? ''" />
        </div>
        <div class="col-md-4">
          <label class="form-label" for="settingSumUpMerchant">Merchant-Code</label>
          <input id="settingSumUpMerchant" v-model="form.sumup_merchant_code" type="text"
                 class="form-control font-monospace" :class="state('sumup_merchant_code')" maxlength="32"
                 autocomplete="off" spellcheck="false" placeholder="z. B. M1234567">
          <div class="invalid-feedback">{{ invalidTexts.sumup_merchant_code }}</div>
        </div>
      </div>

      <div class="row g-3 mb-4">
        <div class="col-md-5">
          <label class="form-label" for="settingSumUpAppId">App-ID des Affiliate-Keys</label>
          <input id="settingSumUpAppId" v-model="form.sumup_affiliate_app_id" type="text"
                 class="form-control font-monospace" :class="state('sumup_affiliate_app_id')" maxlength="200"
                 autocomplete="off" spellcheck="false">
          <div class="invalid-feedback">{{ invalidTexts.sumup_affiliate_app_id }}</div>
        </div>
        <div class="col-md-7">
          <CredentialInput id="settingSumUpAffiliateKey" v-model="form.sumup_affiliate_key" label="Affiliate-Key"
                           :invalid="!!result?.sumup_affiliate_key"
                           :invalid-text="invalidTexts.sumup_affiliate_key ?? ''" />
        </div>
      </div>

      <h2 class="h5 mb-3">Zugangsschlüssel</h2>
      <p class="small text-muted">
        Der geplante Job meldet sich mit diesem Schlüssel an (HTTP-Header <code>X-Job-Secret</code>). Wer den Schlüssel kennt, kann
        die Schnittstelle nutzen. Nach einer Änderung muss der Job angepasst werden. Die Kassen haben eigene Schlüssel
        (Seite <RouterLink to="/cashpoints">„Kassen“</RouterLink>).
      </p>

      <div class="mb-4">
        <SecretInput id="settingSellerLimitSecret" v-model="form.seller_limit_secret"
                     label="Schlüssel des Jobs „Kontingente zurücksetzen“" :invalid="!!result?.seller_limit_secret"
                     :invalid-text="invalidTexts.seller_limit_secret ?? ''" url-path="backend/seller/limit"
                     url-prefix="DELETE" header="X-Job-Secret" />
      </div>
    </div>

    <SaveBar :dirty="dirty" :saving="saving" :saved="saved" :invalid="!!result && !result.valid" />
  </form>

  <section v-if="loaded" class="mt-5 border border-danger rounded p-3" style="max-width: 48rem">
    <h2 class="h5 text-danger mb-2">Daten zurücksetzen</h2>
    <p class="small mb-3">
      Löscht alle Verkäufer mit ihren Druckeinstellungen und PDFs, alle Spiele, alle Verkäufe und das Verkaufslog,
      z. B. nach dem Testbetrieb vor der echten Erfassung. Die Einstellungen auf dieser Seite und die Gebühren bleiben
      erhalten. Das Löschen kann nicht rückgängig gemacht werden.
    </p>
    <button type="button" class="btn btn-outline-danger" @click="askReset">Daten zurücksetzen …</button>
  </section>

  <BaseModal v-if="resetOpen" title="Daten zurücksetzen" @close="closeReset" @enter="reset">
    <p>
      Wirklich <b>alle Verkäufer, Spiele und Verkäufe</b> unwiderruflich löschen? Einstellungen und Gebühren bleiben
      erhalten. Zur Bestätigung bitte <b>{{ RESET_WORD }}</b> eintippen.
    </p>
    <label class="form-label" for="resetWord">Prüfwort</label>
    <input id="resetWord" ref="resetWordInput" v-model="resetWord" type="text" class="form-control"
           autocomplete="off" spellcheck="false" :disabled="resetting">
    <template #footer>
      <button type="button" class="btn btn-danger" :disabled="!resetWordMatches || resetting" @click="reset">
        endgültig löschen
      </button>
      <button type="button" class="btn btn-secondary" :disabled="resetting" @click="closeReset">abbrechen (ESC)</button>
    </template>
  </BaseModal>
</template>
