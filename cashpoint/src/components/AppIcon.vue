<script setup lang="ts">
import { computed } from 'vue'
import { icons, type IconName } from '../icons'

// self-drawn line icon (24 x 24, inline SVG), decoration only (the button has its text); like the website
const props = withDefaults(defineProps<{
  name: IconName
  /** px */
  size?: number
}>(), { size: 20 })

const icon = computed(() => icons[props.name])
</script>

<template>
  <svg class="app-icon" viewBox="0 0 24 24" :width="size" :height="size" :stroke="icon.color ?? 'currentColor'"
       aria-hidden="true">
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
