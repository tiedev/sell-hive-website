import { readFileSync } from 'node:fs'
import { describe, expect, it } from 'vitest'
import { icons } from './icons'

describe('icons', () => {
  it('favicon.svg shows the same honeycomb as the icon "hive"', () => {
    const favicon = readFileSync(new URL('../public/favicon.svg', import.meta.url), 'utf8')
    const paths = (svg: string) => svg.match(/<path [^>]*\/>/g)
    expect(paths(favicon)).toEqual(paths(icons.hive.svg))
    expect(favicon).toContain(`stroke="${icons.hive.color}"`)
  })
})
