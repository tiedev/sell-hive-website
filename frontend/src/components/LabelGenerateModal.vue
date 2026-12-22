<script setup lang="ts">
// dialog "Etiketten generieren": labels per item and start position on the sheet (for a partly used sheet)
import { computed, onMounted, ref } from 'vue'
import BaseModal from './BaseModal.vue'
import LabelSheetPreview from './LabelSheetPreview.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { labelPlan, numericSettings } from '../labelLayout'
import { openPdf } from '../pdf'
import type { PrintSettings } from '../types'

const props = defineProps<{
  /** items without label yet */
  items: number
}>()
const emit = defineEmits<{ close: []; generated: [] }>()

const multiplier = ref(1)
const start = ref(0)
const settings = ref<PrintSettings | null>(null)
const generating = ref(false)

const plan = computed(() => labelPlan(props.items, multiplier.value, start.value))

onMounted(async () => {
  try {
    settings.value = numericSettings(await api.printSettings())
  } catch {
    emit('close')
    errorDialog()
  }
})

async function generate(): Promise<void> {
  if (generating.value || props.items === 0) {
    return
  }
  generating.value = true
  try {
    const result = await api.labelPdf(start.value, multiplier.value)
    if (result.valid) {
      openPdf(result.path)
      emit('generated')
      emit('close')
    } else {
      errorDialog()
    }
  } catch {
    errorDialog()
  } finally {
    generating.value = false
  }
}
</script>

<template>
  <BaseModal title="Etiketten generieren" size="lg" @close="emit('close')" @enter="generate">
    <div class="row g-4">
      <div class="col-md-7">
        <p>Für {{ items }} {{ items === 1 ? 'Spiel wird' : 'Spiele werden' }} Etiketten erzeugt.</p>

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
          <br>
          {{ plan.labels }} {{ plan.labels === 1 ? 'Etikett' : 'Etiketten' }} auf {{ plan.sheets }}
          {{ plan.sheets === 1 ? 'Bogen' : 'Bögen' }}<template v-if="plan.sheets > 1">, ab dem zweiten Bogen oben links</template>.
        </p>
      </div>
      <div v-if="settings" class="col-md-5">
        <LabelSheetPreview :settings="settings" :texts="plan.texts" :start="start" @select="start = $event" />
        <p class="small text-body-secondary mt-2 mb-0">
          Schematisch, erster Bogen mit Deiner Ausrichtung. Durchgestrichen: bereits verwendet.
        </p>
      </div>
    </div>
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" :disabled="items === 0 || generating" @click="generate">
        Etiketten generieren
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
