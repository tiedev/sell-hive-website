import { describe, expect, it } from 'vitest'
import { codeOfScan, ScanFilter } from './scanner'

describe('scanner', () => {
  it('takes the code of the item from the barcode text', () => {
    expect(codeOfScan('I211')).toBe('I211')
    expect(codeOfScan('*I211*')).toBe('I211')
    expect(codeOfScan(' i211\n')).toBe('I211')
  })

  it('counts a label once while it stays in front of the camera', () => {
    const filter = new ScanFilter(1500)
    expect(filter.accept('I211', 0)).toBe(true)
    expect(filter.accept('I211', 150)).toBe(false)
    // still seen: the pause starts again
    expect(filter.accept('I211', 1400)).toBe(false)
    expect(filter.accept('I212', 1500)).toBe(true)
    expect(filter.accept('I211', 1600)).toBe(true)
    // out of sight long enough: a new scan
    expect(filter.accept('I211', 3200)).toBe(true)
  })
})
