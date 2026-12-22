import { describe, expect, it } from 'vitest'
import { checklistSteps } from './checklist'
import type { ItemState } from './types'

const items = (...states: ItemState[]) => states.map((state) => ({ state }))
const done = (profileComplete: boolean, list: { state: ItemState }[]) =>
  checklistSteps(profileComplete, list).map((step) => step.done)

describe('checklist of a seller', () => {
  it('new seller: nothing done', () => {
    expect(done(false, [])).toEqual([false, false, false, false])
  })

  it('profile complete, no items: the item steps are not done', () => {
    expect(done(true, [])).toEqual([true, false, false, false])
  })

  it('items entered, not all labeled', () => {
    const steps = checklistSteps(true, items('created', 'labeled', 'labeled'))
    expect(steps.map((step) => step.done)).toEqual([true, true, false, false])
    expect(steps[1].detail).toBe('3 Spiele eingetragen.')
    expect(steps[2].detail).toContain('2 von 3 Spielen haben ein Etikett.')
    expect(steps[3].detail).toContain('0 von 3 Spielen abgegeben.')
  })

  it('handed over and sold items count as labeled and handed over', () => {
    expect(done(true, items('labeled', 'transfered', 'sold'))).toEqual([true, true, true, false])
    expect(done(true, items('transfered', 'sold'))).toEqual([true, true, true, true])
  })

  it('one item: singular', () => {
    const steps = checklistSteps(false, items('sold'))
    expect(steps[1].detail).toBe('1 Spiel eingetragen.')
    expect(steps[3].detail).toBe('Dein Spiel ist abgegeben.')
    expect(checklistSteps(false, items('created'))[2].detail).toBe('Erstelle das Etikett für Dein Spiel und klebe es auf.')
    expect(checklistSteps(false, items('labeled', 'sold'))[2].detail).toBe('Alle Spiele haben ein Etikett.')
  })
})
