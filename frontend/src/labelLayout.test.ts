import { describe, expect, it } from 'vitest'
import { labelLayout, numericSettings } from './labelLayout'

// defaults of the backend (SellerPrintSettings)
const defaults = {
  page_init_x: 8, page_init_y: 14.5, label_space_x: 2.5, label_space_y: 0.3, label_width: 63.5, label_height: 29,
}

describe('label layout', () => {
  it('3 x 9 labels like the label PDF', () => {
    const layout = labelLayout(defaults)
    expect(layout.labels).toHaveLength(27)
    expect(layout.labels[0]).toEqual({ x: 8, y: 14.5, width: 63.5, height: 29 })
    // second column, second row
    expect(layout.labels[4].x).toBeCloseTo(8 + 63.5 + 2.5)
    expect(layout.labels[4].y).toBeCloseTo(14.5 + 29 + 0.3)
  })

  it('defaults fit on the sheet', () => {
    expect(labelLayout(defaults)).toMatchObject({ right: 203.5, bottom: 277.9, overflow: false })
  })

  it('too wide or too high: overflow', () => {
    expect(labelLayout({ ...defaults, page_init_x: 15 }).overflow).toBe(true)
    expect(labelLayout({ ...defaults, label_space_y: 3 }).overflow).toBe(true)
  })

  it('numbers from strings of the backend, empty fields as 0', () => {
    expect(numericSettings({ ...defaults, page_init_y: '14.5', label_space_x: '' })).toMatchObject({
      page_init_y: 14.5, label_space_x: 0,
    })
  })
})
