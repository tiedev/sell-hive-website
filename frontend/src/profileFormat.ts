// formatting of the seller profile (page "Meine Daten"), without Vue so that it can be unit tested

/**
 * Splits a trailing house number off a street line, as browsers store and fill street and house number as one line
 * (autocomplete "address-line1"): "Am Wall 12a" → ["Am Wall", "12a"]. Recognised are numbers with a letter and
 * ranges ("12a", "12 a", "12-14", "7/1"); the street keeps at least one letter, so "Straße des 17. Juni" and "12"
 * stay as they are. Returns null if there is no house number at the end.
 */
export function splitHouseNumber(street: string): [street: string, houseNumber: string] | null {
  const match = street.trim().match(/^(.*\p{L}.*?)\s+(\d+(?:\s?[a-zA-Z])?(?:\s?[-/]\s?\d+(?:\s?[a-zA-Z])?)?)$/u)
  return match ? [match[1], match[2]] : null
}

/** IBAN in groups of four, as printed on bank cards; '' for none */
export function formatIban(iban: string | null | undefined): string {
  return (iban ?? '').replace(/\s+/g, '').replace(/(.{4})/g, '$1 ').trim()
}
