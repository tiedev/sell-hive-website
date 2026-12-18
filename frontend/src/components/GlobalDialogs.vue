<script setup lang="ts">
import BaseModal from './BaseModal.vue'
import { closeConfirm, dialogs } from '../dialogs'
</script>

<template>
  <BaseModal v-if="dialogs.confirm" title="Sicherheitsabfrage"
             @close="closeConfirm(false)" @enter="closeConfirm(true)">
    <p class="mb-0" v-html="dialogs.confirm.html"></p>
    <template #footer>
      <button type="button" class="btn btn-success" @click="closeConfirm(true)">ja (Enter)</button>
      <button type="button" class="btn btn-danger" @click="closeConfirm(false)">nein (ESC)</button>
    </template>
  </BaseModal>

  <BaseModal v-if="dialogs.info" :title="dialogs.info.title"
             @close="dialogs.info = null" @enter="dialogs.info = null">
    {{ dialogs.info.text }}
    <template #footer>
      <button type="button" class="btn btn-primary" @click="dialogs.info = null">schließen</button>
    </template>
  </BaseModal>

  <BaseModal v-if="dialogs.blockedPdf" title="Dein PopUp-Blocker ..."
             @close="dialogs.blockedPdf = null" @enter="dialogs.blockedPdf = null">
    <p>
      ... ist leider aktiv geworden, die erzeugte PDF-Datei konnte nicht automatisch geöffnet werden. Du kannst entweder
    </p>
    <p class="text-center">
      <a :href="dialogs.blockedPdf" target="_blank" class="btn btn-success" @click="dialogs.blockedPdf = null">
        hier klicken, um das PDF zu öffnen
      </a>
    </p>
    <p>oder du schaltest den PopUp-Blocker für diese Domain aus.</p>
    <details>
      <summary>Wie geht das?</summary>
      <p class="mt-2">Im Chrome Browser geht das über folgendes Symbol:</p>
      <p><img src="img/PopUpBlockerChrome.png" class="img-fluid" alt="PopUp-Blocker in Chrome"></p>
      <p>Im Firefox über dieses:</p>
      <p><img src="img/PopUpBlockerFirefox.png" class="img-fluid" alt="PopUp-Blocker in Firefox"></p>
    </details>
    <template #footer>
      <button type="button" class="btn btn-primary" @click="dialogs.blockedPdf = null">schließen</button>
    </template>
  </BaseModal>
</template>
