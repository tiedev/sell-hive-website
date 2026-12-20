import { describe, expect, it } from 'vitest'
import { CashpointApi, HttpError, UnreachableError } from './api'
import { item } from './testdata'
import { Register } from './register'
import { MemoryStore } from './store'
import type { Item, SaleEntry, SaleResult, SelfInfo, Seller, SoldAnswer, TransferAnswer, TransferResult } from './types'

/** the website: items, which are sold, reachable or not */
class FakeWebsite {
  reachable = true
  secretValid = true
  items: Item[] = [item(1), item(2), item(3, { multi_sale: true })]
  sellers: Seller[] = [{ id: 1, barcode_id: 'S1', name: 'Ada' }]
  /** client_sale_id -> answer (the website books a sale only once) */
  reports = new Map<string, SoldAnswer>()
  calls: { items: SaleEntry[]; clientSaleId: string; soldAt?: number }[] = []
  /** the next sale is refused (HTTP 400) */
  rejectNext = false
  transferCalls: { itemIds: number[]; transferedAt?: number }[] = []

  private check(): void {
    if (!this.reachable) {
      throw new UnreachableError('Failed to fetch')
    }
    if (!this.secretValid) {
      throw new HttpError(403, null)
    }
  }

  api(): CashpointApi {
    const site = this
    return {
      async self(): Promise<SelfInfo> {
        site.check()
        return { cashpoint: { id: 3, name: 'Kasse 1' }, card_payment: false }
      },
      async items() {
        site.check()
        return structuredClone(site.items)
      },
      async sellers() {
        site.check()
        return structuredClone(site.sellers)
      },
      async transfer(itemIds: number[], transferedAt?: number): Promise<TransferAnswer> {
        site.check()
        site.transferCalls.push({ itemIds, transferedAt })
        const results = itemIds.map((id) => {
          const found = site.items.find((i) => i.id === id)
          let result: TransferResult = 'unknown'
          if (found) {
            result = found.transfered ? 'already_transfered' : 'transfered'
            found.transfered = true
          }
          return { id, result }
        })
        return { item_ids: { transfered: 0, already_transfered: 0, unknown: 0, invalid: 0 }, results, timestamp: transferedAt ?? 0 }
      },
      async sold(entries: SaleEntry[], clientSaleId: string, soldAt?: number): Promise<SoldAnswer> {
        site.check()
        site.calls.push({ items: entries, clientSaleId, soldAt })
        if (site.rejectNext) {
          site.rejectNext = false
          throw new HttpError(400, { sold_at: 'invalid' })
        }
        const former = site.reports.get(clientSaleId)
        if (former) {
          return { ...former, repeated: true }
        }
        const results = entries.map((entry) => {
          const found = site.items.find((i) => i.id === entry.id)
          let result: SaleResult = 'unknown'
          if (found) {
            result = found.sold && !found.multi_sale ? 'already_sold' : 'sold'
            found.sold = true
          }
          return { id: entry.id, item_id: found?.id ?? null, result }
        })
        const answer = {
          items: { sold: 0, already_sold: 0, reserved: 0, unknown: 0, invalid: 0, donation_denied: 0 },
          results, donation: 0, timestamp: soldAt ?? 0,
        }
        site.reports.set(clientSaleId, answer)
        return answer
      },
    } as unknown as CashpointApi
  }
}

async function started(site: FakeWebsite, store = new MemoryStore()) {
  const register = new Register(store, () => site.api())
  await register.start({ url: 'http://site', secret: 'geheim' }, false)
  return { register, store }
}

function linesOf(register: Register, ...ids: number[]) {
  return ids.map((id) => register.catalog.lineOf(register.catalog.item(id)!))
}

describe('Register', () => {
  it('downloads the data at the start and keeps it on the device', async () => {
    const site = new FakeWebsite()
    const { register, store } = await started(site)
    expect(register.online).toBe(true)
    expect(register.info?.cashpoint.name).toBe('Kasse 1')
    expect(register.catalog.size).toBe(3)
    expect((await store.loadData()).items).toHaveLength(3)
  })

  it('starts offline with the data of the device', async () => {
    const site = new FakeWebsite()
    const { store } = await started(site)
    site.reachable = false
    const { register } = await started(site, store)
    expect(register.online).toBe(false)
    expect(register.catalog.size).toBe(3)
  })

  it('sells online directly', async () => {
    const site = new FakeWebsite()
    const { register } = await started(site)
    const sale = await register.sellCash(linesOf(register, 1, 2))
    expect(sale.state).toBe('sent')
    expect(sale.results).toEqual(['sold', 'sold'])
    expect(site.calls[0].soldAt).toBeUndefined()
    expect(register.catalog.item(1)!.sold).toBe(true)
    expect(register.sales).toHaveLength(1)
  })

  it('queues a sale when the website is not reachable and sends it later once', async () => {
    const site = new FakeWebsite()
    const { register, store } = await started(site)
    site.reachable = false
    const sale = await register.sellCash(linesOf(register, 1))
    expect(sale.state).toBe('queued')
    expect(register.online).toBe(false)
    expect(register.queuedIds.has(1)).toBe(true)
    expect((await store.sales())[0].state).toBe('queued')

    site.reachable = true
    await register.tick()
    expect(register.online).toBe(true)
    expect(register.queued).toHaveLength(0)
    expect(register.sales[0].state).toBe('sent')
    expect(register.sales[0].results).toEqual(['sold'])
    expect(site.calls).toHaveLength(1)
    expect(site.calls[0].clientSaleId).toBe(sale.id)
    expect(site.calls[0].soldAt).toBe(sale.soldAt)

    // sent again (e.g. answer lost): booked only once
    await register.tick()
    expect(site.calls).toHaveLength(1)
  })

  it('shows conflicts of offline sales', async () => {
    const site = new FakeWebsite()
    const { register } = await started(site)
    register.forcedOffline = true
    await register.sellCash(linesOf(register, 2, 3))
    // meanwhile sold at another cashpoint
    site.items.find((i) => i.id === 2)!.sold = true
    await register.setForcedOffline(false)
    expect(register.sales[0].results).toEqual(['already_sold', 'sold'])
  })

  it('sells offline by hand without asking the website', async () => {
    const site = new FakeWebsite()
    const { register } = await started(site)
    await register.setForcedOffline(true)
    const sale = await register.sellCash(linesOf(register, 1))
    expect(sale.state).toBe('queued')
    expect(site.calls).toHaveLength(0)
    await register.tick()
    expect(site.calls).toHaveLength(0)
  })

  it('marks rejected sales and goes on with the next', async () => {
    const site = new FakeWebsite()
    const { register } = await started(site)
    register.forcedOffline = true
    await register.sellCash(linesOf(register, 1))
    await register.sellCash(linesOf(register, 2))
    site.rejectNext = true
    await register.setForcedOffline(false)
    expect(register.sales.map((s) => s.state).sort()).toEqual(['rejected', 'sent'])
    expect(register.queued).toHaveLength(0)
    expect(register.sales.find((s) => s.state === 'rejected')!.error).toBe('{"sold_at":"invalid"}')
  })

  it('accepts handed over items online and offline', async () => {
    const site = new FakeWebsite()
    site.items = [item(1, { transfered: false }), item(2, { transfered: false }), item(3, { transfered: true })]
    const { register, store } = await started(site)
    const lineOf = (id: number) => register.catalog.transferLineOf(register.catalog.item(id)!)

    const online = await register.acceptItems([lineOf(1)])
    expect(online.state).toBe('sent')
    expect(online.results).toEqual(['transfered'])
    expect(register.catalog.item(1)!.transfered).toBe(true)
    expect(site.transferCalls[0].transferedAt).toBeUndefined()

    site.reachable = false
    const offline = await register.acceptItems([lineOf(2)])
    expect(offline.state).toBe('queued')
    expect(register.queuedTransferIds.has(2)).toBe(true)
    expect(register.queuedCount).toBe(1)
    expect((await store.transfers()).find((t) => t.id === offline.id)!.state).toBe('queued')

    site.reachable = true
    await register.tick()
    expect(register.queuedCount).toBe(0)
    expect(register.transfers.find((t) => t.id === offline.id)!.results).toEqual(['transfered'])
    expect(site.transferCalls[1]).toEqual({ itemIds: [2], transferedAt: offline.at })
  })

  it('stops on an invalid secret', async () => {
    const site = new FakeWebsite()
    site.secretValid = false
    const { register } = await started(site)
    expect(register.invalidSecret).toBe(true)
    expect(register.online).toBe(false)
  })

  it('keeps the data of another connection only without queued sales', async () => {
    const site = new FakeWebsite()
    const { register } = await started(site)
    register.forcedOffline = true
    await register.sellCash(linesOf(register, 1))
    await expect(register.setConnection({ url: 'http://other', secret: 'x' })).rejects.toThrow('queued sales')
    await expect(register.clearData()).rejects.toThrow('queued sales')
  })
})
