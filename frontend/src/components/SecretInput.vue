<script setup lang="ts">
import { computed, ref } from 'vue'
import AppIcon from './AppIcon.vue'
import { backendUrl } from '../api'
import { confirmDialog } from '../dialogs'

// a preshared secret: hidden like a password, can be shown, copied and generated anew (takes effect when saved)
const props = defineProps<{
  id: string
  label: string
  invalid: boolean
  invalidText: string
  /** path of the endpoint, e.g. 'backend/seller/limit' */
  urlPath: string
  /** text before the URL, e.g. the HTTP method */
  urlPrefix: string
  /** HTTP header with the secret, e.g. 'X-Job-Secret' */
  header: string
}>()

const secret = defineModel<string>({ required: true })
const visible = ref(false)
const copied = ref<'' | 'ok' | 'failed'>('')

const MASK = '••••••••'

/** absolute URL as the job calls it */
const url = computed(() => new URL(backendUrl(props.urlPath), window.location.href).href)
/** the header with the secret, masked while hidden */
const headerLine = computed(() => `${props.header}: ${visible.value ? secret.value.trim() : MASK}`)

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
      <AppIcon :name="visible ? 'eyeOff' : 'eye'" :size="18" />
    </button>
    <button type="button" class="btn btn-outline-secondary" title="kopieren" aria-label="kopieren"
            :disabled="!secret.trim()" @click="copy">
      <AppIcon name="copy" :size="18" />
    </button>
    <button type="button" class="btn btn-outline-secondary" title="neu erzeugen" aria-label="neu erzeugen"
            @click="generate">
      <AppIcon name="refresh" :size="18" />
    </button>
    <div class="invalid-feedback">{{ invalidText }}</div>
  </div>
  <div class="form-text text-break">
    <span v-if="copied === 'ok'" class="text-success me-2">Kopiert.</span>
    <span v-else-if="copied === 'failed'" class="text-danger me-2">
      Kopieren nicht möglich, bitte anzeigen und von Hand kopieren.
    </span>
    {{ urlPrefix }} {{ url }}, Header <code class="text-break">{{ headerLine }}</code>
  </div>
</template>
