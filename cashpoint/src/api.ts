import type { Item, Payment, SaleEntry, SelfInfo, Seller, SoldAnswer, TransferAnswer } from './types'

/** the website can not be reached (no network, server down, timeout, answer 502/503/504) */
export class UnreachableError extends Error {
  constructor(message: string) {
    super(message)
    this.name = 'UnreachableError'
  }
}

/** the website answered with an error status; body: the parsed JSON of the answer, if any */
export class HttpError extends Error {
  constructor(public readonly status: number, public readonly body: unknown) {
    super(`HTTP ${status}`)
    this.name = 'HttpError'
  }
}

/** answers of a gateway in front of the website: the website itself is not reachable */
const UNREACHABLE_STATUS = [502, 503, 504]

export type Fetch = typeof fetch

/** header with the secret of the cashpoint: not in the path, which the web server writes to its access logs */
export const SECRET_HEADER = 'X-Cashpoint-Secret'

/** connection of the cashpoint to the website: address of the website and secret of the cashpoint (page "Kassen") */
export class CashpointApi {
  constructor(
    private readonly baseUrl: string,
    private readonly secret: string,
    private readonly fetchImpl: Fetch = (input, init) => fetch(input, init),
    private readonly timeoutMs = 10000,
  ) {}

  self(): Promise<SelfInfo> {
    return this.request('GET', 'self')
  }

  items(): Promise<Item[]> {
    return this.request('GET', 'export/items')
  }

  sellers(): Promise<Seller[]> {
    return this.request('GET', 'export/sellers')
  }

  /** cash sale; clientSaleId makes a repeated report harmless, soldAt: time of a sale made while offline */
  sold(items: SaleEntry[], clientSaleId: string, soldAt?: number): Promise<SoldAnswer> {
    return this.request('POST', 'confirm/sold', { items, client_sale_id: clientSaleId, sold_at: soldAt })
  }

  /** items handed over at the acceptance; transferedAt: time of an acceptance made while offline */
  transfer(itemIds: number[], transferedAt?: number): Promise<TransferAnswer> {
    return this.request('POST', 'confirm/transfer', { item_ids: itemIds, transfered_at: transferedAt })
  }

  startPayment(items: SaleEntry[]): Promise<Payment> {
    return this.request('POST', 'payment', { items })
  }

  payment(id: number): Promise<Payment> {
    return this.request('GET', `payment/${id}`)
  }

  cancelPayment(id: number): Promise<Payment> {
    return this.request('DELETE', `payment/${id}`)
  }

  private async request<T>(method: string, path: string, body?: unknown): Promise<T> {
    if (!/^[\x21-\x7e]+$/.test(this.secret)) {
      // not possible in a header (fetch would fail as if offline), and never a secret of the website
      throw new HttpError(403, null)
    }
    const url = `${this.baseUrl.replace(/\/+$/, '')}/backend/cashpoint/${path}`
    const headers: Record<string, string> = { [SECRET_HEADER]: this.secret }
    if (body !== undefined) {
      headers['Content-Type'] = 'application/json'
    }
    const controller = new AbortController()
    const timer = setTimeout(() => controller.abort(), this.timeoutMs)
    let response: Response
    try {
      response = await this.fetchImpl(url, {
        method,
        headers,
        body: body === undefined ? undefined : JSON.stringify(body),
        signal: controller.signal,
        cache: 'no-store',
      })
    } catch (error) {
      // network error, blocked request or timeout (abort)
      throw new UnreachableError(error instanceof Error ? error.message : String(error))
    } finally {
      clearTimeout(timer)
    }
    const text = await response.text().catch(() => '')
    let parsed: unknown = null
    try {
      parsed = text === '' ? null : JSON.parse(text)
    } catch {
      parsed = null
    }
    if (UNREACHABLE_STATUS.includes(response.status) && (parsed === null || typeof parsed !== 'object')) {
      // a gateway in front of the website (the website answers 502 with JSON for an error of SumUp)
      throw new UnreachableError(`HTTP ${response.status}`)
    }
    if (!response.ok) {
      throw new HttpError(response.status, parsed)
    }
    return parsed as T
  }
}

/** a new id of a sale (client_sale_id): random UUID (randomUUID needs HTTPS, getRandomValues not) */
export function newSaleId(): string {
  const bytes = crypto.getRandomValues(new Uint8Array(16))
  bytes[6] = (bytes[6] & 0x0f) | 0x40
  bytes[8] = (bytes[8] & 0x3f) | 0x80
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('')
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`
}
