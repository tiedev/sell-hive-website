<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import LabelSheetPreview from './LabelSheetPreview.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { labelLayout, numericSettings } from '../labelLayout'
import { openPdf } from '../pdf'
import type { PrintSettings, PrintSettingsResult } from '../types'

const emit = defineEmits<{ close: [] }>()

interface Field {
  key: keyof PrintSettings
  label: string
  min: number
  max: number
}

// limits as validated by the backend (PdfController::setLabelSettings)
const fields: Field[] = [
  { key: 'page_init_x', label: 'Waagerechter Abstand zur Seite', min: 1, max: 25 },
  { key: 'page_init_y', label: 'Senkrechter Abstand zur Seite', min: 1, max: 25 },
  { key: 'label_space_x', label: 'Waagerechter Abstand der Etiketten', min: 0, max: 5 },
  { key: 'label_space_y', label: 'Senkrechter Abstand der Etiketten', min: 0, max: 5 },
  { key: 'label_height', label: 'Höhe der Etiketten', min: 28, max: 30 },
  { key: 'label_width', label: 'Breite der Etiketten', min: 63, max: 64 },
]

const settings = reactive<PrintSettings>({
  page_init_x: 0, page_init_y: 0, label_space_x: 0, label_space_y: 0, label_width: 0, label_height: 0,
})
/** defaults of the backend (button "zurücksetzen") */
const defaults = ref<PrintSettings | null>(null)
const loaded = ref(false)
const result = ref<PrintSettingsResult | null>(null)
/** field whose value is highlighted in the sheet */
const focused = ref<keyof PrintSettings | null>(null)

/** the values as numbers for the sheet (an empty field counts as 0) */
const preview = computed(() => numericSettings(settings))
const overflow = computed(() => labelLayout(preview.value).overflow)
const isDefault = computed(() => !!defaults.value
  && fields.every((field) => preview.value[field.key] === defaults.value![field.key]))

onMounted(async () => {
  try {
    const [current, defaultSettings] = await Promise.all([api.printSettings(), api.printSettingsDefault()])
    Object.assign(settings, numericSettings(current))
    defaults.value = numericSettings(defaultSettings)
    loaded.value = true
  } catch {
    emit('close')
    errorDialog()
  }
})

function state(key: keyof PrintSettings): string {
  if (!result.value) {
    return ''
  }
  return result.value[key] ? 'is-invalid' : 'is-valid'
}

/** default values into the form; saved only with "speichern" */
function reset(): void {
  if (defaults.value) {
    Object.assign(settings, defaults.value)
    result.value = null
  }
}

/** test frame with the values in the form: they are saved first (the PDF uses the saved values), the dialog stays */
async function testFrame(): Promise<void> {
  try {
    const answer = await api.savePrintSettings({ ...settings })
    result.value = answer.valid ? null : answer
    if (answer.valid) {
      openPdf((await api.testPdf()).path)
    }
  } catch {
    emit('close')
    errorDialog()
  }
}

async function save(): Promise<void> {
  try {
    const answer = await api.savePrintSettings({ ...settings })
    if (answer.valid) {
      emit('close')
    } else {
      result.value = answer
    }
  } catch {
    emit('close')
    errorDialog()
  }
}
</script>

<template>
  <BaseModal title="Ausrichtung anpassen" size="lg" @close="emit('close')" @enter="save">
    <div class="row g-4">
      <div class="col-md-7">
        <div v-for="field in fields" :key="field.key" class="mb-3">
          <label class="form-label" :for="field.key">{{ field.label }}</label>
          <div class="input-group has-validation">
            <input :id="field.key" v-model.number="settings[field.key]" type="number" step="0.1"
                   :min="field.min" :max="field.max" class="form-control" :class="state(field.key)"
                   :placeholder="`Wert zwischen ${field.min} mm und ${field.max} mm`"
                   @focus="focused = field.key" @blur="focused = null">
            <span class="input-group-text">mm</span>
            <div class="invalid-feedback">
              Der Wert muss zwischen {{ field.min }} mm und {{ field.max }} mm liegen.
            </div>
          </div>
        </div>
      </div>
      <!-- the sheet to scale; on narrow screens below the fields -->
      <div v-if="loaded" class="col-md-5">
        <LabelSheetPreview :settings="preview" :focused="focused" />
        <p v-if="overflow" class="small text-danger mt-2 mb-0">Die rot markierten Etiketten ragen über das Blatt hinaus.</p>
        <p class="small text-body-secondary mt-2 mb-0">
          Schematisch, A4 im Maßstab. Klicke in ein Feld, um den Wert im Bild zu sehen.
        </p>
        <!-- check the alignment: test frame on a label sheet -->
        <div class="border-top mt-3 pt-3">
          <p class="small mb-2">
            Drucke einen Testrahmen auf einen Etikettenbogen und prüfe, ob die Rahmen auf den Etiketten liegen. Die
            Werte werden dafür gespeichert.
          </p>
          <button type="button" class="btn btn-outline-primary btn-sm" @click="testFrame">Testrahmen generieren</button>
        </div>
      </div>
    </div>
    <template #footer>
      <!-- left: defaults; right: save / cancel -->
      <button type="button" class="btn btn-outline-secondary btn-sm me-auto" :disabled="!defaults || isDefault"
              title="Standardwerte in die Felder übernehmen (gespeichert wird erst mit „speichern“)"
              @click="reset">zurücksetzen</button>
      <button type="button" class="btn btn-primary btn-sm" @click="save">speichern</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
