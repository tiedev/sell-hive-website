// texts and limits of the item fields, as validated by the backend (ItemController)

export const itemLimits = {
  nameMaxLength: 30,
  publisherMaxLength: 20,
}

export const itemInvalidTexts = {
  name: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  publisher: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  price: 'Der Preis muss in Schritten von 50 Cent zwischen 1 Euro und 100 Euro liegen.',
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
