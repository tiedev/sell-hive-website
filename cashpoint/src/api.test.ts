import { describe, expect, it } from 'vitest'
import { CashpointApi, HttpError, newSaleId, UnreachableError, type Fetch } from './api'

function fetchAnswering(status: number, body: string, calls: { url: string; init?: RequestInit }[] = []): Fetch {
  return async (input, init) => {
    calls.push({ url: String(input), init })
    return new Response(body, { status })
  }
}

describe('CashpointApi', () => {
  it('sends the secret in a header, not in the URL, and the body as JSON', async () => {
    const calls: { url: string; init?: RequestInit }[] = []
    const api = new CashpointApi('https://site.example/flohmarkt/', 'geheim-123', fetchAnswering(200, '{"results":[]}', calls))
    await api.sold([{ id: 3, donation: 0 }], 'sale-0001', 1700000000)
    expect(calls[0].url).toBe('https://site.example/flohmarkt/backend/cashpoint/confirm/sold')
    expect(calls[0].init?.method).toBe('POST')
    expect(calls[0].init?.headers).toEqual({ 'X-Cashpoint-Secret': 'geheim-123', 'Content-Type': 'application/json' })
    expect(JSON.parse(String(calls[0].init?.body))).toEqual({
      items: [{ id: 3, donation: 0 }], client_sale_id: 'sale-0001', sold_at: 1700000000,
    })
    await api.payment(12)
    expect(calls[1].url).toBe('https://site.example/flohmarkt/backend/cashpoint/payment/12')
    expect(calls[1].init?.headers).toEqual({ 'X-Cashpoint-Secret': 'geheim-123' })
  })

  it('refuses a secret that can not be sent in a header as invalid, without a request', async () => {
    const calls: { url: string; init?: RequestInit }[] = []
    for (const secret of ['a b', 'schlüssel', '']) {
      const error = await new CashpointApi('http://x', secret, fetchAnswering(200, '{}', calls)).self().catch((e) => e)
      expect(error).toBeInstanceOf(HttpError)
      expect(error.status).toBe(403)
    }
    expect(calls).toHaveLength(0)
  })

  it('reports network errors and gateways as unreachable', async () => {
    const failing: Fetch = async () => {
      throw new TypeError('Failed to fetch')
    }
    await expect(new CashpointApi('http://x', 's', failing).self()).rejects.toBeInstanceOf(UnreachableError)
    await expect(new CashpointApi('http://x', 's', fetchAnswering(503, '<html>')).self()).rejects.toBeInstanceOf(UnreachableError)
  })

  it('reports answers of the website as HttpError with the body', async () => {
    const error = await new CashpointApi('http://x', 's', fetchAnswering(502, '{"sumup":"reader_offline"}'))
      .startPayment([]).catch((e) => e)
    expect(error).toBeInstanceOf(HttpError)
    expect(error.status).toBe(502)
    expect(error.body).toEqual({ sumup: 'reader_offline' })
    const forbidden = await new CashpointApi('http://x', 's', fetchAnswering(403, '')).self().catch((e) => e)
    expect(forbidden).toBeInstanceOf(HttpError)
    expect(forbidden.body).toBeNull()
  })

  it('gives up after the timeout', async () => {
    const hanging: Fetch = (_input, init) => new Promise((_resolve, reject) => {
      init?.signal?.addEventListener('abort', () => reject(new DOMException('aborted', 'AbortError')))
    })
    await expect(new CashpointApi('http://x', 's', hanging, 20).self()).rejects.toBeInstanceOf(UnreachableError)
  })
})

describe('newSaleId', () => {
  it('is a new UUID every time, valid as client_sale_id', () => {
    const id = newSaleId()
    expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/)
    expect(id).toMatch(/^[A-Za-z0-9_-]{8,64}$/)
    expect(newSaleId()).not.toBe(id)
  })
})
