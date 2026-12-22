<script setup lang="ts">
import AppIcon from './AppIcon.vue'

// save button of a form (pages "Daten" and "Einstellungen"): grey until something is changed, with the state beside it;
// the form is a flex container (column, from lg on row) with the boxes / fields first
defineProps<{
  dirty: boolean // the form differs from the state loaded or saved last
  saving: boolean
  saved: boolean // saved, nothing changed since
  invalid: boolean // the last save was rejected because of invalid fields
}>()
</script>

<template>
  <div class="save-bar d-flex align-items-center gap-2">
    <span v-if="saved && !dirty" class="small text-success">Gespeichert.</span>
    <span v-else-if="invalid" class="small text-danger">
      Rot markierte Felder sind ungültig, es wurde nichts gespeichert.
    </span>
    <span v-else-if="dirty" class="small text-body-secondary">Ungespeicherte Änderungen</span>
    <button type="submit" class="btn d-inline-flex align-items-center justify-content-center gap-2 text-nowrap"
            :class="dirty ? 'btn-primary shadow' : 'btn-secondary'" :disabled="!dirty || saving">
      <AppIcon name="save" :size="18" />
      speichern
    </button>
  </div>
</template>

<style scoped>
/* sticky: stays at the bottom of the screen while the form reaches below it, rests below the last box otherwise;
   narrow screens: a bar over the full width with the button on the left, wide screens: right of the boxes */
.save-bar {
  position: sticky;
  bottom: 0;
  z-index: 2;
  flex-direction: row-reverse;
  justify-content: flex-end;
  padding: 0.75rem 0;
  border-top: 1px solid var(--bs-border-color);
  background-color: var(--bs-body-bg);
}

@media (min-width: 992px) {
  .save-bar {
    bottom: 1rem;
    flex-direction: column;
    align-items: stretch !important;
    align-self: flex-end;
    width: 12rem;
    padding: 0;
    border-top: 0;
    background-color: transparent;
  }
}
</style>
