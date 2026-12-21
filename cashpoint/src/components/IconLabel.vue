<script setup lang="ts">
import AppIcon from './AppIcon.vue'
import type { IconName } from '../icons'

// content of a button: icon on the left, then the text; on a narrow screen only the icon (the text stays for screen
// readers, the button should have it as title for the tooltip) unless keepText is set
withDefaults(defineProps<{
  icon: IconName
  label: string
  /** px of the icon */
  size?: number
  /** the text is shown on narrow screens as well (wide buttons) */
  keepText?: boolean
}>(), { size: 20, keepText: false })
</script>

<template>
  <span class="icon-label">
    <AppIcon :name="icon" :size="size" />
    <span class="icon-label-text" :class="{ 'keep-text': keepText }">{{ label }}</span>
  </span>
</template>

<style scoped>
/*
 * a flex box of the height of a text line, the icon centered in it: as an inline box the icon would sit on the
 * baseline of the text (space of the descenders below it), i.e. a bit too high, above all without the text
 */
.icon-label {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 0.4rem;
  min-height: 1.5em;
  white-space: nowrap;
}

/* narrow screens (below Bootstrap sm): only the icon, the text visually hidden */
@media (max-width: 575.98px) {
  .icon-label-text:not(.keep-text) {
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
