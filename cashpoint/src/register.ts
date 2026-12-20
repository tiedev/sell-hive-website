import { CashpointApi, HttpError, newSaleId, UnreachableError } from './api'
import { Catalog, entriesOf, queuedItemIds, queuedTransferIds, totalOf } from './cart'
import type { CashpointStore } from './store'
import type { Item, LocalSale, LocalTransfer, Payment, SaleLine, SaleResult, SelfInfo, Seller, TransferLine, TransferResult } from './types'

/** address of the website and secret of the cashpoint (page "Kassen" of the website) */
export interface Connection {
  url: string
  secret: string
}

export type ApiFactory = (connection: Connection) => CashpointApi

/** the data of the website is downloaded again after this time while online (seconds) */
export const REFRESH_SECONDS = 180

const now = () => Math.floor(Date.now() / 1000)

/**
 * The cashpoint: connection to the website, the data kept on the device and the sales.
 *
 * Online, every sale goes directly to the website. If the website can not be reached, the cashpoint switches to the
 * offline mode: cash sales are checked with the data on the device and queued; as soon as the website can be
 * reached again (tick), the queued sales are sent (each with its id, so a repeated report is booked only once).
 * The offline mode can also be switched on by hand (forcedOffline). Card payments only work online.
 *
 * The acceptance of handed over items (confirm/transfer) works the same way: online directly, offline queued and
 * sent later (the website keeps the first time of an accepted item, so sending again is harmless).
 *
 * Used reactive by the user interface (reactive(new Register(...))), so all state is in plain fields.
 */
export class Register {
  connection: Connection | null = null
  info: SelfInfo | null = null
  /** the website answered the last request */
  reachable = false
  /** offline mode switched on by hand */
  forcedOffline = false
  /** the secret was refused (HTTP 403): the cashpoint has to be set up again */
  invalidSecret = false
  items: Item[] = []
  sellers: Seller[] = []
  loadedAt: number | null = null
  sales: LocalSale[] = []
  transfers: LocalTransfer[] = []
  /** text of the last problem of the connection, for the status */
  lastProblem: string | null = null
  catalog = new Catalog([], [])
  private sending = false

  constructor(private readonly store: CashpointStore, private readonly apiOf: ApiFactory = (c) => new CashpointApi(c.url, c.secret)) {}

  /** online mode: sales go directly to the website */
  get online(): boolean {
    return this.reachable && !this.forcedOffline && !this.invalidSecret
  }

  get queued(): LocalSale[] {
    return this.sales.filter((sale) => sale.state === 'queued').sort((a, b) => a.soldAt - b.soldAt)
  }

  get queuedIds(): Set<number> {
    return queuedItemIds(this.sales)
  }

  get queuedTransfers(): LocalTransfer[] {
    return this.transfers.filter((transfer) => transfer.state === 'queued').sort((a, b) => a.at - b.at)
  }

  get queuedTransferIds(): Set<number> {
    return queuedTransferIds(this.transfers)
  }

  /** sales and acceptances made while offline, not yet sent */
  get queuedCount(): number {
    return this.queued.length + this.queuedTransfers.length
  }

  get cardPayment(): boolean {
    return this.online && this.info?.card_payment === true
  }

  private get api(): CashpointApi {
    if (this.connection === null) {
      throw new Error('cashpoint not set up')
    }
    return this.apiOf(this.connection)
  }

  /** loads the data of the device, then connects to the website */
  async start(connection: Connection | null, forcedOffline: boolean): Promise<void> {
    this.connection = connection
    this.forcedOffline = forcedOffline
    const data = await this.store.loadData()
    this.setData(data.items, data.sellers, data.loadedAt)
    this.sales = await this.store.sales()
    this.transfers = await this.store.transfers()
    if (connection !== null) {
      await this.tick()
    }
  }

  /**
   * tests a new connection (address and secret): the cashpoint of the secret; throws UnreachableError or HttpError
   * (403: invalid secret)
   */
  async test(connection: Connection): Promise<SelfInfo> {
    return this.apiOf(connection).self()
  }

  /** switches to another connection: the data of the former one is deleted (only without queued sales) */
  async setConnection(connection: Connection): Promise<void> {
    const changed = this.connection === null || this.connection.url !== connection.url || this.connection.secret !== connection.secret
    if (changed && this.queuedCount > 0) {
      throw new Error('queued sales')
    }
    if (changed) {
      await this.store.clear()
      this.setData([], [], null)
      this.sales = []
      this.transfers = []
      this.info = null
    }
    this.connection = connection
    this.invalidSecret = false
    await this.tick(true)
  }

  setForcedOffline(forced: boolean): Promise<void> {
    this.forcedOffline = forced
    return forced ? Promise.resolve() : this.tick()
  }

  /**
   * regular check (every few seconds, and when the network comes back): asks the website for the cashpoint (so the
   * state online / offline and whether card payments are possible stay current), sends the queued sales and
   * downloads the data again when it is older than REFRESH_SECONDS (or force)
   */
  async tick(force = false): Promise<void> {
    if (this.connection === null || this.forcedOffline || this.invalidSecret) {
      return
    }
    try {
      this.info = await this.api.self()
      this.reached()
      await this.sendQueued()
      if (force || this.loadedAt === null || now() - this.loadedAt >= REFRESH_SECONDS) {
        await this.refresh()
      }
    } catch (error) {
      this.problem(error)
    }
  }

  /** downloads items and sellers of the website */
  async refresh(): Promise<void> {
    const [items, sellers] = await Promise.all([this.api.items(), this.api.sellers()])
    this.reached()
    const loadedAt = now()
    await this.store.saveData({ items, sellers, loadedAt })
    this.setData(items, sellers, loadedAt)
  }

  /** sends the acceptances and sales made while offline, oldest first; stops when the website can not be reached */
  async sendQueued(): Promise<void> {
    if (this.sending) {
      return
    }
    this.sending = true
    try {
      for (const transfer of this.queuedTransfers) {
        try {
          const answer = await this.api.transfer(transfer.lines.map((line) => line.id), transfer.at)
          this.reached()
          await this.transfered(transfer, answer.results.map((r) => r.result))
        } catch (error) {
          if (error instanceof HttpError && error.status === 400) {
            transfer.state = 'rejected'
            transfer.error = JSON.stringify(error.body)
            await this.saveTransfer(transfer)
            continue
          }
          throw error
        }
      }
      for (const sale of this.queued) {
        try {
          const answer = await this.api.sold(entriesOf(sale.lines), sale.id, sale.soldAt)
          this.reached()
          await this.booked(sale, answer.results.map((r) => r.result))
        } catch (error) {
          if (error instanceof HttpError && error.status === 400) {
            // refused for good (e.g. sold_at too old): kept for the admin, not sent again
            sale.state = 'rejected'
            sale.error = JSON.stringify(error.body)
            await this.saveSale(sale)
            continue
          }
          throw error
        }
      }
    } finally {
      this.sending = false
    }
  }

  /**
   * cash sale of the lines: online directly at the website, otherwise (or if the website can not be reached now)
   * queued; the result tells what was sold (results) or that it is queued
   */
  async sellCash(lines: SaleLine[]): Promise<LocalSale> {
    const sale: LocalSale = {
      id: newSaleId(),
      soldAt: now(),
      payment: 'cash',
      state: 'queued',
      lines: lines.map((line) => ({ ...line })),
      total: totalOf(lines),
    }
    if (this.online) {
      try {
        // no sold_at: sold now
        const answer = await this.api.sold(entriesOf(sale.lines), sale.id)
        this.reached()
        await this.booked(sale, answer.results.map((r) => r.result))
        return sale
      } catch (error) {
        if (!(error instanceof UnreachableError)) {
          this.problem(error)
          throw error
        }
        // the website may have booked it already: the id makes sending it again harmless
        this.problem(error)
      }
    }
    await this.saveSale(sale)
    this.sales.unshift(sale)
    return sale
  }

  /**
   * acceptance of items handed over by a seller: online directly at the website, otherwise (or if the website can
   * not be reached now) queued
   */
  async acceptItems(lines: TransferLine[]): Promise<LocalTransfer> {
    const transfer: LocalTransfer = {
      id: newSaleId(),
      at: now(),
      state: 'queued',
      lines: lines.map((line) => ({ ...line })),
    }
    if (this.online) {
      try {
        const answer = await this.api.transfer(transfer.lines.map((line) => line.id))
        this.reached()
        await this.transfered(transfer, answer.results.map((r) => r.result))
        return transfer
      } catch (error) {
        this.problem(error)
        if (!(error instanceof UnreachableError)) {
          throw error
        }
      }
    }
    await this.saveTransfer(transfer)
    this.transfers.unshift(transfer)
    return transfer
  }

  /** starts a card payment at the SumUp Solo of the cashpoint (online only) */
  async startPayment(lines: SaleLine[]): Promise<Payment> {
    try {
      const payment = await this.api.startPayment(entriesOf(lines))
      this.reached()
      return payment
    } catch (error) {
      this.problem(error)
      throw error
    }
  }

  async paymentStatus(id: number): Promise<Payment> {
    try {
      const payment = await this.api.payment(id)
      this.reached()
      return payment
    } catch (error) {
      // no switch to the offline mode while a payment runs: the status is asked again
      if (error instanceof UnreachableError) {
        this.lastProblem = error.message
      }
      throw error
    }
  }

  async cancelPayment(id: number): Promise<Payment> {
    return this.api.cancelPayment(id)
  }

  /** stores a successful card payment as sale of this device */
  async recordCardSale(payment: Payment, lines: SaleLine[]): Promise<LocalSale> {
    const allSold = payment.sale?.sold === lines.length
    const sale: LocalSale = {
      id: `payment-${payment.id}`,
      soldAt: now(),
      payment: 'card',
      state: 'sent',
      lines: lines.map((line) => ({ ...line })),
      total: payment.amount,
      transactionCode: payment.transaction_code,
    }
    if (allSold) {
      await this.booked(sale, lines.map(() => 'sold' as SaleResult))
    } else {
      sale.error = 'Nicht alle Artikel verbucht, siehe Verkaufslog der Website.'
      await this.saveSale(sale)
      this.sales.unshift(sale)
    }
    return sale
  }

  /** deletes all data of the device (only without queued sales) */
  async clearData(): Promise<void> {
    if (this.queuedCount > 0) {
      throw new Error('queued sales')
    }
    await this.store.clear()
    this.setData([], [], null)
    this.sales = []
    this.transfers = []
  }

  /** a sale booked by the website: results stored, sold items marked on the device */
  private async booked(sale: LocalSale, results: SaleResult[]): Promise<void> {
    sale.state = 'sent'
    sale.results = results
    delete sale.error
    await this.saveSale(sale)
    if (!this.sales.some((s) => s.id === sale.id)) {
      this.sales.unshift(sale)
    }
    for (const [index, line] of sale.lines.entries()) {
      const item = this.items.find((i) => i.id === line.id)
      if (item !== undefined && results[index] === 'sold' && !item.sold) {
        item.sold = true
        await this.store.saveItem(item)
      }
    }
  }

  /** an acceptance reported to the website: results stored, accepted items marked on the device */
  private async transfered(transfer: LocalTransfer, results: TransferResult[]): Promise<void> {
    transfer.state = 'sent'
    transfer.results = results
    delete transfer.error
    await this.saveTransfer(transfer)
    if (!this.transfers.some((t) => t.id === transfer.id)) {
      this.transfers.unshift(transfer)
    }
    for (const [index, line] of transfer.lines.entries()) {
      const item = this.items.find((i) => i.id === line.id)
      const accepted = results[index] === 'transfered' || results[index] === 'already_transfered'
      if (item !== undefined && accepted && !item.transfered) {
        item.transfered = true
        await this.store.saveItem(item)
      }
    }
  }

  private async saveTransfer(transfer: LocalTransfer): Promise<void> {
    await this.store.putTransfer(transfer)
    const index = this.transfers.findIndex((t) => t.id === transfer.id)
    if (index >= 0) {
      this.transfers[index] = transfer
    }
  }

  private async saveSale(sale: LocalSale): Promise<void> {
    await this.store.putSale(sale)
    const index = this.sales.findIndex((s) => s.id === sale.id)
    if (index >= 0) {
      this.sales[index] = sale
    }
  }

  private setData(items: Item[], sellers: Seller[], loadedAt: number | null): void {
    this.items = items
    this.sellers = sellers
    this.loadedAt = loadedAt
    this.catalog = new Catalog(items, sellers)
  }

  private reached(): void {
    this.reachable = true
    this.lastProblem = null
  }

  private problem(error: unknown): void {
    if (error instanceof UnreachableError) {
      this.reachable = false
      this.lastProblem = 'Website nicht erreichbar'
    } else if (error instanceof HttpError && error.status === 403) {
      this.invalidSecret = true
      this.lastProblem = 'Schlüssel der Kasse ungültig'
    } else {
      this.lastProblem = error instanceof Error ? error.message : String(error)
    }
  }
}
