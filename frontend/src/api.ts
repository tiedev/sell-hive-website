import type {
  AppConfig, AuthState, DataResetResult, FeePreview, FeeRule, FeeRuleInput, FeeRuleSaveResult, Item, ItemCount,
  ItemInput, ItemSaveResult, LoginResult, PdfResult, PrintSettings, PrintSettingsResult, RegisterInput, RegisterResult,
  CashpointList, CashpointSaveResult, PairReaderResult, Payment, SumUpReader,
  SaleReport, Seller, SellerEditInput, SellerEditResult, SellerLimit, SellerList, SellerProfile, SellerProfileInput,
  SellerProfileSaveResult, SepaPreview, Settings, SettingsInput, SettingsSaveResult, Settlement,
} from './types'

/**
 * Base URL of the REST API. Empty (default): same origin and directory as the frontend, so the
 * PHP session cookie is sent without CORS. Can be set at build time with VITE_API_BASE_URL.
 */
const baseUrl = (import.meta.env.VITE_API_BASE_URL ?? '').replace(/\/$/, '')

export class ApiError extends Error {
  readonly status: number
  /** parsed JSON body of the error answer, if any (e.g. {sumup, detail}) */
  readonly body: unknown

  constructor(status: number, message: string, body?: unknown) {
    super(message)
    this.status = status
    this.body = body
  }
}

/** called for every 403 answer (session expired / not logged in) */
let onForbidden: () => void = () => {}

export function setForbiddenHandler(handler: () => void): void {
  onForbidden = handler
}

/** relative URL (e.g. 'pdf/...' from the backend) -> URL usable in the browser */
export function backendUrl(path: string): string {
  return baseUrl ? `${baseUrl}/${path}` : path
}

async function request<T>(method: string, path: string, body?: unknown): Promise<T> {
  const response = await fetch(backendUrl(path), {
    method,
    credentials: 'include',
    headers: body === undefined ? undefined : { 'Content-Type': 'application/json' },
    body: body === undefined ? undefined : JSON.stringify(body),
  })

  if (response.status === 403) {
    onForbidden()
  }
  const text = await response.text()
  if (!response.ok) {
    let errorBody: unknown
    try {
      errorBody = text ? JSON.parse(text) : undefined
    } catch {
      errorBody = undefined
    }
    throw new ApiError(response.status, `${method} ${path}: HTTP ${response.status}`, errorBody)
  }

  return (text ? JSON.parse(text) : undefined) as T
}

/** a file of the backend (GET), e.g. a download */
async function getBlob(path: string): Promise<Blob> {
  const response = await fetch(backendUrl(path), { credentials: 'include' })
  if (response.status === 403) {
    onForbidden()
  }
  if (!response.ok) {
    throw new ApiError(response.status, `GET ${path}: HTTP ${response.status}`)
  }
  return response.blob()
}

const get = <T>(path: string) => request<T>('GET', path)
const post = <T>(path: string, body: unknown = {}) => request<T>('POST', path, body)
const del = <T>(path: string) => request<T>('DELETE', path)

export const api = {
  // configuration
  config: () => get<AppConfig>('backend/configuration/context'),

  // session
  auth: () => get<AuthState>('backend/auth'),
  /** remember: saved login in this browser ("angemeldet bleiben", HttpOnly cookie of the backend) */
  login: (mail: string, password: string, remember = false) =>
    post<LoginResult>('backend/auth', { mail, password, remember }),
  logout: () => del<void>('backend/auth'),
  remind: (mail: string) => post<{ mailed: boolean }>('backend/auth/remind', { mail }),
  /** the admin logs in as the seller (admin only) */
  loginAsSeller: (sellerId: number) => post<{ login: boolean }>(`backend/auth/seller/${sellerId}`),
  /** the admin logged in as a seller goes back to the admin */
  backToAdmin: () => del<{ admin: boolean }>('backend/auth/seller'),
  register: (input: RegisterInput) => post<RegisterResult>('backend/seller', input),

  // items of the logged in seller
  items: () => get<Item[]>('backend/item'),
  item: (id: number) => get<Item>(`backend/item/${id}`),
  itemCount: () => get<ItemCount>('backend/item/count'),
  createItem: (input: ItemInput) => post<ItemSaveResult>('backend/item', input),
  editItem: (id: number, input: Partial<ItemInput> | { unlabel: true }) =>
    post<ItemSaveResult>(`backend/item/${id}`, input),
  deleteItem: (id: number) => del<void>(`backend/item/${id}`),

  // name, address and IBAN of the logged in seller
  profile: () => get<SellerProfile>('backend/seller/profile'),
  saveProfile: (input: SellerProfileInput) => post<SellerProfileSaveResult>('backend/seller/profile', input),

  // limit of the logged in seller
  limit: () => get<SellerLimit>('backend/seller/limit'),
  requestLimit: (limit: number) =>
    post<{ valid: boolean; saved: boolean; mailed: boolean }>('backend/seller/limitRequest', { limit }),

  // pdf
  labelPdf: (startPosition: number, multiplier: number) =>
    post<PdfResult>('backend/pdf/label/item', { startPosition, multiplier }),
  testPdf: () => post<PdfResult>('backend/pdf/label/test'),
  itemListPdf: () => get<PdfResult>('backend/pdf/list/item'),
  printSettings: () => get<PrintSettings>('backend/pdf/label/settings'),
  printSettingsDefault: () => get<PrintSettings>('backend/pdf/label/settings/default'),
  savePrintSettings: (settings: PrintSettings) => post<PrintSettingsResult>('backend/pdf/label/settings', settings),

  // settlement (fees, revenue and profit) of the logged in seller
  settlement: () => get<Settlement>('backend/settlement'),

  // admin
  sellers: () => get<SellerList>('backend/sellers'),
  seller: (id: number) => get<Seller>(`backend/seller/${id}`),
  editSeller: (id: number, input: SellerEditInput) => post<SellerEditResult>(`backend/seller/${id}`, input),
  allItems: () => get<Item[]>('backend/items'),
  // settings (admin)
  settings: () => get<Settings>('backend/settings'),
  saveSettings: (input: SettingsInput) => post<SettingsSaveResult>('backend/settings', input),
  // reset: deletes all sellers, items and sales (settings and fee rules stay)
  resetData: () => del<DataResetResult>('backend/data'),

  feeRules: () => get<FeeRule[]>('backend/fee/rules'),
  createFeeRule: (input: FeeRuleInput) => post<FeeRuleSaveResult>('backend/fee/rules', input),
  editFeeRule: (id: number, input: FeeRuleInput) => post<FeeRuleSaveResult>(`backend/fee/rules/${id}`, input),
  deleteFeeRule: (id: number) => del<void>(`backend/fee/rules/${id}`),
  feePreview: (prices: number[]) => post<FeePreview[]>('backend/fee/preview', { prices }),
  salesLog: () => get<SaleReport[]>('backend/sales/log'),
  sepaPreview: () => get<SepaPreview>('backend/sales/sepa'),
  /** pain.001 XML; ApiError 409: account of the organizer incomplete or no transfers */
  sepaXml: (executionDate: string) =>
    getBlob(`backend/sales/sepa/xml?execution_date=${encodeURIComponent(executionDate)}`),
  /** settlement PDF: overview of all sellers, then one settlement per seller */
  settlementsPdf: () => getBlob('backend/sales/settlements/pdf'),
  /** Excel list of all sellers with items for the payout (xlsx) */
  sellerListExcel: () => getBlob('backend/sales/excel'),
  /** settlement PDF of one seller */
  sellerSettlementPdf: (sellerId: number) => getBlob(`backend/seller/${sellerId}/settlement/pdf`),

  // cashpoints, SumUp Solo terminals, card payments (page "Kassen"); SumUp errors: ApiError 409 / 502
  cashpoints: () => get<CashpointList>('backend/cashpoints'),
  createCashpoint: (name: string) => post<CashpointSaveResult>('backend/cashpoints', { name }),
  editCashpoint: (id: number, input: { name?: string; sumup_reader_id?: string | null; new_secret?: true }) =>
    post<CashpointSaveResult>(`backend/cashpoints/${id}`, input),
  deleteCashpoint: (id: number) => del<void>(`backend/cashpoints/${id}`),
  cardPayments: () => get<Payment[]>('backend/cashpoints/payments'),
  sumUpReaders: () => get<SumUpReader[]>('backend/sumup/readers'),
  pairReader: (pairingCode: string, name: string) =>
    post<PairReaderResult>('backend/sumup/readers', { pairing_code: pairingCode, name }),
  unpairReader: (id: string) => del<void>(`backend/sumup/readers/${encodeURIComponent(id)}`),
}
