/** formats of the cashpoint endpoints of the website (group "cashpoint" in the API documentation, /api) */

/** GET /backend/cashpoint/export/items/{secret}; prices in cent */
export interface Item {
  id: number
  barcode_id: string // id with the prefix of the year, as printed in the barcode of the label
  seller: number // id of the seller
  name: string
  publisher: string | null
  price: number
  labeled: boolean
  transfered: boolean
  sold: boolean
  donation: boolean // the cashpoint may report a donation with a sale
  multi_sale: boolean // can be sold more than once
}

/** GET /backend/cashpoint/export/sellers/{secret} */
export interface Seller {
  id: number
  barcode_id: string
  name: string
}

/** GET /backend/cashpoint/self/{secret} */
export interface SelfInfo {
  cashpoint: { id: number; name: string }
  card_payment: boolean // SumUp configured and a Solo assigned to the cashpoint
}

export type SaleResult = 'sold' | 'already_sold' | 'reserved' | 'unknown' | 'invalid' | 'donation_denied'

/** an item of a sale; donation in cent (0: none) */
export interface SaleEntry {
  id: number
  donation: number
}

/** answer of POST /backend/cashpoint/confirm/sold/{secret} */
export interface SoldAnswer {
  items: Record<SaleResult, number>
  results: { id: number | string; item_id: number | null; result: SaleResult }[]
  donation: number
  timestamp: number
  repeated?: boolean // reported before with the same client_sale_id, nothing booked now
}

export type PaymentStatus = 'pending' | 'successful' | 'failed' | 'error'

/** card payment at the SumUp Solo (POST/GET/DELETE /backend/cashpoint/payment/{secret}[/{id}]) */
export interface Payment {
  id: number
  status: PaymentStatus
  amount: number
  donation: number
  failure_reason: string | null
  transaction_code: string | null
  created_at: string
  items: SaleEntry[]
  sale?: Record<SaleResult, number>
}

/** a sale of this cashpoint as kept on the device (page "Verlauf") */
export interface LocalSale {
  /** id of the sale (client_sale_id): the website books a sale reported again only once */
  id: string
  /** unix timestamp of the sale at the cashpoint */
  soldAt: number
  payment: 'cash' | 'card'
  /** queued: sold while offline, not yet sent; sent: booked by the website; rejected: refused by the website */
  state: 'queued' | 'sent' | 'rejected'
  /** the items as shown at the time of the sale */
  lines: SaleLine[]
  /** cent: prices and donations of the items charged */
  total: number
  /** result of each item from the website (same order as lines), once sent */
  results?: SaleResult[]
  transactionCode?: string | null
  error?: string
}

export type TransferResult = 'transfered' | 'already_transfered' | 'unknown' | 'invalid'

/** answer of POST /backend/cashpoint/confirm/transfer/{secret} */
export interface TransferAnswer {
  item_ids: Record<TransferResult, number>
  results: { id: number | string; result: TransferResult }[]
  timestamp: number
}

/** an acceptance of items handed over by a seller (page "Annahme"), as kept on the device */
export interface LocalTransfer {
  /** local id */
  id: string
  /** unix timestamp of the acceptance at the cashpoint */
  at: number
  /** queued: accepted while offline, not yet sent; sent: reported to the website; rejected: refused by it */
  state: 'queued' | 'sent' | 'rejected'
  lines: TransferLine[]
  /** result of each item from the website (same order as lines), once sent */
  results?: TransferResult[]
  error?: string
}

/** an item of an acceptance */
export interface TransferLine {
  id: number
  barcodeId: string
  name: string
  sellerName: string
}

/** an item in the cart or in a sale */
export interface SaleLine {
  id: number
  barcodeId: string
  name: string
  sellerName: string
  price: number
  donation: number
}
