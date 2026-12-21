import { describe, expect, it } from 'vitest'
import { defaultSiteUrl } from './format'

describe('defaultSiteUrl', () => {
  it('is the parent of /cashpoint/ in the build for the website', () => {
    expect(defaultSiteUrl('..', 'https://site.example/flohmarkt/cashpoint/index.html')).toBe('https://site.example/flohmarkt')
    expect(defaultSiteUrl('..', 'https://site.example/cashpoint/')).toBe('https://site.example')
  })

  it('is empty without configuration (Android and Windows app)', () => {
    expect(defaultSiteUrl(undefined, 'https://localhost/')).toBe('')
    expect(defaultSiteUrl('', 'app://kasse/index.html')).toBe('')
  })
})
