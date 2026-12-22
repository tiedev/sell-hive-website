<script setup lang="ts">
import { computed, onMounted, ref } from 'vue'
import LabelGenerateModal from '../components/LabelGenerateModal.vue'
import PrintSettingsModal from '../components/PrintSettingsModal.vue'
import { api } from '../api'
import { errorDialog } from '../dialogs'
import type { ItemCount } from '../types'

const amazonLabelLink = 'https://amzn.to/3TYKTtb'
const amazonLabelImg = 'https://www.avery-zweckform.com/sites/default/files/styles/scale_1_1_ratio_style/public/avery_importer/template/lineart/L4737REV-25_4004182047378_line.jpg?itok=8mKe9HtX'
const amazonLabelLink2 = 'https://amzn.to/4aWAUdU'
const amazonLabelImg2 = 'https://m.media-amazon.com/images/S/aplus-media-library-service-media/3c119ff8-c7d0-4558-85b6-afe95049c180.__CR0,0,300,400_PT0_SX300_V1___.jpg'

const count = ref<ItemCount | null>(null)
const printSettingsOpen = ref(false)
const generateOpen = ref(false)

/** items without label yet */
const unlabeled = computed(() => (count.value ? count.value.all - count.value.labeled : 0))

async function loadCount(): Promise<void> {
  try {
    count.value = await api.itemCount()
  } catch {
    errorDialog()
  }
}

onMounted(loadCount)
</script>

<template>
  <h1 class="mb-4">Etiketten für den Druck erzeugen</h1>

  <div class="row row-cols-1 row-cols-lg-3 g-3">

    <div class="col">
      <div class="card border-success h-100">
        <h4 class="card-header border-success">Erstellen</h4>
        <div class="card-body">

          <p class="card-text">
            Prüfe vor dem ersten Druck die Ausrichtung: dort kannst Du einen Testrahmen auf einen Etikettenbogen
            drucken und die Abstände anpassen.
          </p>
          <p>
            <button type="button" class="btn btn-outline-primary btn-sm" @click="printSettingsOpen = true">
              Ausrichtung bearbeiten
            </button>
          </p>

          <p class="card-text">
            <template v-if="!count">&nbsp;</template>
            <template v-else-if="count.all === 0">Du hast noch keine Spiele eingetragen.</template>
            <template v-else-if="count.all === 1">
              Für Dein Spiel {{ unlabeled === 0 ? 'wurden bereits Etiketten' : 'wurde noch kein Etikett' }} erstellt.
            </template>
            <template v-else-if="unlabeled === 0">Für alle {{ count.all }} Spiele wurden bereits Etiketten erstellt.</template>
            <template v-else>
              Für {{ unlabeled }} von {{ count.all }} Spielen wurden noch keine Etiketten erstellt.
            </template>
          </p>
          <p>
            <button type="button" class="btn btn-primary btn-sm" :disabled="unlabeled === 0"
                    @click="generateOpen = true">
              Etiketten generieren
            </button>
          </p>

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
  <LabelGenerateModal v-if="generateOpen" :items="unlabeled" @close="generateOpen = false" @generated="loadCount" />
</template>

