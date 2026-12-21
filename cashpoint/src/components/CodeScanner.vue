<script setup lang="ts">
// Camera view that reads the codes of the labels continuously (see scanner.ts): emits each new code.
import { onBeforeUnmount, onMounted, ref } from 'vue'
import { codeOfScan, decode, ScanFilter } from '../scanner'

/** raw: the text of the code as it is (e.g. JSON of a QR code), otherwise the code of an item (codeOfScan) */
const props = defineProps<{ raw?: boolean }>()
const emit = defineEmits<{ code: [code: string]; close: [] }>()

/** pause between two reads of the camera image (ms) */
const INTERVAL_MS = 150

const video = ref<HTMLVideoElement | null>(null)
const problem = ref<string | null>(null)
const starting = ref(true)

let stream: MediaStream | null = null
let timer: ReturnType<typeof setTimeout> | undefined
let stopped = false
const filter = new ScanFilter()
const canvas = document.createElement('canvas')
let audio: AudioContext | null = null

onMounted(() => {
  document.addEventListener('visibilitychange', closeWhenHidden)
  start()
})
onBeforeUnmount(() => {
  document.removeEventListener('visibilitychange', closeWhenHidden)
  stop()
})

/** app in the background (Android) or another tab: the camera is released */
function closeWhenHidden() {
  if (document.hidden) {
    emit('close')
  }
}

async function start() {
  if (!navigator.mediaDevices?.getUserMedia) {
    problem.value = window.isSecureContext
      ? 'Dieses Gerät hat keine Kamera.'
      : 'Die Kamera geht nur, wenn die Kasse über https oder localhost geöffnet ist.'
    starting.value = false
    return
  }
  try {
    stream = await navigator.mediaDevices.getUserMedia({
      video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } },
      audio: false,
    })
    if (stopped) {
      stop()
      return
    }
    video.value!.srcObject = stream
    await video.value!.play()
    schedule()
  } catch (error) {
    const name = error instanceof DOMException ? error.name : ''
    problem.value = name === 'NotAllowedError'
      ? 'Der Zugriff auf die Kamera wurde nicht erlaubt.'
      : name === 'NotFoundError' ? 'Keine Kamera gefunden.' : `Die Kamera lässt sich nicht starten (${String(error)}).`
  } finally {
    starting.value = false
  }
}

function stop() {
  stopped = true
  clearTimeout(timer)
  stream?.getTracks().forEach((track) => track.stop())
  stream = null
  audio?.close().catch(() => undefined)
  audio = null
}

function schedule() {
  if (!stopped) {
    timer = setTimeout(read, INTERVAL_MS)
  }
}

async function read() {
  const element = video.value
  try {
    if (element && element.videoWidth > 0) {
      canvas.width = element.videoWidth
      canvas.height = element.videoHeight
      const context = canvas.getContext('2d', { willReadFrequently: true })!
      context.drawImage(element, 0, 0)
      for (const text of await decode(context.getImageData(0, 0, canvas.width, canvas.height))) {
        const code = props.raw ? text.trim() : codeOfScan(text)
        if (code !== '' && filter.accept(code, Date.now())) {
          signal()
          emit('code', code)
        }
      }
    }
  } catch (error) {
    problem.value = `Fehler beim Lesen: ${String(error)}`
  } finally {
    schedule()
  }
}

/** short beep and vibration: the code was read */
function signal() {
  navigator.vibrate?.(60)
  try {
    audio ??= new AudioContext()
    const oscillator = audio.createOscillator()
    const gain = audio.createGain()
    oscillator.frequency.value = 1800
    gain.gain.value = 0.15
    oscillator.connect(gain).connect(audio.destination)
    oscillator.start()
    oscillator.stop(audio.currentTime + 0.08)
  } catch {
    // no sound
  }
}
</script>

<template>
  <div class="scanner mb-3">
    <div class="position-relative bg-dark rounded overflow-hidden">
      <video ref="video" class="w-100 d-block" muted playsinline></video>
      <div class="scan-line"></div>
      <button type="button" class="btn btn-light btn-sm position-absolute top-0 end-0 m-2" @click="emit('close')">
        Scanner schließen
      </button>
      <div v-if="starting" class="position-absolute top-50 start-50 translate-middle text-white">Kamera startet …</div>
    </div>
    <div v-if="problem" class="alert alert-danger py-2 mt-2 mb-0">{{ problem }}</div>
    <div v-else class="form-text">
      {{ raw ? 'QR-Code der Kasse (Seite „Kassen“ der Website) vor die Kamera halten.'
        : 'Strichcode oder QR-Code des Etiketts vor die Kamera halten.' }}
    </div>
  </div>
</template>

<style scoped>
.scanner video {
  max-height: 40vh;
  object-fit: cover;
  min-height: 8rem;
}

.scan-line {
  position: absolute;
  left: 10%;
  right: 10%;
  top: 50%;
  border-top: 2px solid rgba(255, 64, 64, 0.8);
  pointer-events: none;
}
</style>
