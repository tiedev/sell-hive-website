import type { ItemState } from './types'

const order: ItemState[] = ['created', 'labeled', 'transfered', 'sold']

/** has the item reached the given state (or a later one)? */
export function itemStateReached(current: ItemState, state: ItemState): boolean {
  return order.indexOf(current) >= order.indexOf(state)
}
