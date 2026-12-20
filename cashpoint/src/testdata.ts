import type { Item } from './types'

/** an item of the website for tests */
export function item(id: number, changes: Partial<Item> = {}): Item {
  return {
    id, barcode_id: `I${id}`, seller: 1, name: `Spiel ${id}`, publisher: null, price: 500,
    labeled: true, transfered: true, sold: false, donation: false, multi_sale: false, ...changes,
  }
}
