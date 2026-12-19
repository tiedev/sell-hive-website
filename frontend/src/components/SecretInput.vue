<script setup lang="ts">
import { computed, ref } from 'vue'
import { backendUrl } from '../api'

// a preshared secret: hidden like a password, can be shown, copied and generated anew (takes effect when saved)
const props = defineProps<{
  id: string
  label: string
  invalid: boolean
  invalidText: string
  /** path of the endpoint before the secret, e.g. 'backend/cashpoint/export/items/' */
  urlPath: string
  /** text before the URL, e.g. the HTTP method */
  urlPrefix: string
}>()

const secret = defineModel<string>({ required: true })
const visible = ref(false)
const copied = ref<'' | 'ok' | 'failed'>('')

const MASK = '••••••••'

/** absolute URL as the cashpoint or the job calls it, the secret masked while hidden */
const url = computed(() => {
  const value = secret.value.trim()
  const base = new URL(backendUrl(props.urlPath), window.location.href).href
  return base + (visible.value ? encodeURIComponent(value) : MASK)
})

/** 40 hex digits, as the backend generates it */
function generate(): void {
  const bytes = crypto.getRandomValues(new Uint8Array(20))
  secret.value = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
  copied.value = ''
}

async function copy(): Promise<void> {
  try {
    await navigator.clipboard.writeText(secret.value.trim())
    copied.value = 'ok'
  } catch {
    // no clipboard access (e.g. no HTTPS): the admin can show and copy it by hand
    copied.value = 'failed'
  }
  setTimeout(() => (copied.value = ''), 2000)
}
</script>

<template>
  <label class="form-label" :for="id">{{ label }}</label>
  <div class="input-group" :class="{ 'has-validation': invalid }">
    <!-- new-password: the browser must not fill in a saved password -->
    <input :id="id" v-model="secret" :type="visible ? 'text' : 'password'" class="form-control font-monospace"
           :class="{ 'is-invalid': invalid }" autocomplete="new-password" spellcheck="false">
    <button type="button" class="btn btn-outline-secondary" :aria-pressed="visible" @click="visible = !visible">
      {{ visible ? 'verbergen' : 'anzeigen' }}
    </button>
    <button type="button" class="btn btn-outline-secondary" :disabled="!secret.trim()" @click="copy">kopieren</button>
    <button type="button" class="btn btn-outline-secondary" @click="generate">neu erzeugen</button>
    <div class="invalid-feedback">{{ invalidText }}</div>
  </div>
  <div class="form-text text-break">
    <span v-if="copied === 'ok'" class="text-success me-2">Kopiert.</span>
    <span v-else-if="copied === 'failed'" class="text-danger me-2">
      Kopieren nicht möglich, bitte anzeigen und von Hand kopieren.
    </span>
    {{ urlPrefix }} {{ url }}
  </div>
</template>
