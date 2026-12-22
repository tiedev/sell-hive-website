// data structures of the REST API (see /api, swagger)

export type ItemState = 'created' | 'labeled' | 'transfered' | 'sold'

export interface Item {
  id: number
  barcode_id: string
  seller: number
  name: string
  publisher: string | null
  price: number // in cent
  labeled: boolean
  transfered: boolean
  sold: boolean // sold at least once
  state: ItemState
  donation: boolean // the cashpoint may report a donation with a sale
  multi_sale: boolean // can be sold more than once
}

export interface ItemInput {
  name: string
  publisher: string
  price: number // in cent
  donation?: boolean // only if enabled for the seller
  multi_sale?: boolean // only if enabled for the seller
}

/** answer of create / edit item: field name -> 'invalid' for each invalid field */
export interface ItemSaveResult {
  valid: boolean
  item?: Item
  name?: 'invalid'
  publisher?: 'invalid'
  price?: 'invalid'
  donation?: 'invalid'
  multi_sale?: 'invalid'
  limit?: 'invalid'
}

export interface ItemCount {
  all: number
  labeled: number
  transfered: number
  sold: number
}

export interface SellerLimit {
  current: number
  requested: number | null
}

/** settings from the 'context' section of the backend configuration */
/** settings for the frontend (GET /backend/configuration/context, managed by the admin on the page "Einstellungen") */
export interface AppConfig {
  online: boolean // false: only a notice and the login for the admin
  enableRegistration: boolean
  startTitle: string // title of the start page
  // notices below the title (red, yellow, green, blue box): shown or not, HTML like startText
  noticeError: boolean
  noticeErrorText: string
  noticeWarning: boolean
  noticeWarningText: string
  noticeSuccess: boolean
  noticeSuccessText: string
  noticeInfo: boolean
  noticeInfoText: string
  startText: string // text of the start page: HTML cleaned by the backend (whitelist), {sofortfreigabe} replaced
  sellerLimitMaxStep: number // maximum desired number of items on the registration
  sellerLimitAutoAccept: number // limit granted at once on the registration
  itemPriceMin: number | null // cent, null: no limit
  itemPriceMax: number | null
}

export interface AuthState {
  authenticated: boolean
  admin: boolean
  donation_enabled?: boolean // only for a seller
  multi_sale_enabled?: boolean // only for a seller
  profile_complete?: boolean // only for a seller: name, address and IBAN entered
  admin_as_seller?: boolean // only for a seller: the admin is logged in as this seller (can go back to the admin)
}

export interface LoginResult {
  login: boolean
  admin: boolean
  mail?: 'valid'
}

export interface RegisterInput {
  mail: string
  limit: string
  contract: boolean
}

export interface RegisterResult {
  valid: boolean
  saved: boolean
  mailed: boolean
  mail?: 'invalid' | 'exists'
  limit?: 'invalid'
  contract?: 'invalid'
}

export interface PrintSettings {
  page_init_x: number
  page_init_y: number
  label_space_x: number
  label_space_y: number
  label_width: number
  label_height: number
}

export type PrintSettingsResult = { valid: boolean } & Partial<Record<keyof PrintSettings, 'invalid'>>

export interface PdfResult {
  valid?: boolean
  path?: string
}

/** PHP DateTime as serialized by json_encode */
export interface PhpDateTime {
  date: string
  timezone_type: number
  timezone: string
}

export interface ItemCounts {
  created: number
  labeled: number
  transfered: number
  sold: number
}

export interface SellerDetails {
  last_name: string | null // null until entered by the seller
  first_name: string | null
  mail: string
  limit: number
  limit_till: PhpDateTime | null
  limit_request: number
  donation_enabled: boolean
  multi_sale_enabled: boolean
  listing_fee_percent: number // 100 = normal
  count_items: ItemCounts
}

export interface SellerList {
  details: Record<string, SellerDetails>
  sum: {
    limits: { actual: number; requested: number }
    items: ItemCounts
  }
}

export interface Seller {
  id: number
  last_name: string | null
  first_name: string | null
  mail: string
  limit: number
  limit_till: PhpDateTime | null
  limit_request: number
  donation_enabled: boolean
  multi_sale_enabled: boolean
  listing_fee_percent: number // listing fees in percent of the fee rules, 100 = normal
  street: string | null
  house_number: string | null
  zip: string | null
  city: string | null
  iban: string | null
  account_holder: string | null // optional: holder of the account if not the seller
  profile_complete: boolean
}

export interface SellerEditInput {
  limitRequest: number
  limit: number
  limitTill: string | null // yyyy-mm-dd
  donationEnabled: boolean
  multiSaleEnabled: boolean
  listingFeePercent: number // 0 to 500
}

export interface SellerEditResult {
  valid: boolean
  limit_changed: boolean
  mailed: boolean
  seller: {
    limit_request: number
    limit: number
    limit_till: PhpDateTime | null
    donation_enabled: boolean
    multi_sale_enabled: boolean
    listing_fee_percent: number
  }
}

/** listing: fee for every item (Einstellgebühr), sale: fee for sold items only (Verkaufsgebühr) */
export type FeeType = 'listing' | 'sale'

/** fee rule: applies to prices over price_from up to price_to (cent, null = no limit) */
export interface FeeRule {
  id: number
  type: FeeType
  price_from: number // in cent, exclusive
  price_to: number | null // in cent, inclusive
  fixed_fee: number // in cent
  percent_fee: number // percent of the price
}

export type FeeRuleInput = Omit<FeeRule, 'id'>

export type FeeRuleSaveResult = { valid: boolean; rule?: FeeRule; fee?: 'invalid' } &
  Partial<Record<keyof FeeRuleInput, 'invalid'>>

export interface FeePreview {
  price: number // in cent
  listing_fee: number // in cent
  sale_fee: number // in cent, if the item is sold
  rules: number[] // ids of the applying rules
}

export interface SettlementItem {
  id: number
  name: string
  publisher: string | null
  price: number // in cent
  state: ItemState
  multi_sale: boolean
  donation_accepted: boolean
  sales: number // number of sales, more than 1 only for multi_sale items
  listing_fee: number // in cent, once per item
  sale_fee: number // in cent, for every sale on price + donation
  fee: number // in cent, listing_fee + sale_fee
  revenue: number // in cent, prices of the sales
  donation: number // in cent, donations of the sales
}

export interface Settlement {
  items: SettlementItem[]
  sum: {
    items: number
    sold: number // items sold at least once
    sales: number
    price: number
    listing_fee: number
    sale_fee: number
    fee: number
    revenue: number
    donation: number
    profit: number // revenue + donation - fee
  }
}

/** result of a reported item id: see SaleReportItem in the backend */
export type SaleResult = 'sold' | 'already_sold' | 'reserved' | 'unknown' | 'invalid' | 'donation_denied'

export interface SaleReportItem {
  reported_id: string // as sent by the cashpoint
  result: SaleResult
  item_id: number | null
  seller_id: number | null
  seller_name: string | null // current name of the seller
  item_name: string | null // at the time of the report
  item_price: number | null // in cent, at the time of the report
  donation: number // in cent, as reported by the cashpoint, 0 = none
}

/** sales log: one call of the cashpoint reporting sold items */
export interface SaleReport {
  id: number
  created_at: string // time of the report, ISO 8601
  sold_at: string | null // time of the sale at the cashpoint (sale while offline), ISO 8601
  client_ip: string | null
  cashpoint_name: string | null // cashpoint that reported the sale (page "Kassen"), null: deleted
  payment: { id: number; amount: number; transaction_code: string | null } | null // card payment, null: cash
  items: SaleReportItem[]
}

/** name, address and IBAN of the logged in seller (page "Daten"), empty fields are null */
export interface SellerProfile {
  mail: string // can not be changed
  first_name: string | null
  last_name: string | null
  street: string | null
  house_number: string | null
  zip: string | null
  city: string | null
  iban: string | null // without spaces, upper case
  account_holder: string | null // optional: holder of the account if not the seller
  complete: boolean // all fields filled (the account holder is optional)
  locked: boolean // an item is handed over: no changes anymore
}

export type SellerProfileField =
  'first_name' | 'last_name' | 'street' | 'house_number' | 'zip' | 'city' | 'iban' | 'account_holder'

export type SellerProfileInput = Record<SellerProfileField, string | null>

export type SellerProfileSaveResult = { valid: boolean; profile?: SellerProfile } &
  Partial<Record<SellerProfileField, 'invalid'>>

/** settings managed by the admin (page "Einstellungen") */
export interface Settings {
  online: boolean
  registration_enabled: boolean
  start_title: string // title of the start page
  // notices on the start page below the title (red, yellow, green, blue box): shown or not, HTML of the editor
  notice_error: boolean
  notice_error_text: string
  notice_warning: boolean
  notice_warning_text: string
  notice_success: boolean
  notice_success_text: string
  notice_info: boolean
  notice_info_text: string
  start_text: string // text of the start page as HTML of the editor (cleaned by the backend), placeholder {sofortfreigabe}
  seller_limit_max_step: number
  seller_limit_auto_accept: number
  seller_limit_init_till: string | null // YYYY-MM-DD, null: limits of new sellers are not reset
  seller_limit_secret: string // preshared secret of the job DELETE /backend/seller/limit (header X-Job-Secret)
  sepa_debtor_name: string // account holder of the organizer (SEPA export of the payouts)
  sepa_debtor_iban: string | null
  sepa_debtor_bic: string | null // null: IBAN only
  sepa_remittance: string // remittance information, the seller number is appended
  settlement_organizer: string // settlement PDF: organizer with address ('' : line left out)
  settlement_title: string
  settlement_notice: string // below the items
  settlement_vat_percent: number // VAT rate contained in the fees, column of the overview (0: no column)
  settlement_transfer_until: string | null // Y-m-d, null: no date in the sentence of the transfer
  item_price_min: number | null // cent, null: no limit (only checked when an item is created or changed)
  item_price_max: number | null
  // SumUp (card payments of the cashpoints at a SumUp Solo, page "Kassen"); all four filled: card payments possible
  sumup_api_key: string
  sumup_merchant_code: string
  sumup_affiliate_app_id: string
  sumup_affiliate_key: string
}

export type SettingField = keyof Settings

/** numbers may be sent as entered (strings), the backend checks them */
export type SettingsInput = { [field in SettingField]: string | number | boolean | null }

export type SettingsSaveResult = { valid: boolean; settings?: Settings } & Partial<Record<SettingField, 'invalid'>>

/** number of deleted rows per table and of deleted PDF directories (reset of the operational data) */
export interface DataResetResult {
  payment_item: number
  payment: number
  item_sale: number
  sale_report_item: number
  sale_report: number
  item: number
  seller_print_settings: number
  seller: number
  pdf_directories: number
}

/** a seller in the SEPA credit transfer of the payouts (GET /backend/sales/sepa) */
export interface SepaPayout {
  seller_id: number
  name: string // empty if not entered
  mail: string
  iban: string | null // shortened, e.g. DE...3000
  amount: number // cent, profit of the settlement
}

export type SepaSkipReason = 'no_balance' | 'no_name' | 'no_iban'

export interface SepaPreview {
  debtor: { name: string; iban: string | null; bic: string | null; remittance: string; complete: boolean }
  transfers: SepaPayout[]
  skipped: (SepaPayout & { reason: SepaSkipReason })[]
  sum: number // cent
}

/** cashpoint with its own secret and optionally a SumUp Solo (page "Kassen") */
export interface Cashpoint {
  id: number
  name: string
  secret: string // secret of the cashpoint endpoints for this cashpoint (header X-Cashpoint-Secret)
  sumup_reader_id: string | null
}

export interface CashpointList {
  sumup_configured: boolean // the SumUp settings are filled (page "Einstellungen")
  cashpoints: Cashpoint[]
}

export type CashpointSaveResult = { valid: boolean; cashpoint?: Cashpoint } &
  Partial<Record<'name' | 'sumup_reader_id', 'invalid' | 'in_use'>>

/** SumUp Solo of the SumUp account with its last known status */
export interface SumUpReader {
  id: string
  name: string
  status: string // pairing: unknown, processing, paired, expired
  model: string | null
  identifier: string | null // serial number
  online: boolean | null // null: unknown
  state: string | null // e.g. IDLE, WAITING_FOR_CARD
  battery_level: number | null
}

export type PairReaderResult = { valid: boolean; reader?: { id: string; name: string; status: string } } &
  Partial<Record<'pairing_code' | 'name', 'invalid'>>

/** SumUp error of the admin endpoints (HTTP 409 / 502) */
export interface SumUpError {
  sumup: string // e.g. not_configured, unauthorized, not_found, reader_offline
  detail?: string
}

export type PaymentStatus = 'pending' | 'successful' | 'failed' | 'error'

/** card payment of a cashpoint at its SumUp Solo */
export interface Payment {
  id: number
  status: PaymentStatus
  amount: number // cent, prices and donations
  donation: number // cent
  failure_reason: string | null
  transaction_code: string | null
  created_at: string // ISO 8601
  items: { id: number; donation: number }[]
  cashpoint_name?: string | null
}
