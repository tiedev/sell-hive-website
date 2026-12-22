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
