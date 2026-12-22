import type { IconName } from './icons'
import type { ItemState } from './types'

/** the states of an item in the order they are reached */
export const itemStateOrder: ItemState[] = ['created', 'labeled', 'transfered', 'sold']

/** has the item reached the given state (or a later one)? */
export function itemStateReached(current: ItemState, state: ItemState): boolean {
  return itemStateOrder.indexOf(current) >= itemStateOrder.indexOf(state)
}

/** icons for the progress of an item (AppIcon, grey while not reached) */
export const stateIcons: { state: ItemState; icon: IconName; yes: string; no: string }[] = [
  { state: 'labeled', icon: 'tag', yes: 'Etikett wurde bereits erstellt.', no: 'Etikett wurde noch nicht erstellt.' },
  { state: 'transfered', icon: 'shop', yes: 'Spiel abgegeben.', no: 'Spiel nicht abgegeben.' },
  { state: 'sold', icon: 'coins', yes: 'Spiel wurde verkauft.', no: 'Spiel nicht verkauft.' },
]

export function stateIconTitle(current: ItemState, icon: (typeof stateIcons)[number]): string {
  return itemStateReached(current, icon.state) ? icon.yes : icon.no
}
