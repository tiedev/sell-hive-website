<script setup lang="ts">
import { onMounted, ref } from 'vue'

/** size: wider dialog (Bootstrap modal-lg / modal-xl), the body scrolls if it is too high */
defineProps<{ title: string; size?: 'lg' | 'xl' }>()
const emit = defineEmits<{ close: []; enter: [] }>()

const dialog = ref<HTMLElement>()

onMounted(() => dialog.value?.focus())

function onKeydown(event: KeyboardEvent): void {
  if (event.key === 'Escape') {
    emit('close')
  } else if (event.key === 'Enter' && !(event.target instanceof HTMLTextAreaElement)
    // a button (or an element acting as one) handles Enter itself, e.g. "abbrechen" must not save
    && !(event.target instanceof HTMLButtonElement) && !(event.target as Element | null)?.closest?.('[role="button"]')) {
    event.preventDefault()
    emit('enter')
  }
}
</script>

<template>
  <Teleport to="body">
    <div ref="dialog" class="modal d-block" tabindex="-1" role="dialog" aria-modal="true"
         @keydown="onKeydown" @click.self="emit('close')">
      <div class="modal-dialog" :class="size ? `modal-${size} modal-dialog-scrollable` : ''" role="document">
        <div class="modal-content">
          <div class="modal-header">
            <h4 class="modal-title fs-5">{{ title }}</h4>
            <button type="button" class="btn-close" aria-label="schließen" @click="emit('close')"></button>
          </div>
          <div class="modal-body">
            <slot></slot>
          </div>
          <div v-if="$slots.footer" class="modal-footer">
            <slot name="footer"></slot>
          </div>
        </div>
      </div>
    </div>
    <div class="modal-backdrop show"></div>
  </Teleport>
</template>
