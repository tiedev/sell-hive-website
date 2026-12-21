<script setup lang="ts">
import AppIcon from './AppIcon.vue'
import type { IconName } from '../icons'

// content of a button: icon on the left, then the text; on a narrow screen only the icon (the text stays for screen
// readers, the button should have it as title for the tooltip)
defineProps<{ icon: IconName; label: string }>()
</script>

<template>
  <span class="icon-label">
    <AppIcon :name="icon" />
    <span class="icon-label-text">{{ label }}</span>
  </span>
</template>

<style scoped>
.icon-label {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  white-space: nowrap;
}

/* narrow screens (below Bootstrap sm): only the icon, the text visually hidden */
@media (max-width: 575.98px) {
  .icon-label-text {
    position: absolute;
    width: 1px;
    height: 1px;
    padding: 0;
    margin: -1px;
    overflow: hidden;
    clip: rect(0, 0, 0, 0);
    white-space: nowrap;
    border: 0;
  }
}
</style>
