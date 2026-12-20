<script setup lang="ts">
import { ref } from 'vue'
import AppIcon from './AppIcon.vue'

// access data of an external service (e.g. an API key): hidden like a password, can be shown
defineProps<{
  id: string
  label: string
  invalid: boolean
  invalidText: string
}>()

const value = defineModel<string>({ required: true })
const visible = ref(false)
</script>

<template>
  <label class="form-label" :for="id">{{ label }}</label>
  <div class="input-group" :class="{ 'has-validation': invalid }">
    <!-- new-password: the browser must not fill in a saved password -->
    <input :id="id" v-model="value" :type="visible ? 'text' : 'password'" class="form-control font-monospace"
           :class="{ 'is-invalid': invalid }" autocomplete="new-password" spellcheck="false" maxlength="200">
    <button type="button" class="btn btn-outline-secondary" :title="visible ? 'verbergen' : 'anzeigen'"
            :aria-label="visible ? 'verbergen' : 'anzeigen'" :aria-pressed="visible" @click="visible = !visible">
      <AppIcon :name="visible ? 'eyeOff' : 'eye'" :size="18" />
    </button>
    <div class="invalid-feedback">{{ invalidText }}</div>
  </div>
</template>
