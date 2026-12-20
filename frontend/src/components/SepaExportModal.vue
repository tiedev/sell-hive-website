<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import { RouterLink } from 'vue-router'
import BaseModal from './BaseModal.vue'
import { ApiError, api } from '../api'
import { errorDialog, infoDialog } from '../dialogs'
import { formatPrice, tomorrowIso } from '../format'
import type { SepaPreview, SepaSkipReason } from '../types'

// SEPA credit transfer of the payouts: preview and download of the pain.001 file for the online banking
const emit = defineEmits<{ close: [] }>()

const preview = ref<SepaPreview | null>(null)
const executionDate = ref(tomorrowIso())
const downloading = ref(false)
const skippedOpen = ref(false)

const reasons: Record<SepaSkipReason, string> = {
  no_balance: 'kein Guthaben (Gebühren mindestens so hoch wie Erlös und Spenden)',
  no_name: 'Name fehlt (Seite „Meine Daten“)',
  no_iban: 'IBAN fehlt oder ist ungültig (Seite „Meine Daten“)',
}

const today = new Date().toLocaleDateString('sv-SE') // YYYY-MM-DD in local time

const dateValid = computed(() => /^\d{4}-\d{2}-\d{2}$/.test(executionDate.value) && executionDate.value >= today)

const canExport = computed(() => !!preview.value && preview.value.debtor.complete
  && preview.value.transfers.length > 0 && dateValid.value)

onMounted(async () => {
  try {
    preview.value = await api.sepaPreview()
  } catch {
    emit('close')
    errorDialog()
  }
})

async function download(): Promise<void> {
  if (!canExport.value || downloading.value) {
    return
  }
  downloading.value = true
  try {
    const blob = await api.sepaXml(executionDate.value)
    const url = URL.createObjectURL(blob)
    const link = document.createElement('a')
    link.href = url
    link.download = `sepa-auszahlungen-${executionDate.value}.xml`
    link.click()
    URL.revokeObjectURL(url)
  } catch (error) {
    if (error instanceof ApiError && error.status === 409) {
      infoDialog('SEPA-Export', 'Es gibt nichts zu exportieren: Das Auftraggeberkonto ist unvollständig oder es gibt '
        + 'keine Auszahlungen. Bitte den Dialog neu öffnen.')
    } else {
      errorDialog()
    }
  } finally {
    downloading.value = false
  }
}
</script>

<template>
  <BaseModal title="SEPA-Sammelüberweisung der Auszahlungen" size="lg" @close="emit('close')" @enter="download">
    <p v-if="!preview" class="text-body-secondary">Wird geladen …</p>

    <template v-else>
      <p class="small text-body-secondary">
        Jeder Verkäufer erhält seinen Gewinn laut Abrechnung (Umsatz + Spenden − Gebühren), sofern er positiv ist und
        Name und IBAN eingetragen sind. Die Datei (SEPA-XML, pain.001.001.09) wird im Online-Banking als
        Sammelüberweisung hochgeladen.
      </p>

      <div v-if="!preview.debtor.complete" class="alert alert-warning py-2">
        Name und IBAN des Auftraggeberkontos fehlen noch: bitte auf der Seite
        <RouterLink to="/settings" @click="emit('close')">Einstellungen</RouterLink> eintragen.
      </div>
      <dl v-else class="row small mb-3">
        <dt class="col-sm-4">Auftraggeber</dt>
        <dd class="col-sm-8">{{ preview.debtor.name }}</dd>
        <dt class="col-sm-4">Konto</dt>
        <dd class="col-sm-8">{{ preview.debtor.iban }} · {{ preview.debtor.bic ?? 'BIC nicht angegeben (nur IBAN)' }}</dd>
        <dt class="col-sm-4">Verwendungszweck</dt>
        <dd class="col-sm-8">{{ preview.debtor.remittance }} Verkäufer-Nr. …</dd>
      </dl>

      <div class="mb-3">
        <label class="form-label" for="sepaExecutionDate">Ausführungsdatum</label>
        <input id="sepaExecutionDate" v-model="executionDate" type="date" class="form-control" :min="today"
               :class="{ 'is-invalid': !dateValid }" style="max-width: 12rem">
        <div class="invalid-feedback">Heute oder später.</div>
      </div>

      <h5 class="h6">{{ preview.transfers.length }} Überweisungen, zusammen {{ formatPrice(preview.sum) }}</h5>
      <table v-if="preview.transfers.length" class="table table-sm align-middle">
        <thead>
          <tr>
            <th class="text-end">#</th>
            <th>Name</th>
            <th>IBAN</th>
            <th class="text-end">Betrag</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="transfer in preview.transfers" :key="transfer.seller_id">
            <td class="text-end">{{ transfer.seller_id }}</td>
            <td>{{ transfer.name }}</td>
            <td class="font-monospace">{{ transfer.iban }}</td>
            <td class="text-end text-nowrap">{{ formatPrice(transfer.amount) }}</td>
          </tr>
        </tbody>
        <tfoot>
          <tr class="fw-bold">
            <td colspan="3">Summe</td>
            <td class="text-end text-nowrap">{{ formatPrice(preview.sum) }}</td>
          </tr>
        </tfoot>
      </table>
      <p v-else class="text-body-secondary">Es gibt keine Auszahlungen.</p>

      <template v-if="preview.skipped.length">
        <button type="button" class="btn btn-link btn-sm px-0" :aria-expanded="skippedOpen"
                @click="skippedOpen = !skippedOpen">
          {{ preview.skipped.length }} Verkäufer ohne Überweisung {{ skippedOpen ? 'ausblenden' : 'anzeigen' }}
        </button>
        <table v-if="skippedOpen" class="table table-sm align-middle small mt-2">
          <thead>
            <tr>
              <th class="text-end">#</th>
              <th>Name / E-Mail</th>
              <th>Grund</th>
              <th class="text-end">Saldo</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="seller in preview.skipped" :key="seller.seller_id">
              <td class="text-end">{{ seller.seller_id }}</td>
              <td>{{ seller.name || seller.mail }}</td>
              <td>{{ reasons[seller.reason] }}</td>
              <td class="text-end text-nowrap" :class="{ 'text-danger': seller.amount < 0 }">
                {{ formatPrice(seller.amount) }}
              </td>
            </tr>
          </tbody>
        </table>
      </template>

      <div class="alert alert-info small py-2 mt-3 mb-0">
        Die Datei enthält alle Auszahlungen nach aktuellem Stand. Wird sie mehrfach erzeugt und eingereicht, wird
        doppelt überwiesen.
      </div>
    </template>

    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" :disabled="!canExport || downloading" @click="download">
        SEPA-XML herunterladen
      </button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">schließen</button>
    </template>
  </BaseModal>
</template>
