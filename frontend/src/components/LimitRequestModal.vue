<script setup lang="ts">
import { ref } from 'vue'
import BaseModal from './BaseModal.vue'
import { api } from '../api'
import { errorDialog, infoDialog } from '../dialogs'

const props = defineProps<{ currentLimit: number }>()
const emit = defineEmits<{ close: [] }>()

const limit = ref<number>(props.currentLimit)
const invalid = ref(false)

async function send(): Promise<void> {
  try {
    const result = await api.requestLimit(limit.value)
    if (result.valid) {
      emit('close')
      infoDialog('Mehr Spiele?', 'Dein Wunschkontingent wurde übermittelt.')
    } else {
      invalid.value = true
    }
  } catch {
    emit('close')
    errorDialog()
  }
}
</script>

<template>
  <BaseModal title="Mehr Spiele?" @close="emit('close')" @enter="send">
    <label class="form-label" for="limitRequest">Neues Wunschkontingent</label>
    <input id="limitRequest" v-model.number="limit" type="number" min="1" class="form-control"
           :class="{ 'is-invalid': invalid }" placeholder="min. Anzahl eingetragene Spiele">
    <div class="invalid-feedback">
      Der Wert muss mindestens der Anzahl der eingetragenen Spiele entsprechen.
    </div>
    <template #footer>
      <button type="button" class="btn btn-primary btn-sm" @click="send">abschicken</button>
      <button type="button" class="btn btn-outline-secondary btn-sm" @click="emit('close')">abbrechen</button>
    </template>
  </BaseModal>
</template>
