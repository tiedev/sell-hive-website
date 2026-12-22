import type { PrintSettings } from './types'

/** A4 in mm, as the label PDF (backend: UserLabelPdf) */
export const PAGE_WIDTH = 210
export const PAGE_HEIGHT = 297
/** labels on a sheet: 3 columns, 9 rows (backend: UserLabelPdf::ITEMS_PER_ROW / ITEMS_PER_COLUMN) */
export const COLUMNS = 3
export const ROWS = 9

export interface Rect {
  x: number
  y: number
  width: number
  height: number
}

export interface LabelLayout {
  labels: Rect[]
  /** right and bottom edge of the last label */
  right: number
  bottom: number
  /** labels reach beyond the sheet */
  overflow: boolean
}

/** values from the form or the backend (numbers, numeric strings or empty) as numbers, empty / invalid as 0 */
export function numericSettings(settings: Record<keyof PrintSettings, unknown>): PrintSettings {
  const num = (value: unknown) => {
    const n = Number(value)
    return Number.isFinite(n) ? n : 0
  }
  return {
    page_init_x: num(settings.page_init_x),
    page_init_y: num(settings.page_init_y),
    label_space_x: num(settings.label_space_x),
    label_space_y: num(settings.label_space_y),
    label_width: num(settings.label_width),
    label_height: num(settings.label_height),
  }
}

/** position of the labels on the sheet, the same way as the label PDF computes them (UserLabelPdf::x / y) */
export function labelLayout(s: PrintSettings): LabelLayout {
  const labels: Rect[] = []
  for (let row = 0; row < ROWS; row++) {
    for (let column = 0; column < COLUMNS; column++) {
      labels.push({
        x: s.page_init_x + column * (s.label_space_x + s.label_width),
        y: s.page_init_y + row * (s.label_space_y + s.label_height),
        width: s.label_width,
        height: s.label_height,
      })
    }
  }
  const right = s.page_init_x + COLUMNS * s.label_width + (COLUMNS - 1) * s.label_space_x
  const bottom = s.page_init_y + ROWS * s.label_height + (ROWS - 1) * s.label_space_y
  // rounded to 0.01 mm against floating point noise
  const round = (n: number) => Math.round(n * 100) / 100
  return { labels, right: round(right), bottom: round(bottom), overflow: round(right) > PAGE_WIDTH || round(bottom) > PAGE_HEIGHT }
}

export interface LabelPlan {
  /** text on each label of the first sheet: "" = stays empty (before the start position or no item left) */
  texts: string[]
  /** labels in all */
  labels: number
  /** sheets in all (the first one from the start position) */
  sheets: number
}

/**
 * Labels for the items not labeled yet, from the start position on (0 = top left), "multiplier" labels per item,
 * the same order as the label PDF: row by row.
 */
export function labelPlan(items: number, multiplier: number, start: number): LabelPlan {
  const perSheet = COLUMNS * ROWS
  const labels = Math.max(0, items) * multiplier
  const texts = Array.from({ length: perSheet }, (_, i) => {
    const used = i - start
    return used >= 0 && used < labels ? `Spiel ${Math.trunc(used / multiplier) + 1}` : ''
  })
  const sheets = labels === 0 ? 0 : Math.ceil((start + labels) / perSheet)
  return { texts, labels, sheets }
}

/** a length in mm as entered: digits with comma or point ("14,5", "14.5", ",5"); null if it is no number */
export function parseMm(text: string): number | null {
  const trimmed = text.trim()
  if (!/^(\d+([.,]\d*)?|[.,]\d+)$/.test(trimmed)) {
    return null
  }
  return Number(trimmed.replace(',', '.'))
}

/** a length in mm for the form: one decimal with comma, also ",0" ("8,0", "14,5") */
export function formatMm(value: number): string {
  return value.toFixed(1).replace('.', ',')
}
