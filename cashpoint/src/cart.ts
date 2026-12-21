import type { Item, LocalSale, LocalTransfer, SaleEntry, SaleLine, SaleResult, Seller, TransferLine, TransferResult } from './types'

/** the item id of a scanned or typed code: "I211" (barcode of the label, prefix of the year) or "211" */
export function idOfCode(code: string): number | null {
  const match = /^[A-Za-z]?(\d{1,9})$/.exec(code.trim())
  if (match === null) {
    return null
  }
  const id = Number(match[1])
  return id > 0 ? id : null
}

/** items and sellers of the website, as kept on the device */
export class Catalog {
  private readonly byId = new Map<number, Item>()
  private readonly sellerNames = new Map<number, string>()

  constructor(items: Item[], sellers: Seller[]) {
    for (const item of items) {
      this.byId.set(item.id, item)
    }
    for (const seller of sellers) {
      this.sellerNames.set(seller.id, seller.name)
    }
  }

  get size(): number {
    return this.byId.size
  }

  item(id: number): Item | undefined {
    return this.byId.get(id)
  }

  sellerName(item: Item): string {
    return this.sellerNames.get(item.seller) ?? `Verkäufer ${item.seller}`
  }

  /** all items of the seller, by id */
  itemsOfSeller(sellerId: number): Item[] {
    return [...this.byId.values()].filter((item) => item.seller === sellerId).sort((a, b) => a.id - b.id)
  }

  transferLineOf(item: Item): TransferLine {
    const { id, barcodeId, name, sellerName } = this.lineOf(item)
    return { id, barcodeId, name, sellerName }
  }

  lineOf(item: Item, donation = 0): SaleLine {
    return {
      id: item.id,
      barcodeId: item.barcode_id,
      name: item.publisher ? `${item.name} (${item.publisher})` : item.name,
      sellerName: this.sellerName(item),
      price: item.price,
      donation,
    }
  }
}

/** why an item can not be put into the cart */
export type AddProblem = 'invalid_code' | 'unknown' | 'already_sold' | 'in_cart'

export const addProblemTexts: Record<AddProblem, string> = {
  invalid_code: 'Kein gültiger Code (z. B. I211 oder 211).',
  unknown: 'Unbekannter Artikel.',
  already_sold: 'Der Artikel ist bereits verkauft.',
  in_cart: 'Der Artikel ist schon im Warenkorb.',
}

/** ids of the items sold while offline and not yet sent (not multi_sale): they count as sold on this device */
export function queuedItemIds(sales: LocalSale[]): Set<number> {
  const ids = new Set<number>()
  for (const sale of sales) {
    if (sale.state === 'queued') {
      sale.lines.forEach((line) => ids.add(line.id))
    }
  }
  return ids
}

/** the item counts as sold on this device: sold according to the website, or sold while offline */
export function isSoldHere(item: Item, queued: Set<number>): boolean {
  return !item.multi_sale && (item.sold || queued.has(item.id))
}

/** null: the item can be put into the cart */
export function problemOfAdd(item: Item | undefined, cart: SaleLine[], queued: Set<number>): AddProblem | null {
  if (item === undefined) {
    return 'unknown'
  }
  if (isSoldHere(item, queued)) {
    return 'already_sold'
  }
  if (!item.multi_sale && cart.some((line) => line.id === item.id)) {
    return 'in_cart'
  }
  return null
}

/** cent: prices and donations */
export function totalOf(lines: SaleLine[]): number {
  return lines.reduce((sum, line) => sum + line.price + line.donation, 0)
}

/** cent: prices and donations of the lines the website sold (all, as long as there are no results) */
export function chargedTotal(lines: SaleLine[], results?: SaleResult[]): number {
  return totalOf(results === undefined ? lines : lines.filter((_, index) => results[index] === 'sold'))
}

export function entriesOf(lines: SaleLine[]): SaleEntry[] {
  return lines.map((line) => ({ id: line.id, donation: line.donation }))
}

/** results of the website: the sale has items that were not sold */
export function hasProblems(sale: LocalSale): boolean {
  return sale.results !== undefined && sale.results.some((result) => result !== 'sold')
}

export const resultTexts: Record<SaleResult, string> = {
  sold: 'verkauft',
  already_sold: 'war bereits verkauft',
  reserved: 'in einer Kartenzahlung an einer anderen Kasse',
  unknown: 'unbekannter Artikel',
  invalid: 'ungültige Angabe',
  donation_denied: 'Spende nicht erlaubt',
}

// --- acceptance of handed over items (page "Annahme") ------------------------------------------------------

/** ids of the items accepted while offline and not yet sent: they count as accepted on this device */
export function queuedTransferIds(transfers: LocalTransfer[]): Set<number> {
  const ids = new Set<number>()
  for (const transfer of transfers) {
    if (transfer.state === 'queued') {
      transfer.lines.forEach((line) => ids.add(line.id))
    }
  }
  return ids
}

/** the item counts as accepted on this device: transfered according to the website, or accepted while offline */
export function isAcceptedHere(item: Item, queued: Set<number>): boolean {
  return item.transfered || queued.has(item.id)
}

/** state of an item at the acceptance: open (can be accepted), accepted (before or offline here), sold */
export type AcceptState = 'open' | 'accepted' | 'sold'

export function acceptStateOf(item: Item, queued: Set<number>): AcceptState {
  if (isAcceptedHere(item, queued)) {
    return 'accepted'
  }
  return item.sold ? 'sold' : 'open'
}

/** the seller matches the search: number (id, also with the prefix of the year) or part of the name */
export function sellerMatches(seller: Seller, search: string): boolean {
  const text = search.trim().toLowerCase()
  if (text === '') {
    return true
  }
  const id = idOfCode(text)
  if (id !== null) {
    return String(seller.id).startsWith(String(id))
  }
  return seller.name.toLowerCase().includes(text)
}

export const transferResultTexts: Record<TransferResult, string> = {
  transfered: 'angenommen',
  already_transfered: 'war bereits angenommen',
  unknown: 'unbekannter Artikel',
  invalid: 'ungültige Angabe',
}

/** results of the website: items that were not accepted now (already_transfered is fine) */
export function transferProblems(transfer: LocalTransfer): number {
  return transfer.results?.filter((result) => result === 'unknown' || result === 'invalid').length ?? 0
}

/** cent from a text in euro ("1,50", "1.5", "2"); null: no valid amount */
/** euro: quick buttons for the donation of an item */
export const donationQuickAmounts = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 15, 20]

export function centsOf(text: string): number | null {
  const normalized = text.trim().replace(',', '.')
  if (normalized === '') {
    return 0
  }
  if (!/^\d{1,5}(\.\d{1,2})?$/.test(normalized)) {
    return null
  }
  return Math.round(Number(normalized) * 100)
}

// --- search of the items (page "Suche") -------------------------------------------------------------------

/** progress of an item on this device; sold and accepted while offline count */
export type ItemStatus = 'created' | 'labeled' | 'transfered' | 'sold'

export function itemStatusOf(item: Item, queuedSold: Set<number>, queuedAccepted: Set<number>): ItemStatus {
  if (item.sold || queuedSold.has(item.id)) {
    return 'sold'
  }
  if (isAcceptedHere(item, queuedAccepted)) {
    return 'transfered'
  }
  return item.labeled ? 'labeled' : 'created'
}

/** the states in the order they are reached (sorting by status) */
export const itemStatusOrder: ItemStatus[] = ['created', 'labeled', 'transfered', 'sold']

export const itemStatusTexts: Record<ItemStatus, { text: string; css: string }> = {
  created: { text: 'eingetragen', css: 'text-bg-light border' },
  labeled: { text: 'etikettiert', css: 'text-bg-secondary' },
  transfered: { text: 'abgegeben', css: 'text-bg-primary' },
  sold: { text: 'verkauft', css: 'text-bg-success' },
}

/** the item matches the search: part of seller number, seller name, item number or code, title, publisher or price */
export function itemMatches(item: Item, sellerName: string, search: string, price: string): boolean {
  const text = search.trim().toLowerCase()
  if (text === '') {
    return true
  }
  return [item.seller, sellerName, item.id, item.barcode_id, item.name, item.publisher, price]
    .some((value) => String(value ?? '').toLowerCase().includes(text))
}
