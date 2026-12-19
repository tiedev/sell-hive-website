<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { session } from '../session'
import type { SettingField, Settings, SettingsSaveResult } from '../types'

const loaded = ref(false)
const form = reactive({ seller_limit_max_step: '', seller_limit_auto_accept: '', seller_limit_init_till: '' })
const result = ref<SettingsSaveResult | null>(null)
const saving = ref(false)
const saved = ref(false)

const invalidTexts: Record<SettingField, string> = {
  seller_limit_max_step: 'Ganze Zahl von 1 bis 1000.',
  seller_limit_auto_accept: 'Ganze Zahl von 0 bis 1000.',
  seller_limit_init_till: 'Gültiges Datum oder leer.',
}

function fill(settings: Settings): void {
  form.seller_limit_max_step = String(settings.seller_limit_max_step)
  form.seller_limit_auto_accept = String(settings.seller_limit_auto_accept)
  form.seller_limit_init_till = settings.seller_limit_init_till ?? ''
  // the registration form shows the maximum
  session.config.sellerLimitMaxStep = settings.seller_limit_max_step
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
      seller_limit_max_step: form.seller_limit_max_step.trim(),
      seller_limit_auto_accept: form.seller_limit_auto_accept.trim(),
      seller_limit_init_till: form.seller_limit_init_till || null,
    })
    result.value = answer
    if (answer.valid && answer.settings) {
      fill(answer.settings)
      saved.value = true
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

    <div class="d-flex align-items-center gap-3">
      <button type="submit" class="btn btn-primary" :disabled="saving">speichern</button>
      <span v-if="saved" class="text-success">Gespeichert.</span>
      <span v-else-if="result && !result.valid" class="text-danger">
        Rot markierte Felder sind ungültig, es wurde nichts gespeichert.
      </span>
    </div>
  </form>
</template>
