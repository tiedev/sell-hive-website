// texts and limits of the item fields, as validated by the backend (ItemController)

import { formatPrice } from './format'

export const itemLimits = {
  nameMaxLength: 30,
  publisherMaxLength: 20,
}

export const itemInvalidTexts = {
  name: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  publisher: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  boxed_as_new: 'Ungültiger Wert.',
  limit: 'Du hast leider dein Limit an Spielen erreicht.',
}

/**
 * decimal input text like "12,50 €" or "3,5 %" -> number, NaN if no number: all "€", "%" and spaces are removed,
 * the decimal comma may also be a point (more than one is no number)
 */
export function parseDecimal(text: string | null): number {
  const value = (text ?? '').replace(/[€%\s]/g, '').replace(/,/g, '.')
  return /^\d+(\.\d*)?$/.test(value) ? parseFloat(value) : NaN
}

/** euro input (number, or text like "12,50" / "12.5" / "12 €") -> cent for the backend, NaN if no number */
export function euroToCent(euro: number | string | null): number {
  if (typeof euro === 'number') {
    return Math.round(euro * 100)
  }
  return Math.round(parseDecimal(euro) * 100)
}

/** cent -> euro text for an input field, e.g. 1250 -> "12,50" */
export function centToEuroText(cent: number): string {
  return (cent / 100).toFixed(2).replace('.', ',')
}

/** step of the arrow keys in price fields */
export const PRICE_STEP_CENT = 50

/**
 * euro text of a price field one step up (direction 1, arrow up) or down (-1, arrow down): to the next multiple of
 * 50 cent, within min and max; an empty field or no number starts at min. E.g. "12,30" up -> "12,50", down -> "12,00"
 */
export function stepEuroText(text: string | null, direction: 1 | -1, minCent = 0, maxCent = Infinity): string {
  const cent = euroToCent(text)
  let next = minCent
  if (!Number.isNaN(cent)) {
    next = direction > 0
      ? Math.floor(cent / PRICE_STEP_CENT) * PRICE_STEP_CENT + PRICE_STEP_CENT
      : Math.ceil(cent / PRICE_STEP_CENT) * PRICE_STEP_CENT - PRICE_STEP_CENT
  }
  return centToEuroText(Math.min(maxCent, Math.max(minCent, next)))
}

/** technical limits of an item price (the column item.price in the backend is a SMALLINT), as in the backend (SettingService) */
export const PRICE_MIN_CENT = 50
export const PRICE_MAX_CENT = 32750

/** limits of the item price in cent that apply */
export interface PriceRange {
  min: number
  max: number
}

/** limits from the settings (null: no limit, then the technical limit) */
export function itemPriceRange(minCent: number | null | undefined, maxCent: number | null | undefined): PriceRange {
  return {
    min: Math.max(minCent ?? PRICE_MIN_CENT, PRICE_MIN_CENT),
    max: Math.min(maxCent ?? PRICE_MAX_CENT, PRICE_MAX_CENT),
  }
}

/** a valid item price in cent: in steps of 50 cent within the range */
export function isPriceInRange(cent: number, range: PriceRange): boolean {
  return Number.isInteger(cent) && cent >= range.min && cent <= range.max && cent % PRICE_STEP_CENT === 0
}

/** e.g. "1,00 € bis 100,00 €" */
export function priceRangeText(range: PriceRange): string {
  return `${formatPrice(range.min)} bis ${formatPrice(range.max)}`
}

export function priceInvalidText(range: PriceRange): string {
  return `Der Preis muss in Schritten von 50 Cent zwischen ${formatPrice(range.min)} und ${formatPrice(range.max)} liegen.`
}

/** item price one step up or down, within the range */
export function stepItemPrice(text: string | null, direction: 1 | -1, range: PriceRange): string {
  return stepEuroText(text, direction, range.min, range.max)
}

/** tooltip of the price fields */
export const priceStepTitle = 'Pfeiltasten: in Schritten von 50 Cent ändern'
