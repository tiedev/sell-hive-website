<script setup lang="ts">
// dialog "Etiketten erzeugen": labels per item and start position (left), the sheet to scale (middle) and the
// alignment (right), saved automatically on leaving a field; test frame and labels use the saved alignment
import { computed, onMounted, reactive, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import LabelSheetPreview from './LabelSheetPreview.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { labelLayout, labelPlan, numericSettings } from '../labelLayout'
import { openPdf } from '../pdf'
import type { PrintSettings, PrintSettingsResult } from '../types'

const props = defineProps<{
  /** items without label yet */
  items: number
}>()
const emit = defineEmits<{ close: []; generated: [] }>()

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
/** the alignment as saved last (JSON): leaving a field without a change saves nothing */
const savedJson = ref('')
/** notice of the automatic saving */
const saveState = ref<'saved' | 'invalid' | null>(null)
/** field whose value is highlighted in the sheet */
const focused = ref<keyof PrintSettings | null>(null)
const multiplier = ref(1)
const start = ref(0)
const busy = ref(false)

/** the values as numbers for the sheet (an empty field counts as 0) */
const preview = computed(() => numericSettings(settings))
const overflow = computed(() => labelLayout(preview.value).overflow)
const isDefault = computed(() => !!defaults.value
  && fields.every((field) => preview.value[field.key] === defaults.value![field.key]))
const plan = computed(() => labelPlan(props.items, multiplier.value, start.value))

onMounted(async () => {
  try {
    const [current, defaultSettings] = await Promise.all([api.printSettings(), api.printSettingsDefault()])
    Object.assign(settings, numericSettings(current))
    savedJson.value = JSON.stringify(settings)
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
  return result.value[key] ? 'is-invalid' : ''
}

/** default values into the form, saved at once */
function reset(): void {
  if (defaults.value) {
    Object.assign(settings, defaults.value)
    void autoSave()
  }
}

/** saves one after the other, so that a save on leaving a field and a click on a button do not overlap */
let queue: Promise<unknown> = Promise.resolve()

/** saves the alignment if it changed (the PDFs use the saved one); false: invalid fields are marked, nothing saved */
function saveSettings(): Promise<boolean> {
  const next = queue.then(async () => {
    const json = JSON.stringify(settings)
    if (json === savedJson.value) {
      return true
    }
    const answer = await api.savePrintSettings({ ...settings })
    result.value = answer.valid ? null : answer
    saveState.value = answer.valid ? 'saved' : 'invalid'
    if (answer.valid) {
      savedJson.value = json
    }
    return answer.valid
  })
  queue = next.catch(() => undefined)
  return next
}

/** on leaving a field (and Enter): saves the alignment, an error closes the dialog with the error dialog */
async function autoSave(): Promise<void> {
  try {
    await saveSettings()
  } catch {
    emit('close')
    errorDialog()
  }
}

/** runs one action at a time; a failed request closes the dialog with the error dialog */
async function run(action: () => Promise<void>): Promise<void> {
  if (busy.value) {
    return
  }
  busy.value = true
  try {
    await action()
  } catch {
    emit('close')
    errorDialog()
  } finally {
    busy.value = false
  }
}

/** test frame with the alignment in the form; the dialog stays for corrections */
const testFrame = () => run(async () => {
  if (await saveSettings()) {
    openPdf((await api.testPdf()).path)
  }
})

const generate = () => run(async () => {
  if (props.items === 0 || !await saveSettings()) {
    return
  }
  const answer = await api.labelPdf(start.value, multiplier.value)
  if (!answer.valid) {
    throw new Error('label pdf invalid')
  }
  openPdf(answer.path)
  emit('generated')
  emit('close')
})
</script>

<template>
  <BaseModal title="Etiketten erzeugen" size="xl" @close="emit('close')" @enter="autoSave">
    <div v-if="loaded" class="row g-4">
      <!-- labels per item and start position -->
      <div class="col-lg-4">
        <p>
          <template v-if="items === 0">Für alle Deine Spiele wurden bereits Etiketten erzeugt.</template>
          <template v-else>Für {{ items }} {{ items === 1 ? 'Spiel werden' : 'Spiele werden' }} Etiketten erzeugt.</template>
        </p>

        <div class="mb-3">
          <label class="form-label" for="multiplier">Wieviele Label je Spiel erzeugen?</label>
          <select id="multiplier" v-model.number="multiplier" class="form-select">
            <option :value="1">ein Label je Spiel</option>
            <option :value="2">zwei Label je Spiel</option>
            <option :value="3">drei Label je Spiel</option>
          </select>
        </div>

        <p class="mb-2">
          Falls Du einen bereits angebrochenen Etikettenbogen verwenden möchtest, klicke im Bild auf das erste freie
          Etikett.
        </p>
        <p class="small text-body-secondary">
          Start bei Etikett {{ start + 1 }}
          <button v-if="start > 0" type="button" class="btn btn-link btn-sm p-0 align-baseline ms-1"
                  @click="start = 0">oben links beginnen</button>
          <template v-if="items > 0">
            <br>
            {{ plan.labels }} {{ plan.labels === 1 ? 'Etikett' : 'Etiketten' }} auf {{ plan.sheets }}
            {{ plan.sheets === 1 ? 'Bogen' : 'Bögen' }}<template v-if="plan.sheets > 1">, ab dem zweiten Bogen oben links</template>.
          </template>
        </p>
        <p class="small text-body-secondary">
          Prüfe vor dem ersten Druck die Ausrichtung mit einem Testrahmen: drucke ihn auf einen Etikettenbogen und
          korrigiere rechts die Abstände, bis die Rahmen auf den Etiketten liegen.
        </p>
      </div>

      <!-- the sheet to scale -->
      <div class="col-lg-4">
        <LabelSheetPreview :settings="preview" :focused="focused" :texts="plan.texts" :start="start"
                           @select="start = $event" />
        <p v-if="overflow" class="small text-danger mt-2 mb-0">Die rot markierten Etiketten ragen über das Blatt hinaus.</p>
        <p class="small text-body-secondary mt-2 mb-0">
          Schematisch, erster Bogen mit Deiner Ausrichtung. Durchgestrichen: bereits verwendet. Klicke rechts in ein
          Feld, um den Wert im Bild zu sehen.
        </p>
      </div>

      <!-- alignment -->
      <div class="col-lg-4">
        <div v-for="field in fields" :key="field.key" class="mb-3">
          <label class="form-label" :for="field.key">{{ field.label }}</label>
          <div class="input-group has-validation">
            <input :id="field.key" v-model.number="settings[field.key]" type="number" step="0.1"
                   :min="field.min" :max="field.max" class="form-control" :class="state(field.key)"
                   :placeholder="`Wert zwischen ${field.min} mm und ${field.max} mm`"
                   @focus="focused = field.key" @blur="focused = null" @change="autoSave">
            <span class="input-group-text">mm</span>
            <div class="invalid-feedback">
              Der Wert muss zwischen {{ field.min }} mm und {{ field.max }} mm liegen.
            </div>
          </div>
        </div>
        <p class="small mb-0" :class="saveState === 'invalid' ? 'text-danger' : 'text-body-secondary'"
           aria-live="polite">
          <template v-if="saveState === 'invalid'">Rot markierte Werte sind ungültig und werden nicht gespeichert.</template>
          <template v-else-if="saveState === 'saved'">Ausrichtung gespeichert.</template>
          <template v-else>Die Ausrichtung wird beim Verlassen eines Feldes gespeichert.</template>
        </p>
      </div>
    </div>
    <template #footer>
      <!-- left: defaults of the alignment; right: the actions -->
      <button type="button" class="btn btn-outline-secondary btn-sm me-auto" :disabled="!defaults || isDefault"
              title="Standardwerte der Ausrichtung übernehmen und speichern" @click="reset">zurücksetzen</button>
      <button type="button" class="btn btn-outline-primary btn-sm" :disabled="!loaded || busy"
              title="Speichert die Ausrichtung und erzeugt einen Testrahmen zum Drucken" @click="testFrame">
        Testrahmen erzeugen
      </button>
      <button type="button" class="btn btn-primary btn-sm" :disabled="!loaded || busy || items === 0"
              title="Speichert die Ausrichtung und erzeugt die Etiketten" @click="generate">
        Etiketten erzeugen
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">schließen</button>
    </template>
  </BaseModal>
</template>
