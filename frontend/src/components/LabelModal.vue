<script setup lang="ts">
// dialog "Etiketten erstellen": labels per item and start position (left), the sheet to scale (middle) and the
// alignment (right), saved automatically on leaving a field; test frame and labels use the saved alignment
import { computed, onMounted, reactive, ref } from 'vue'
import AppIcon from './AppIcon.vue'
import BaseModal from './BaseModal.vue'
import LabelSheetPreview from './LabelSheetPreview.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { formatMm, labelLayout, labelPlan, numericSettings, parseMm } from '../labelLayout'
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

/** the alignment as shown in the fields: one decimal with comma ("8,0", "14,5") */
const form = reactive<Record<keyof PrintSettings, string>>({
  page_init_x: '', page_init_y: '', label_space_x: '', label_space_y: '', label_width: '', label_height: '',
})
/** the alignment to save: numbers, an entry that is no number as it is (the backend marks it invalid) */
const settings = computed(() => Object.fromEntries(fields.map((field) => {
  const value = parseMm(form[field.key])
  return [field.key, value ?? form[field.key]]
})) as unknown as PrintSettings)

/** numbers into the fields */
function fill(values: PrintSettings): void {
  for (const field of fields) {
    form[field.key] = formatMm(values[field.key])
  }
}

/** leaving a field: a number is shown with one decimal and comma */
function normalize(key: keyof PrintSettings): void {
  const value = parseMm(form[key])
  if (value !== null) {
    form[key] = formatMm(value)
  }
}

/** arrow up / down: +/- 0,1 mm, as in a number field */
function step(key: keyof PrintSettings, delta: number): void {
  const value = parseMm(form[key])
  if (value !== null) {
    form[key] = formatMm(Math.max(0, Math.round((value + delta) * 10) / 10))
  }
}

/** mouse wheel over the focused field: +/- 0,1 mm, as in a number field (the page does not scroll then) */
function wheel(key: keyof PrintSettings, event: WheelEvent): void {
  if (event.deltaY === 0 || document.activeElement !== event.currentTarget) {
    return
  }
  event.preventDefault()
  step(key, event.deltaY < 0 ? 0.1 : -0.1)
}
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

/** the values as numbers for the sheet (an empty field or no number counts as 0) */
const preview = computed(() => numericSettings(settings.value))
const overflow = computed(() => labelLayout(preview.value).overflow)
const isDefault = computed(() => !!defaults.value
  && fields.every((field) => preview.value[field.key] === defaults.value![field.key]))
const plan = computed(() => labelPlan(props.items, multiplier.value, start.value))

onMounted(async () => {
  try {
    const [current, defaultSettings] = await Promise.all([api.printSettings(), api.printSettingsDefault()])
    fill(numericSettings(current))
    savedJson.value = JSON.stringify(settings.value)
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
    fill(defaults.value)
    void autoSave()
  }
}

/** saves one after the other, so that a save on leaving a field and a click on a button do not overlap */
let queue: Promise<unknown> = Promise.resolve()

/** saves the alignment if it changed (the PDFs use the saved one); false: invalid fields are marked, nothing saved */
function saveSettings(): Promise<boolean> {
  const next = queue.then(async () => {
    const json = JSON.stringify(settings.value)
    if (json === savedJson.value) {
      return true
    }
    const answer = await api.savePrintSettings({ ...settings.value })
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
  fields.forEach((field) => normalize(field.key))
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
  <BaseModal title="Etiketten erstellen" size="xl" @close="emit('close')" @enter="autoSave">
    <div v-if="loaded" class="row g-4">
      <!-- labels per item and start position -->
      <div class="col-lg-4">
        <p>
          <template v-if="items === 0">Für alle Deine Spiele wurden bereits Etiketten erstellt.</template>
          <template v-else>Für {{ items }} {{ items === 1 ? 'Spiel werden' : 'Spiele werden' }} Etiketten erstellt.</template>
        </p>

        <div class="mb-3">
          <label class="form-label" for="multiplier">Wieviele Label je Spiel erstellen?</label>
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
      </div>

      <!-- the sheet to scale -->
      <div class="col-lg-4">
        <LabelSheetPreview :settings="preview" :focused="focused" :texts="plan.texts" :start="start"
                           @select="start = $event" />
        <p v-if="overflow" class="small text-danger mt-2 mb-0">Die rot markierten Etiketten ragen über das Blatt hinaus.</p>
      </div>

      <!-- alignment -->
      <div class="col-lg-4">
        <div v-for="field in fields" :key="field.key" class="mb-3">
          <label class="form-label" :for="field.key">{{ field.label }}</label>
          <div class="input-group has-validation">
            <!-- text with inputmode instead of type="number": shows the comma and ",0" in every browser -->
            <input :id="field.key" v-model="form[field.key]" type="text" inputmode="decimal" autocomplete="off"
                   class="form-control text-end" :class="state(field.key)"
                   :placeholder="`Wert zwischen ${formatMm(field.min)} mm und ${formatMm(field.max)} mm`"
                   @keydown.up.prevent="step(field.key, 0.1)" @keydown.down.prevent="step(field.key, -0.1)"
                   @wheel="wheel(field.key, $event)"
                   @focus="focused = field.key" @blur="focused = null" @change="autoSave">
            <span class="input-group-text">mm</span>
            <div class="invalid-feedback">
              Der Wert muss zwischen {{ formatMm(field.min) }} mm und {{ formatMm(field.max) }} mm liegen.
            </div>
          </div>
        </div>
        <p class="small text-danger mb-0" aria-live="polite">
          <template v-if="saveState === 'invalid'">Rot markierte Werte sind ungültig und werden nicht gespeichert.</template>
        </p>
      </div>
    </div>
    <template #footer>
      <!-- left: defaults of the alignment; right: the actions -->
      <button type="button" class="btn btn-outline-secondary btn-sm me-auto d-inline-flex align-items-center gap-1"
              :disabled="!defaults || isDefault" title="Standardwerte der Ausrichtung übernehmen und speichern"
              @click="reset"><AppIcon name="reset" :size="16" />zurücksetzen</button>
      <button type="button" class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-1"
              :disabled="!loaded || busy"
              title="Speichert die Ausrichtung und erstellt einen Testrahmen zum Drucken" @click="testFrame">
        <AppIcon name="frame" :size="16" />Testrahmen erstellen (PDF)
      </button>
      <button type="button" class="btn btn-primary btn-sm d-inline-flex align-items-center gap-1"
              :disabled="!loaded || busy || items === 0"
              title="Speichert die Ausrichtung und erstellt die Etiketten" @click="generate">
        <AppIcon name="labels" :size="16" />Etiketten erstellen (PDF)
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm d-inline-flex align-items-center gap-1"
              @click="emit('close')"><AppIcon name="close" :size="16" />schließen</button>
    </template>
  </BaseModal>
</template>
