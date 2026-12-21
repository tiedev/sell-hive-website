import { describe, expect, it } from 'vitest'
import { setupCodeSvg, setupCodeText } from './cashpointSetupCode'

describe('setup code of a cashpoint', () => {
  it('is JSON with the type, the address of the website and the secret', () => {
    expect(JSON.parse(setupCodeText('https://site.example/flohmarkt', 'a1b2c3'))).toEqual({
      type: 'sell-hive-cashpoint', url: 'https://site.example/flohmarkt', secret: 'a1b2c3',
    })
  })

  it('is drawn as SVG', async () => {
    const svg = await setupCodeSvg('https://site.example', 'a1b2c3')
    expect(svg).toMatch(/^<svg [^>]*viewBox/)
    expect(svg).not.toContain('a1b2c3')
  })
})
