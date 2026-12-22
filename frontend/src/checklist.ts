import { itemStateReached } from './itemState'
import type { Item } from './types'

/** a step of the checklist of a seller (page "Checkliste") */
export interface ChecklistStep {
  title: string
  done: boolean
  /** state of the step, e.g. "12 von 18 Spielen haben ein Etikett." */
  detail: string
  /** page where the step is done */
  to: string
  page: string
}

function games(count: number): string {
  return count === 1 ? '1 Spiel' : `${count} Spiele`
}

/** text of the progress of the items: none, one item, all items, or "<reached> von <count> " + some */
function progress(count: number, reached: number,
  texts: { none: string; oneDone: string; oneOpen: string; allDone: string; some: string }): string {
  if (count === 0) {
    return texts.none
  }
  if (count === 1) {
    return reached === 1 ? texts.oneDone : texts.oneOpen
  }
  return reached === count ? texts.allDone : `${reached} von ${count} ${texts.some}`
}

/**
 * The steps of a seller: profile complete, at least one item entered, a label for all items, all items handed over.
 * A step about the items is not done without items.
 */
export function checklistSteps(profileComplete: boolean, items: Pick<Item, 'state'>[]): ChecklistStep[] {
  const count = items.length
  const labeled = items.filter((item) => itemStateReached(item.state, 'labeled')).length
  const transfered = items.filter((item) => itemStateReached(item.state, 'transfered')).length
  return [
    {
      title: 'Daten vervollständigen',
      done: profileComplete,
      detail: profileComplete
        ? 'Name, Adresse und IBAN sind eingetragen.'
        : 'Trage Deinen Namen, Deine Adresse und Deine IBAN für die Auszahlung ein.',
      to: '/profile',
      page: 'Meine Daten',
    },
    {
      title: 'Spiele eintragen',
      done: count > 0,
      detail: count > 0 ? `${games(count)} eingetragen.` : 'Trage die Spiele ein, die Du verkaufen möchtest.',
      to: '/items',
      page: 'Spiele',
    },
    {
      title: 'Etikettieren',
      done: count > 0 && labeled === count,
      detail: progress(count, labeled, {
        none: 'Erzeuge die Etiketten, sobald Deine Spiele eingetragen sind, und klebe sie auf die Spiele.',
        oneDone: 'Dein Spiel hat ein Etikett.',
        oneOpen: 'Erzeuge das Etikett für Dein Spiel und klebe es auf.',
        allDone: 'Alle Spiele haben ein Etikett.',
        some: 'Spielen haben ein Etikett. Erzeuge die fehlenden und klebe sie auf die Spiele.',
      }),
      to: '/labels',
      page: 'Etiketten',
    },
    {
      title: 'Abgabe',
      done: count > 0 && transfered === count,
      detail: progress(count, transfered, {
        none: 'Gib Deine Spiele mit den Unterlagen zur Abgabe ab.',
        oneDone: 'Dein Spiel ist abgegeben.',
        oneOpen: 'Bring Dein Spiel mit den Unterlagen zur Abgabe.',
        allDone: 'Alle Spiele sind abgegeben.',
        some: 'Spielen abgegeben. Bring die übrigen mit den Unterlagen zur Abgabe.',
      }),
      to: '/handover',
      page: 'Abgabe',
    },
  ]
}
