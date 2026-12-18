import type { ItemState } from './types'

const order: ItemState[] = ['created', 'labeled', 'transfered', 'sold']

/** has the item reached the given state (or a later one)? */
export function itemStateReached(current: ItemState, state: ItemState): boolean {
  return order.indexOf(current) >= order.indexOf(state)
}

/** icons for the progress of an item (file name in img/icons, '_inactive' is appended if not reached) */
export const stateIcons: { state: ItemState; icon: string; yes: string; no: string }[] = [
  { state: 'labeled', icon: 'tag_blue', yes: 'Etikett wurde bereits erzeugt.', no: 'Etikett wurde noch nicht erzeugt.' },
  { state: 'transfered', icon: 'shop', yes: 'Spiel abgegeben.', no: 'Spiel nicht abgegeben.' },
  { state: 'sold', icon: 'coins', yes: 'Spiel wurde verkauft.', no: 'Spiel nicht verkauft.' },
]

export function stateIconSrc(current: ItemState, icon: (typeof stateIcons)[number]): string {
  return `img/icons/${icon.icon}${itemStateReached(current, icon.state) ? '' : '_inactive'}.png`
}

export function stateIconTitle(current: ItemState, icon: (typeof stateIcons)[number]): string {
  return itemStateReached(current, icon.state) ? icon.yes : icon.no
}
