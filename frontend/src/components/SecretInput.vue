<script setup lang="ts">
import { computed, ref } from 'vue'
import { backendUrl } from '../api'
import { confirmDialog } from '../dialogs'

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

/** 40 hex digits, as the backend generates it; asks before an existing key is replaced */
async function generate(): Promise<void> {
  if (secret.value.trim() && !await confirmDialog(
    'Den vorhandenen Schlüssel wirklich durch einen neuen ersetzen?<br>Er gilt nach dem Speichern, '
    + 'dann muss er auch in der Kasse bzw. im Job eingetragen werden.')) {
    return
  }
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
    <!-- icons only, the text is the tooltip (title) and the name for screen readers (aria-label) -->
    <button type="button" class="btn btn-outline-secondary" :title="visible ? 'verbergen' : 'anzeigen'"
            :aria-label="visible ? 'verbergen' : 'anzeigen'" :aria-pressed="visible" @click="visible = !visible">
      <svg class="secret-icon" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z" />
        <circle cx="12" cy="12" r="3" />
        <line v-if="visible" x1="3" y1="21" x2="21" y2="3" />
      </svg>
    </button>
    <button type="button" class="btn btn-outline-secondary" title="kopieren" aria-label="kopieren"
            :disabled="!secret.trim()" @click="copy">
      <svg class="secret-icon" viewBox="0 0 24 24" aria-hidden="true">
        <rect x="8" y="8" width="13" height="13" rx="2" />
        <path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3" />
      </svg>
    </button>
    <button type="button" class="btn btn-outline-secondary" title="neu erzeugen" aria-label="neu erzeugen"
            @click="generate">
      <svg class="secret-icon" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M20 12a8 8 0 1 1-2.34-5.66" />
        <polyline points="20 3 20 8 15 8" />
      </svg>
    </button>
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

<style scoped>
.secret-icon {
  width: 1.1em;
  height: 1.1em;
  fill: none;
  stroke: currentColor;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
  vertical-align: -0.15em;
}
</style>
