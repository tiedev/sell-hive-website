import { describe, expect, it } from 'vitest'
import { stepEuroText, stepItemPrice } from './itemValidation'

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
  it('stays between 1 and 100 euro', () => {
    expect(stepItemPrice('', 1)).toBe('1,00')
    expect(stepItemPrice('', -1)).toBe('1,00')
    expect(stepItemPrice('1,00', -1)).toBe('1,00')
    expect(stepItemPrice('1,00', 1)).toBe('1,50')
    expect(stepItemPrice('99,50', 1)).toBe('100,00')
    expect(stepItemPrice('100,00', 1)).toBe('100,00')
  })
})
