<script setup lang="ts">
import { api } from '../api'
import { errorDialog } from '../dialogs'
import { openPdf } from '../pdf'

async function generateItemList(): Promise<void> {
  try {
    openPdf((await api.itemListPdf()).path)
  } catch {
    errorDialog()
  }
}
</script>

<template>
  <h1 class="mb-4">Abgabe</h1>

  <div class="row row-cols-1 row-cols-lg-2 g-3">

    <div class="col">
      <div class="card border-danger h-100">
        <h4 class="card-header border-danger">Erstellen</h4>
        <div class="card-body">
          <p class="card-text">Du benötigst zur Abgabe eine Übersicht der Spiele:</p>
          <p>
            <button type="button" class="btn btn-primary" @click="generateItemList">Spieleliste erstellen (PDF)</button>
          </p>
          <p class="card-text mt-4">Und das Flohmarkt Datenblatt, sowie den Abgabebeleg:</p>
          <a class="btn btn-primary" href="data/Flohmarkt-Datenblatt_und_Beleg.pdf" role="button" target="_blank">
            Vorlagen herunterladen (PDF)
          </a>
        </div>
      </div>
    </div>

    <div class="col">
      <div class="card border-dark h-100">
        <h4 class="card-header border-dark">Abgeben</h4>
        <div class="card-body">
          <p class="card-text">
            <b>Abgabe</b> der Spiele samt vorausgefüllter Formulare<br>
            am <b>07.03.2025</b> (Freitag)<br>
            von <b>16 bis 18 Uhr</b><br>
            im Raum <b>R 103</b> (1te Etage).
          </p>
          <img src="img/room.png" class="img-fluid mx-auto d-block mt-4" style="max-width: 400px" alt="Raumplan">
        </div>
      </div>
    </div>

  </div>
</template>
