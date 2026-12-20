import { describe, expect, it } from 'vitest'
import {
  Catalog, centsOf, chargedTotal, hasProblems, idOfCode, isSoldHere, problemOfAccept, problemOfAdd, queuedItemIds,
  queuedTransferIds, totalOf, transferProblems,
} from './cart'
import { item } from './testdata'
import type { LocalSale, LocalTransfer, SaleLine, TransferLine } from './types'

function line(id: number, price = 500, donation = 0): SaleLine {
  return { id, barcodeId: `I${id}`, name: `Spiel ${id}`, sellerName: 'Ada', price, donation }
}

describe('idOfCode', () => {
  it('reads the barcode of the label and plain ids', () => {
    expect(idOfCode('I211')).toBe(211)
    expect(idOfCode(' i211 ')).toBe(211)
    expect(idOfCode('211')).toBe(211)
  })

  it('refuses everything else', () => {
    for (const code of ['', 'I', 'II211', '0', 'I0', '21 1', '-5', '1234567890', 'https://x']) {
      expect(idOfCode(code), code).toBeNull()
    }
  })
})

describe('Catalog', () => {
  it('finds items and the names of their sellers', () => {
    const catalog = new Catalog([item(3, { publisher: 'Kosmos', seller: 7 }), item(4, { seller: 8 })], [{ id: 7, barcode_id: 'S7', name: 'Ada' }])
    expect(catalog.size).toBe(2)
    expect(catalog.lineOf(catalog.item(3)!, 150)).toEqual({
      id: 3, barcodeId: 'I3', name: 'Spiel 3 (Kosmos)', sellerName: 'Ada', price: 500, donation: 150,
    })
    expect(catalog.sellerName(catalog.item(4)!)).toBe('Verkäufer 8')
    expect(catalog.item(5)).toBeUndefined()
  })
})

describe('problemOfAdd', () => {
  const queued: LocalSale[] = [{ id: 'a', soldAt: 1, payment: 'cash', state: 'queued', lines: [line(9)], total: 500 }]

  it('allows unsold items once', () => {
    expect(problemOfAdd(item(1), [], new Set())).toBeNull()
    expect(problemOfAdd(item(1), [line(1)], new Set())).toBe('in_cart')
    expect(problemOfAdd(undefined, [], new Set())).toBe('unknown')
  })

  it('refuses items sold at the website or offline on this device', () => {
    expect(problemOfAdd(item(1, { sold: true }), [], new Set())).toBe('already_sold')
    expect(problemOfAdd(item(9), [], queuedItemIds(queued))).toBe('already_sold')
  })

  it('allows multi_sale items again', () => {
    const multi = item(9, { sold: true, multi_sale: true })
    expect(isSoldHere(multi, queuedItemIds(queued))).toBe(false)
    expect(problemOfAdd(multi, [line(9)], queuedItemIds(queued))).toBeNull()
  })

  it('counts only queued sales as sold here', () => {
    expect(queuedItemIds([{ ...queued[0], state: 'sent' }]).size).toBe(0)
  })
})

describe('totals', () => {
  it('adds prices and donations, charged only the sold ones', () => {
    const lines = [line(1, 500, 100), line(2, 250), line(3, 1000)]
    expect(totalOf(lines)).toBe(1850)
    expect(chargedTotal(lines)).toBe(1850)
    expect(chargedTotal(lines, ['sold', 'already_sold', 'sold'])).toBe(1600)
  })

  it('knows sales with problems', () => {
    const sale: LocalSale = { id: 'a', soldAt: 1, payment: 'cash', state: 'sent', lines: [line(1)], total: 500, results: ['sold'] }
    expect(hasProblems(sale)).toBe(false)
    expect(hasProblems({ ...sale, results: ['reserved'] })).toBe(true)
    expect(hasProblems({ ...sale, results: undefined })).toBe(false)
  })
})

describe('acceptance', () => {
  const tline = (id: number): TransferLine => ({ id, barcodeId: `I${id}`, name: `Spiel ${id}`, sellerName: 'Ada' })
  const queued: LocalTransfer[] = [{ id: 't', at: 1, state: 'queued', lines: [tline(5)] }]

  it('accepts items not yet handed over, once', () => {
    expect(problemOfAccept(item(1, { transfered: false }), [], new Set())).toBeNull()
    expect(problemOfAccept(item(1, { transfered: false }), [tline(1)], new Set())).toBe('in_list')
    expect(problemOfAccept(undefined, [], new Set())).toBe('unknown')
  })

  it('refuses items accepted at the website or offline on this device, and sold items', () => {
    expect(problemOfAccept(item(1, { transfered: true }), [], new Set())).toBe('already_accepted')
    expect(problemOfAccept(item(5, { transfered: false }), [], queuedTransferIds(queued))).toBe('already_accepted')
    expect(problemOfAccept(item(6, { transfered: false, sold: true }), [], new Set())).toBe('sold')
  })

  it('lists the items of a seller and counts problems', () => {
    const catalog = new Catalog([item(4, { seller: 2 }), item(2, { seller: 2 }), item(3, { seller: 1 })], [])
    expect(catalog.itemsOfSeller(2).map((i) => i.id)).toEqual([2, 4])
    const sent: LocalTransfer = { ...queued[0], state: 'sent', results: ['transfered'] }
    expect(transferProblems(sent)).toBe(0)
    expect(transferProblems({ ...sent, results: ['already_transfered'] })).toBe(0)
    expect(transferProblems({ ...sent, results: ['unknown'] })).toBe(1)
  })
})

describe('centsOf', () => {
  it('reads euro amounts', () => {
    expect(centsOf('')).toBe(0)
    expect(centsOf('1,50')).toBe(150)
    expect(centsOf('1.5')).toBe(150)
    expect(centsOf(' 20 ')).toBe(2000)
    expect(centsOf('0,07')).toBe(7)
  })

  it('refuses invalid amounts', () => {
    for (const text of ['-1', '1,555', 'abc', '1,2,3', '123456']) {
      expect(centsOf(text), text).toBeNull()
    }
  })
})
