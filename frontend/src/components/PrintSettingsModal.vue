<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import type { PrintSettings, PrintSettingsResult } from '../types'

const emit = defineEmits<{ close: [] }>()

interface Field {
  key: keyof PrintSettings
  label: string
  min: number
  max: number
  img?: string
}

// limits as validated by the backend (PdfController::setLabelSettings)
const fields: Field[] = [
  { key: 'page_init_x', label: 'Waagerechter Abstand zur Seite', min: 1, max: 25, img: 'img/PrintSettingsPageInitX.png' },
  { key: 'page_init_y', label: 'Senkrechter Abstand zur Seite', min: 1, max: 25, img: 'img/PrintSettingsPageInitY.png' },
  { key: 'label_space_x', label: 'Waagerechter Abstand der Etiketten', min: 0, max: 5, img: 'img/PrintSettingsLabelSpaceX.png' },
  { key: 'label_space_y', label: 'Senkrechter Abstand der Etiketten', min: 0, max: 5, img: 'img/PrintSettingsLabelSpaceY.png' },
  { key: 'label_height', label: 'Höhe der Etiketten', min: 28, max: 30 },
  { key: 'label_width', label: 'Breite der Etiketten', min: 63, max: 64 },
]

const settings = reactive<PrintSettings>({
  page_init_x: 0, page_init_y: 0, label_space_x: 0, label_space_y: 0, label_width: 0, label_height: 0,
})
const result = ref<PrintSettingsResult | null>(null)
/** field whose explanation image is shown */
const focused = ref<keyof PrintSettings | null>(null)

onMounted(async () => {
  try {
    Object.assign(settings, await api.printSettings())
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
  <BaseModal title="Ausrichtung anpassen" @close="emit('close')" @enter="save">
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
      <img v-if="field.img && focused === field.key" :src="field.img" class="img-fluid mt-2" :alt="field.label">
    </div>
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" @click="save">speichern</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
