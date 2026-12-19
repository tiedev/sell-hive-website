import { describe, expect, it } from 'vitest'
import { formatIban, splitHouseNumber } from './profileFormat'

describe('splitHouseNumber', () => {
  it.each([
    ['Am Wall 12a', 'Am Wall', '12a'],
    ['Am Wall 12 a', 'Am Wall', '12 a'],
    ['Am Wall 12A', 'Am Wall', '12A'],
    ['Hauptstraße 12-14', 'Hauptstraße', '12-14'],
    ['Lange Reihe 101 - 103', 'Lange Reihe', '101 - 103'],
    ['Hauptstr. 7/1', 'Hauptstr.', '7/1'],
    ['Weg 3b', 'Weg', '3b'],
    ['Straße des 17. Juni 5', 'Straße des 17. Juni', '5'],
    ['Q 7 17', 'Q 7', '17'], // Mannheim
    ['B 75 12', 'B 75', '12'],
    ['Rue de l’Église 4', 'Rue de l’Église', '4'],
    ['  Am Wall 12  ', 'Am Wall', '12'],
  ])('%s → %s | %s', (line, street, houseNumber) => {
    expect(splitHouseNumber(line)).toEqual([street, houseNumber])
  })

  it.each([
    ['without house number', 'Am Wall'],
    ['number inside the street name', 'Straße des 17. Juni'],
    ['number only', '12'],
    ['street of digits only', '12 14'],
    ['number glued to the street', 'Am Wall12'],
    ['empty', ''],
    ['spaces only', '   '],
    ['word after the number', 'Am Wall 12 Hinterhaus'],
  ])('%s: "%s" stays', (_case, line) => {
    expect(splitHouseNumber(line)).toBeNull()
  })
})

describe('formatIban', () => {
  it('groups of four', () => {
    expect(formatIban('DE89370400440532013000')).toBe('DE89 3704 0044 0532 0130 00')
  })

  it('regroups an IBAN with spaces', () => {
    expect(formatIban('DE89 37040044 0532013000')).toBe('DE89 3704 0044 0532 0130 00')
  })

  it('length divisible by four: no trailing space', () => {
    expect(formatIban('BE68539007547034')).toBe('BE68 5390 0754 7034')
  })

  it.each([null, undefined, ''])('none (%s): empty', (iban) => {
    expect(formatIban(iban)).toBe('')
  })
})
