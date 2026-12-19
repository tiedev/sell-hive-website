<script setup lang="ts">
import AppIcon from '../components/AppIcon.vue'
import { computed, onMounted, ref } from 'vue'
import PrintSettingsModal from '../components/PrintSettingsModal.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { openPdf } from '../pdf'
import type { ItemCount } from '../types'

const LABELS_PER_PAGE = 27
const COLUMNS = 3

const amazonLabelLink = 'https://amzn.to/3TYKTtb'
const amazonLabelImg = 'https://www.avery-zweckform.com/sites/default/files/styles/scale_1_1_ratio_style/public/avery_importer/template/lineart/L4737REV-25_4004182047378_line.jpg?itok=8mKe9HtX'
const amazonLabelLink2 = 'https://amzn.to/4aWAUdU'
const amazonLabelImg2 = 'https://m.media-amazon.com/images/S/aplus-media-library-service-media/3c119ff8-c7d0-4558-85b6-afe95049c180.__CR0,0,300,400_PT0_SX300_V1___.jpg'

const mode = ref<'select' | 'test' | 'labels'>('select')
const count = ref<ItemCount | null>(null)
const startLabel = ref(0)
const multiplier = ref(2)
const printSettingsOpen = ref(false)

/** preview of the label sheet: rows of label texts ('' = label is skipped) */
const preview = computed(() => {
  const rows: { id: number; text: string }[][] = []
  for (let id = 0; id < LABELS_PER_PAGE; id++) {
    const used = id - startLabel.value
    const text = used < 0 ? '' : `Spiel ${Math.trunc(used / multiplier.value) + 1}`
    if (id % COLUMNS === 0) {
      rows.push([])
    }
    rows[rows.length - 1].push({ id, text })
  }
  return rows
})

async function generateLabels(): Promise<void> {
  try {
    const result = await api.labelPdf(startLabel.value, multiplier.value)
    if (result.valid) {
      openPdf(result.path)
      count.value = await api.itemCount()
    } else {
      errorDialog()
    }
  } catch {
    errorDialog()
  }
}

async function generateTestPdf(): Promise<void> {
  try {
    openPdf((await api.testPdf()).path)
  } catch {
    errorDialog()
  }
}

onMounted(async () => {
  try {
    count.value = await api.itemCount()
  } catch {
    errorDialog()
  }
})
</script>

<template>
  <h1 class="mb-4">Etiketten für den Druck erzeugen</h1>

  <div class="row row-cols-1 row-cols-lg-3 g-3">

    <div class="col">
      <div class="card border-success h-100">
        <h4 class="card-header border-success">Erstellen</h4>
        <div class="card-body">

          <div class="btn-group d-flex mb-3" role="group">
            <button type="button" class="btn btn-sm w-100" :class="mode === 'test' ? 'btn-success' : 'btn-secondary'"
                    @click="mode = 'test'">Testrahmen</button>
            <button type="button" class="btn btn-sm w-100"
                    :class="mode === 'labels' ? 'btn-success' : 'btn-secondary'"
                    @click="mode = 'labels'">Etiketten</button>
          </div>

          <div v-if="mode === 'select'">
            <p class="text-center"><AppIcon name="split" :size="32" /></p>
            <p class="card-text text-center">Bitte wählen ...</p>
            <p class="card-text">
              Mit einem <span class="badge text-bg-success">Testrahmen</span> kannst du die Ausrichtung der Etiketten
              beim Drucken überprüfen und ggf. anpassen.
            </p>
            <p class="card-text">
              Unter <span class="badge text-bg-success">Etiketten</span> werden Deine eingetragenen Spiele in ein PDF
              zum Druck verpackt.
            </p>
          </div>

          <div v-if="mode === 'test'">
            <p class="card-text">
              Um die Ausrichtung beim Druck der Etiketten auf den Etikettenbogen zu überprüfen kannst du hier einen
              Testrahmen generieren lassen. Diesen druckst Du auf einen Etikettenbogen und überprüfst, ob die
              Testrahmen mit den Etiketten übereinstimmen. Gegebenenfalls kannst Du hier dann die Ausrichtung
              korrigieren.
            </p>
            <p class="card-text">Hier kannst Du einen Testrahmen mit der aktuellen Ausrichtung erstellen:</p>
            <p>
              <button type="button" class="btn btn-primary btn-sm" @click="generateTestPdf">
                Testrahmen generieren
              </button>
            </p>
            <p class="card-text">Falls etwas nicht passt, kann hier für die nächste Generierung nachgebessert werden:</p>
            <p>
              <button type="button" class="btn btn-primary btn-sm" @click="printSettingsOpen = true">
                Ausrichtung bearbeiten
              </button>
            </p>
          </div>

          <div v-if="mode === 'labels'">
            <p class="card-text">
              Für {{ count ? count.all - count.labeled : '?' }} von {{ count?.all ?? '?' }} Spielen wurden noch keine
              Etiketten erstellt:
            </p>

            <div class="mb-3">
              <label class="form-label" for="multiplier">Wieviele Label je Spiel erzeugen?</label>
              <select id="multiplier" v-model.number="multiplier" class="form-select form-select-sm">
                <option :value="1">ein Label je Spiel</option>
                <option :value="2">zwei Label je Spiel</option>
                <option :value="3">drei Label je Spiel</option>
              </select>
            </div>

            <p>
              <button type="button" class="btn btn-primary btn-sm"
                      :disabled="count !== null && count.all === count.labeled" @click="generateLabels">
                Etiketten generieren
              </button>
            </p>

            <p class="card-text">
              Falls Du einen bereits angebrochenen Etikettenbogen verwenden möchtest, kannst Du per Klick das erste
              Etikett positionieren:
            </p>

            <table class="table table-sm table-bordered table-hover">
              <tbody>
                <tr v-for="(row, index) in preview" :key="index" class="text-center">
                  <td v-for="label in row" :key="label.id" class="cursor-pointer w-33"
                      :class="label.text ? 'table-info' : 'table-secondary'" @click="startLabel = label.id">
                    {{ label.text || '-' }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

        </div>
      </div>
    </div>

    <div class="col">
      <div class="card border-warning h-100">
        <h4 class="card-header border-warning">Drucken</h4>
        <div class="card-body">
          <p class="card-text">
            Die Druckvorlage ist auf die Etiketten
            <a :href="amazonLabelLink" class="badge text-bg-warning" target="_blank">L4737REV</a> (bezahlter Link)
            von Avery Zweckform abgestimmt:
          </p>
          <p class="text-center">
            <a target="_blank" :href="amazonLabelLink"><img :src="amazonLabelImg" alt="L4737REV" width="200"></a>
          </p>
          <p class="card-text">
            Beim Druck der Etiketten ist unbedingt darauf zu beachten, dass die automatische Seitenanpassung
            <u>nicht</u> aktiviert ist.
          </p>
          <p class="card-text">
            Alternativ kann auch die ungeschnittene Version
            <a :href="amazonLabelLink2" class="badge text-bg-warning" target="_blank">L4735REV</a> (bezahlter Link)
            von Avery Zweckform genutzt werden:
          </p>
          <p class="text-center">
            <a target="_blank" :href="amazonLabelLink2"><img :src="amazonLabelImg2" alt="L4735REV" width="200"></a>
          </p>
          <p class="card-text">
            Natürlich sind auch Etiketten anderer Anbieter möglich. Wichtig ist, dass es sich um wieder ablösbare
            Etiketten handelt.
          </p>
        </div>
      </div>
    </div>

    <div class="col">
      <div class="card border-info h-100">
        <h4 class="card-header border-info">Kleben</h4>
        <div class="card-body">
          <p class="card-text">
            Ein Aufkleber kommt von oben auf den <span class="badge text-bg-success">Deckel</span> und der Andere auf
            die <span class="badge text-bg-success">schmale Seite</span> des Spiels:
          </p>
          <p class="text-center"><img src="img/LabeledBoxBig.png" class="img-fluid" alt=""></p>
          <p class="card-text">
            Ist der Karton zu dünn für einen Aufkleber an der Seite, kommt der eine Aufkleber von oben auf den
            <span class="badge text-bg-info">Deckel</span> und der andere wird
            <span class="badge text-bg-info">in den Karton</span> gelegt.
          </p>
          <p class="text-center"><img src="img/LabeledBoxSmall.png" class="img-fluid" alt=""></p>
          <p class="card-text">
            Deine Spiele sind jetzt bereit für den Flohmarkt. Nun fehlen nur noch die Abgabedokumente.
          </p>
        </div>
      </div>
    </div>

  </div>

  <PrintSettingsModal v-if="printSettingsOpen" @close="printSettingsOpen = false" />
</template>

<style scoped>
.w-33 {
  width: 33%;
}
</style>
