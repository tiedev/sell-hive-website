<script setup lang="ts">
import { computed } from 'vue'
import { icons, type IconName } from '../icons'

// self-drawn line icon (24 x 24, inline SVG); with a title it is an image with a tooltip, otherwise decoration
const props = withDefaults(defineProps<{
  name: IconName
  /** tooltip and name for screen readers; without it the icon is hidden from screen readers */
  title?: string
  /** grey: state not reached yet / switched off */
  inactive?: boolean
  /** px */
  size?: number
}>(), { title: undefined, inactive: false, size: 24 })

const icon = computed(() => icons[props.name])
const color = computed(() => (props.inactive ? '#ced4da' : icon.value.color ?? 'currentColor'))
</script>

<template>
  <svg class="app-icon" viewBox="0 0 24 24" :width="size" :height="size" :stroke="color"
       :role="title ? 'img' : undefined" :aria-label="title" :aria-hidden="title ? undefined : 'true'">
    <title v-if="title">{{ title }}</title>
    <!-- static markup from icons.ts, no user input -->
    <g v-html="icon.svg" />
  </svg>
</template>

<style scoped>
.app-icon {
  fill: none;
  stroke-width: 2;
  stroke-linecap: round;
  stroke-linejoin: round;
  vertical-align: middle;
  flex-shrink: 0;
}
</style>
