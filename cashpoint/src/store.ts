import { openDB, type IDBPDatabase } from 'idb'
import type { Item, LocalSale, LocalTransfer, Seller } from './types'

/** the data of the website kept on the device: selling works without connection (offline mode) */
export interface LocalData {
  items: Item[]
  sellers: Seller[]
  /** unix timestamp of the last download, null: never */
  loadedAt: number | null
}

/** storage of the cashpoint on the device: data of the website and the own sales */
export interface CashpointStore {
  loadData(): Promise<LocalData>
  /** replaces all items and sellers */
  saveData(data: LocalData): Promise<void>
  saveItem(item: Item): Promise<void>
  /** all sales of this device, newest first */
  sales(): Promise<LocalSale[]>
  putSale(sale: LocalSale): Promise<void>
  /** all acceptances of this device, newest first */
  transfers(): Promise<LocalTransfer[]>
  putTransfer(transfer: LocalTransfer): Promise<void>
  /** deletes everything (other website or cashpoint) */
  clear(): Promise<void>
}

const DB_NAME = 'sell-hive-cashpoint'

/** IndexedDB of the browser / of the WebView of the Android app */
export class IdbStore implements CashpointStore {
  private db: Promise<IDBPDatabase>

  constructor() {
    this.db = openDB(DB_NAME, 2, {
      upgrade(db, oldVersion) {
        if (oldVersion < 1) {
          db.createObjectStore('items', { keyPath: 'id' })
          db.createObjectStore('sellers', { keyPath: 'id' })
          db.createObjectStore('meta')
          db.createObjectStore('sales', { keyPath: 'id' })
        }
        if (oldVersion < 2) {
          // acceptance of handed over items (page "Annahme")
          db.createObjectStore('transfers', { keyPath: 'id' })
        }
      },
    })
    // ask the browser not to delete the data when space runs short (the queued sales must not get lost)
    navigator.storage?.persist?.().catch(() => undefined)
  }

  async loadData(): Promise<LocalData> {
    const db = await this.db
    return {
      items: await db.getAll('items'),
      sellers: await db.getAll('sellers'),
      loadedAt: (await db.get('meta', 'loadedAt')) ?? null,
    }
  }

  async saveData(data: LocalData): Promise<void> {
    const db = await this.db
    const tx = db.transaction(['items', 'sellers', 'meta'], 'readwrite')
    await tx.objectStore('items').clear()
    await tx.objectStore('sellers').clear()
    for (const item of data.items) {
      await tx.objectStore('items').put(item)
    }
    for (const seller of data.sellers) {
      await tx.objectStore('sellers').put(seller)
    }
    await tx.objectStore('meta').put(data.loadedAt, 'loadedAt')
    await tx.done
  }

  async saveItem(item: Item): Promise<void> {
    await (await this.db).put('items', { ...item })
  }

  async sales(): Promise<LocalSale[]> {
    const sales: LocalSale[] = await (await this.db).getAll('sales')
    return sales.sort((a, b) => b.soldAt - a.soldAt)
  }

  async putSale(sale: LocalSale): Promise<void> {
    // plain copy: reactive proxies (Vue) can not be stored
    await (await this.db).put('sales', JSON.parse(JSON.stringify(sale)))
  }

  async transfers(): Promise<LocalTransfer[]> {
    const transfers: LocalTransfer[] = await (await this.db).getAll('transfers')
    return transfers.sort((a, b) => b.at - a.at)
  }

  async putTransfer(transfer: LocalTransfer): Promise<void> {
    await (await this.db).put('transfers', JSON.parse(JSON.stringify(transfer)))
  }

  async clear(): Promise<void> {
    const db = await this.db
    const tx = db.transaction(['items', 'sellers', 'meta', 'sales', 'transfers'], 'readwrite')
    await Promise.all([
      tx.objectStore('transfers').clear(),
      tx.objectStore('items').clear(),
      tx.objectStore('sellers').clear(),
      tx.objectStore('meta').clear(),
      tx.objectStore('sales').clear(),
      tx.done,
    ])
  }
}

/** in memory, for tests */
export class MemoryStore implements CashpointStore {
  data: LocalData = { items: [], sellers: [], loadedAt: null }
  saleMap = new Map<string, LocalSale>()
  transferMap = new Map<string, LocalTransfer>()

  async loadData(): Promise<LocalData> {
    return structuredClone(this.data)
  }

  async saveData(data: LocalData): Promise<void> {
    this.data = structuredClone(data)
  }

  async saveItem(item: Item): Promise<void> {
    this.data.items = this.data.items.filter((i) => i.id !== item.id).concat({ ...item })
  }

  async sales(): Promise<LocalSale[]> {
    return [...this.saleMap.values()].map((s) => structuredClone(s)).sort((a, b) => b.soldAt - a.soldAt)
  }

  async putSale(sale: LocalSale): Promise<void> {
    this.saleMap.set(sale.id, structuredClone(sale))
  }

  async transfers(): Promise<LocalTransfer[]> {
    return [...this.transferMap.values()].map((t) => structuredClone(t)).sort((a, b) => b.at - a.at)
  }

  async putTransfer(transfer: LocalTransfer): Promise<void> {
    this.transferMap.set(transfer.id, structuredClone(transfer))
  }

  async clear(): Promise<void> {
    this.data = { items: [], sellers: [], loadedAt: null }
    this.saleMap.clear()
    this.transferMap.clear()
  }
}
