// texts and limits of the item fields, as validated by the backend (ItemController)

export const itemLimits = {
  nameMaxLength: 30,
  publisherMaxLength: 20,
  commentMaxLength: 512,
}

export const itemInvalidTexts = {
  name: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  publisher: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  price: 'Der Preis muss in Schritten von 50 Cent zwischen 1 Euro und 100 Euro liegen.',
  comment: 'Es sind ausschließlich kleine und große Buchstaben, Zahlen, einige Sonderzeichen und Leerzeichen zulässig.',
  boxed_as_new: 'Ungültiger Wert.',
  limit: 'Du hast leider dein Limit an Spielen erreicht.',
}

/** euro input (number, or text like "12,50" / "12.5" / "12 €") -> cent for the backend, NaN if no number */
export function euroToCent(euro: number | string | null): number {
  if (typeof euro === 'number') {
    return Math.round(euro * 100)
  }
  const text = (euro ?? '').replace('€', '').trim().replace(',', '.')
  return /^\d+(\.\d*)?$/.test(text) ? Math.round(parseFloat(text) * 100) : NaN
}

/** cent -> euro text for an input field, e.g. 1250 -> "12,50" */
export function centToEuroText(cent: number): string {
  return (cent / 100).toFixed(2).replace('.', ',')
}
