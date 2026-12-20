import { describe, expect, it } from 'vitest'
import { formatPrice } from './format'
import { isPriceInRange, itemPriceRange, priceInvalidText, stepEuroText, stepItemPrice } from './itemValidation'

describe('stepEuroText', () => {
  it.each([
    ['12,50', 1, '13,00'],
    ['12,50', -1, '12,00'],
    ['12,30', 1, '12,50'], // to the next multiple of 50 cent
    ['12,30', -1, '12,00'],
    ['12,80', 1, '13,00'],
    ['12,80', -1, '12,50'],
    ['12', 1, '12,50'],
    ['12.5', -1, '12,00'], // point as decimal separator
    ['12,50 €', 1, '13,00'],
    ['0,50', -1, '0,00'],
    ['0,00', -1, '0,00'], // not below min
    ['', 1, '0,00'], // empty: min
    ['abc', -1, '0,00'],
  ] as const)('%s, direction %d -> %s', (text, direction, expected) => {
    expect(stepEuroText(text, direction)).toBe(expected)
  })

  it('respects min and max', () => {
    expect(stepEuroText('', 1, 100, 10000)).toBe('1,00')
    expect(stepEuroText('1,00', -1, 100, 10000)).toBe('1,00')
    expect(stepEuroText('0,20', 1, 100, 10000)).toBe('1,00')
    expect(stepEuroText('100,00', 1, 100, 10000)).toBe('100,00')
    expect(stepEuroText('150', -1, 100, 10000)).toBe('100,00')
  })
})

describe('stepItemPrice', () => {
  const range = itemPriceRange(100, 10000)

  it('stays between minimum and maximum price', () => {
    expect(stepItemPrice('', 1, range)).toBe('1,00')
    expect(stepItemPrice('', -1, range)).toBe('1,00')
    expect(stepItemPrice('1,00', -1, range)).toBe('1,00')
    expect(stepItemPrice('1,00', 1, range)).toBe('1,50')
    expect(stepItemPrice('99,50', 1, range)).toBe('100,00')
    expect(stepItemPrice('100,00', 1, range)).toBe('100,00')
  })

  it('without limits: technical limits 0,50 to 327,50 euro', () => {
    const open = itemPriceRange(null, null)
    expect(stepItemPrice('', 1, open)).toBe('0,50')
    expect(stepItemPrice('0,50', -1, open)).toBe('0,50')
    expect(stepItemPrice('327,50', 1, open)).toBe('327,50')
  })
})

describe('itemPriceRange', () => {
  it('uses the technical limits for missing values', () => {
    expect(itemPriceRange(null, null)).toEqual({ min: 50, max: 32750 })
    expect(itemPriceRange(undefined, 2000)).toEqual({ min: 50, max: 2000 })
    expect(itemPriceRange(300, null)).toEqual({ min: 300, max: 32750 })
  })

  it('checks prices', () => {
    const range = itemPriceRange(100, 10000)
    expect(isPriceInRange(100, range)).toBe(true)
    expect(isPriceInRange(10000, range)).toBe(true)
    expect(isPriceInRange(50, range)).toBe(false)
    expect(isPriceInRange(10050, range)).toBe(false)
    expect(isPriceInRange(1220, range)).toBe(false) // not in steps of 50 cent
    expect(isPriceInRange(Number.NaN, range)).toBe(false)
  })

  it('names the limits in the message', () => {
    expect(priceInvalidText(itemPriceRange(100, 10000)))
      .toBe(`Der Preis muss in Schritten von 50 Cent zwischen ${formatPrice(100)} und ${formatPrice(10000)} liegen.`)
  })
})
