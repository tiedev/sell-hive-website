<script setup lang="ts">
// A4 sheet with the labels to scale. Dialog "Ausrichtung anpassen": the value of the focused field is highlighted;
// dialog "Etiketten generieren": the text of each label, a click on a label chooses the start position
import { computed } from 'vue'
import { COLUMNS, labelLayout, PAGE_HEIGHT, PAGE_WIDTH, ROWS } from '../labelLayout'
import type { PrintSettings } from '../types'

const props = withDefaults(defineProps<{
  settings: PrintSettings
  focused?: keyof PrintSettings | null
  /** text on each label ("" = empty) */
  texts?: string[]
  /** labels before it are used already (start position); with it the labels can be clicked */
  start?: number | null
}>(), { focused: null, texts: () => [], start: null })

const emit = defineEmits<{ select: [index: number] }>()

const layout = computed(() => labelLayout(props.settings))
const first = computed(() => layout.value.labels[0])
const s = computed(() => props.settings)
/** gaps of 0.3 mm would be invisible: highlighted at least this wide (mm) */
const MIN_GAP = 1.5

function mm(value: number): string {
  return `${String(Math.round(value * 10) / 10).replace('.', ',')} mm`
}

/** gaps between the columns / rows, centered on the real gap */
const columnGaps = computed(() => Array.from({ length: COLUMNS - 1 }, (_, i) => {
  const width = Math.max(s.value.label_space_x, MIN_GAP)
  const x = layout.value.labels[i].x + s.value.label_width + (s.value.label_space_x - width) / 2
  return { x, width }
}))
const rowGaps = computed(() => Array.from({ length: ROWS - 1 }, (_, i) => {
  const height = Math.max(s.value.label_space_y, MIN_GAP)
  const y = layout.value.labels[i * COLUMNS].y + s.value.label_height + (s.value.label_space_y - height) / 2
  return { y, height }
}))
const contentHeight = computed(() => layout.value.bottom - s.value.page_init_y)
const contentWidth = computed(() => layout.value.right - s.value.page_init_x)
</script>

<template>
  <svg class="label-sheet" :viewBox="`-6 -6 ${PAGE_WIDTH + 12} ${PAGE_HEIGHT + 12}`" role="img"
       :aria-label="`A4-Blatt mit ${COLUMNS * ROWS} Etiketten`">
    <defs>
      <marker id="labelSheetArrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="4" markerHeight="4"
              orient="auto-start-reverse">
        <path d="M0 0L10 5L0 10z" class="highlight-fill" />
      </marker>
    </defs>

    <!-- sheet and labels -->
    <rect x="0" y="0" :width="PAGE_WIDTH" :height="PAGE_HEIGHT" class="sheet" />
    <!-- Enter / Space only choose the start position: .stop, so that Enter does not reach the dialog (generate) -->
    <g v-for="(label, i) in layout.labels" :key="i" :class="{ selectable: start !== null }"
       :role="start !== null ? 'button' : undefined" :tabindex="start !== null ? 0 : undefined"
       :aria-label="start !== null ? `Start bei Etikett ${i + 1}` : undefined"
       :aria-pressed="start !== null ? i === start : undefined"
       @click="start !== null && emit('select', i)"
       @keydown.enter.space.prevent.stop="start !== null && emit('select', i)">
      <rect :x="label.x" :y="label.y" :width="label.width" :height="label.height" rx="1" class="label" :class="{
        outside: label.x + label.width > PAGE_WIDTH || label.y + label.height > PAGE_HEIGHT,
        used: start !== null && i < start, filled: !!texts[i], first: start !== null && i === start }" />
      <text v-if="texts[i]" :x="label.x + label.width / 2" :y="label.y + label.height / 2 + 2.5"
            text-anchor="middle" class="label-text">{{ texts[i] }}</text>
      <!-- used already: crossed out -->
      <path v-else-if="start !== null && i < start" class="used-cross"
            :d="`M${label.x + 4} ${label.y + 4}L${label.x + label.width - 4} ${label.y + label.height - 4}`
              + `M${label.x + label.width - 4} ${label.y + 4}L${label.x + 4} ${label.y + label.height - 4}`" />
    </g>

    <!-- distance to the left edge of the sheet -->
    <g v-if="focused === 'page_init_x'">
      <rect x="0" y="0" :width="s.page_init_x" :height="PAGE_HEIGHT" class="area" />
      <line x1="0" :x2="s.page_init_x" :y1="first.y + first.height / 2" :y2="first.y + first.height / 2"
            class="dimension" marker-start="url(#labelSheetArrow)" marker-end="url(#labelSheetArrow)" />
      <text :x="s.page_init_x + 2" :y="first.y + first.height / 2 + 3" class="value">{{ mm(s.page_init_x) }}</text>
    </g>

    <!-- distance to the top edge of the sheet -->
    <g v-if="focused === 'page_init_y'">
      <rect x="0" y="0" :width="PAGE_WIDTH" :height="s.page_init_y" class="area" />
      <line y1="0" :y2="s.page_init_y" :x1="first.x + first.width / 2" :x2="first.x + first.width / 2"
            class="dimension" marker-start="url(#labelSheetArrow)" marker-end="url(#labelSheetArrow)" />
      <text :x="first.x + first.width / 2 + 3" :y="s.page_init_y + 8" class="value">{{ mm(s.page_init_y) }}</text>
    </g>

    <!-- horizontal distance between the labels -->
    <g v-if="focused === 'label_space_x'">
      <rect v-for="(gap, i) in columnGaps" :key="i" :x="gap.x" :y="s.page_init_y" :width="gap.width"
            :height="contentHeight" class="gap" />
      <text :x="columnGaps[0].x + columnGaps[0].width / 2" :y="s.page_init_y - 2" class="value"
            text-anchor="middle">{{ mm(s.label_space_x) }}</text>
    </g>

    <!-- vertical distance between the labels -->
    <g v-if="focused === 'label_space_y'">
      <rect v-for="(gap, i) in rowGaps" :key="i" :x="s.page_init_x" :y="gap.y" :width="contentWidth"
            :height="gap.height" class="gap" />
      <text :x="s.page_init_x + contentWidth / 2" :y="rowGaps[0].y - 2" class="value"
            text-anchor="middle">{{ mm(s.label_space_y) }}</text>
    </g>

    <!-- size of a label -->
    <g v-if="focused === 'label_height'">
      <rect :x="first.x" :y="first.y" :width="first.width" :height="first.height" rx="1" class="label-active" />
      <line :x1="first.x + 8" :x2="first.x + 8" :y1="first.y" :y2="first.y + first.height" class="dimension"
            marker-start="url(#labelSheetArrow)" marker-end="url(#labelSheetArrow)" />
      <text :x="first.x + 11" :y="first.y + first.height / 2 + 3" class="value">{{ mm(s.label_height) }}</text>
    </g>
    <g v-if="focused === 'label_width'">
      <rect :x="first.x" :y="first.y" :width="first.width" :height="first.height" rx="1" class="label-active" />
      <line :x1="first.x" :x2="first.x + first.width" :y1="first.y + first.height / 2"
            :y2="first.y + first.height / 2" class="dimension" marker-start="url(#labelSheetArrow)"
            marker-end="url(#labelSheetArrow)" />
      <text :x="first.x + first.width / 2" :y="first.y + first.height / 2 - 3" class="value"
            text-anchor="middle">{{ mm(s.label_width) }}</text>
    </g>
  </svg>
</template>

<style scoped>
.label-sheet {
  width: 100%;
  height: auto;
  display: block;
}

.sheet {
  fill: #fff;
  stroke: var(--bs-border-color);
  stroke-width: 0.8;
}

.label {
  fill: var(--bs-tertiary-bg);
  stroke: var(--bs-secondary-color);
  stroke-width: 0.4;
}

.label.filled {
  fill: var(--bs-primary-bg-subtle);
  stroke: var(--bs-primary);
}

.label.used {
  fill: var(--bs-secondary-bg);
}

.label.first {
  stroke-width: 1.2;
}

.used-cross {
  stroke: var(--bs-secondary-color);
  stroke-width: 0.5;
  opacity: 0.5;
}

.label-text {
  fill: var(--bs-primary-text-emphasis);
  font-size: 7px;
  pointer-events: none;
}

.selectable {
  cursor: pointer;
  outline: none;
}

.selectable:hover .label,
.selectable:focus-visible .label {
  stroke: var(--bs-primary);
  stroke-width: 1.2;
}

.label.outside {
  fill: var(--bs-danger-bg-subtle);
  stroke: var(--bs-danger);
}

.area {
  fill: var(--bs-primary);
  opacity: 0.15;
}

.gap {
  fill: var(--bs-primary);
  opacity: 0.7;
}

.label-active {
  fill: var(--bs-primary-bg-subtle);
  stroke: var(--bs-primary);
  stroke-width: 1;
}

.dimension {
  stroke: var(--bs-primary);
  stroke-width: 0.8;
}

.highlight-fill {
  fill: var(--bs-primary);
}

.value {
  fill: var(--bs-primary);
  font-size: 8px;
  font-weight: 600;
  /* white outline: readable on the labels */
  paint-order: stroke;
  stroke: #fff;
  stroke-width: 3px;
}
</style>
