<script setup lang="ts">
import { computed, nextTick, reactive, ref, watch } from 'vue'
import { api } from '../api'
import { changeRefusedDialog, errorDialog, isChangeRefused } from '../dialogs'
import { formatPrice } from '../format'
import AppIcon from './AppIcon.vue'
import { itemStateReached, stateIconTitle, stateIcons } from '../itemState'
import {
  centToEuroText, euroToCent, isPriceInRange, itemInvalidTexts, itemLimits, itemPriceRange, priceInvalidText,
  priceRangeText, priceStepTitle, stepItemPrice,
} from '../itemValidation'
import { session } from '../session'
import type { Item, ItemInput, ItemSaveResult } from '../types'

/**
 * Items as a table with inline editing, for entering many items quickly:
 * - a changed field is saved when it is left (or a select is changed)
 * - Enter jumps to the same field in the next row, Escape discards the change of the field
 * - the last row adds a new item (Enter or button), afterwards the cursor is in the next new row
 */
const props = defineProps<{
  items: Item[]
  /** limit not reached yet */
  canAdd: boolean
}>()

const emit = defineEmits<{
  saved: [item: Item]
  remove: [item: Item]
  unlabel: [item: Item]
  limitRequest: []
  /** an item could not be changed anymore, the list must be reloaded */
  changeRefused: []
}>()

type Field = keyof ItemInput
const FIELDS: Field[] = ['name', 'publisher', 'price', 'boxed_as_new', 'donation', 'multi_sale']

/** limits of the price from the settings of the admin */
const priceRange = computed(() => itemPriceRange(session.config.itemPriceMin, session.config.itemPriceMax))

interface Draft {
  name: string
  publisher: string
  price: string // euro as text, e.g. "12,50"
  boxed_as_new: boolean
  donation: boolean
  multi_sale: boolean
}

/** item the draft was made from: a new object from the parent means the item changed on the server */
const sources = new Map<number, Item>()
const drafts = reactive<Record<number, Draft>>({})
/** invalid fields per item id ('new' = the row for a new item) */
const errors = reactive<Record<number | 'new', Partial<Record<Field | 'limit', boolean>>>>({ new: {} })
/** fields that were just saved (green for a moment) */
const saved = reactive<Record<number, Partial<Record<Field, boolean>>>>({})

const emptyDraft = (): Draft => ({ name: '', publisher: '', price: '', boxed_as_new: false, donation: false, multi_sale: false })
const newDraft = reactive<Draft>(emptyDraft())
const creating = ref(false)
const table = ref<HTMLTableElement>()

function toDraft(item: Item): Draft {
  return {
    name: item.name,
    publisher: item.publisher ?? '',
    price: centToEuroText(item.price),
    boxed_as_new: item.boxed_as_new,
    donation: item.donation,
    multi_sale: item.multi_sale,
  }
}

// one draft per item; deep 1: also reacts to push / replaced entries, not only to a new array
watch(() => props.items, (items) => {
  const ids = new Set(items.map((item) => item.id))
  for (const item of items) {
    if (sources.get(item.id) !== item) {
      sources.set(item.id, item)
      drafts[item.id] = toDraft(item)
      errors[item.id] = {}
    }
  }
  for (const id of [...sources.keys()].filter((id) => !ids.has(id))) {
    sources.delete(id)
    delete drafts[id]
    delete errors[id]
  }
}, { immediate: true, deep: 1 })

const editable = (item: Item) => item.state === 'created' && item.id in drafts

function fieldClass(id: number | 'new', field: Field): Record<string, boolean> {
  return {
    'is-invalid': !!errors[id]?.[field],
    'is-valid': id !== 'new' && !!saved[id]?.[field],
  }
}

/** value for the backend */
function payloadValue(draft: Draft, field: Field): string | number | boolean {
  return field === 'price' ? euroToCent(draft.price) : draft[field]
}

/** the saved price is outside the limits set later: it stays until the item is changed, then it has to be adjusted */
function savedPriceOutOfRange(item: Item): boolean {
  return drafts[item.id]?.price === centToEuroText(item.price) && !isPriceInRange(item.price, priceRange.value)
}

function priceTitle(item: Item | null): string {
  if (item ? errors[item.id]?.price : errors.new.price) {
    return priceInvalidText(priceRange.value)
  }
  if (item && savedPriceOutOfRange(item)) {
    return `Der Preis liegt außerhalb der aktuellen Preisgrenzen (${priceRangeText(priceRange.value)}) und muss beim `
      + 'nächsten Ändern des Spiels angepasst werden.'
  }
  return priceStepTitle
}

/**
 * Saves the field together with the other changed fields of the row: a change refused because of a price outside
 * the limits is saved with the adjusted price then.
 */
async function saveField(item: Item, field: Field): Promise<void> {
  const draft = drafts[item.id]
  const original = toDraft(item)
  const changed = FIELDS.filter((key) => payloadValue(draft, key) !== payloadValue(original, key))
  if (!changed.includes(field)) {
    errors[item.id][field] = false
    if (!changed.length) {
      return
    }
  }
  try {
    const result = await api.editItem(item.id, Object.fromEntries(changed.map((key) => [key, payloadValue(draft, key)])))
    if (result.valid && result.item) {
      emit('saved', result.item)
      saved[item.id] = { ...saved[item.id], ...Object.fromEntries(changed.map((key) => [key, true])) }
      setTimeout(() => saved[item.id] && changed.forEach((key) => (saved[item.id][key] = false)), 1500)
    } else {
      for (const key of FIELDS) {
        errors[item.id][key] = !!result[key]
      }
    }
  } catch (error) {
    if (isChangeRefused(error)) {
      changeRefusedDialog()
      emit('changeRefused')
    } else {
      errorDialog()
    }
  }
}

function revertField(item: Item, field: Field): void {
  ;(drafts[item.id] as unknown as Record<Field, unknown>)[field] = toDraft(item)[field]
  errors[item.id][field] = false
}

async function create(): Promise<void> {
  if (creating.value || !props.canAdd) {
    return
  }
  creating.value = true
  try {
    const result: ItemSaveResult = await api.createItem({
      name: newDraft.name,
      publisher: newDraft.publisher,
      price: euroToCent(newDraft.price),
      boxed_as_new: newDraft.boxed_as_new,
      ...(session.permissions.donation ? { donation: newDraft.donation } : {}),
      ...(session.permissions.multiSale ? { multi_sale: newDraft.multi_sale } : {}),
    })
    if (result.valid && result.item) {
      emit('saved', result.item)
      errors.new = {}
      Object.assign(newDraft, emptyDraft())
      await nextTick()
      focusCell(props.items.length, 0)
    } else {
      errors.new = {
        name: !!result.name, publisher: !!result.publisher, price: !!result.price,
        boxed_as_new: !!result.boxed_as_new, donation: !!result.donation, multi_sale: !!result.multi_sale,
        limit: !!result.limit,
      }
    }
  } catch {
    errorDialog()
  } finally {
    creating.value = false
  }
}

function focusCell(row: number, col: number): boolean {
  const cell = table.value?.querySelector<HTMLElement>(`[data-row="${row}"][data-col="${col}"]`)
  cell?.focus()
  if (cell instanceof HTMLInputElement) {
    cell.select()
  }
  return !!cell
}

/** Enter: next row with an editable field in this column (blur saves the current field) */
function onEnter(row: number, col: number): void {
  if (row === props.items.length) {
    create()
    return
  }
  for (let next = row + 1; next <= props.items.length; next++) {
    if (focusCell(next, col)) {
      return
    }
  }
}
</script>

<template>
  <div class="table-responsive">
    <table ref="table" class="table table-sm table-hover align-middle item-table">
      <thead>
        <tr>
          <th class="text-end">#</th>
          <th>Spielename</th>
          <th>Verlag oder Autor</th>
          <th>Preis</th>
          <th title="Originalverpackt">OVP</th>
          <th v-if="session.permissions.donation" title="Die Kasse kann beim Verkauf eine Spende annehmen">Spenden</th>
          <th v-if="session.permissions.multiSale" title="Das Spiel kann mehrfach verkauft werden">mehrfach</th>
          <th>Status</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        <tr v-for="(item, row) in items" :key="item.id">
          <td class="text-end text-muted">{{ row + 1 }}</td>

          <template v-if="editable(item)">
            <td>
              <input v-model="drafts[item.id].name" type="text" class="form-control form-control-sm"
                     :class="fieldClass(item.id, 'name')" :maxlength="itemLimits.nameMaxLength"
                     :title="errors[item.id]?.name ? itemInvalidTexts.name : ''" :data-row="row" :data-col="0"
                     @change="saveField(item, 'name')" @keydown.enter.prevent="onEnter(row, 0)"
                     @keydown.esc="revertField(item, 'name')">
            </td>
            <td>
              <input v-model="drafts[item.id].publisher" type="text" class="form-control form-control-sm"
                     :class="fieldClass(item.id, 'publisher')" :maxlength="itemLimits.publisherMaxLength"
                     :title="errors[item.id]?.publisher ? itemInvalidTexts.publisher : ''" :data-row="row"
                     :data-col="1" @change="saveField(item, 'publisher')" @keydown.enter.prevent="onEnter(row, 1)"
                     @keydown.esc="revertField(item, 'publisher')">
            </td>
            <td>
              <div class="input-group input-group-sm price">
                <input v-model="drafts[item.id].price" type="text" inputmode="decimal" maxlength="6"
                       class="form-control"
                       :class="{ ...fieldClass(item.id, 'price'), 'border-warning': savedPriceOutOfRange(item) && !errors[item.id]?.price }"
                       :title="priceTitle(item)" :data-row="row" :data-col="2"
                       @blur="saveField(item, 'price')" @keydown.enter.prevent="onEnter(row, 2)"
                       @keydown.up.prevent="drafts[item.id].price = stepItemPrice(drafts[item.id].price, 1, priceRange)"
                       @keydown.down.prevent="drafts[item.id].price = stepItemPrice(drafts[item.id].price, -1, priceRange)"
                       @keydown.esc="revertField(item, 'price')">
                <span class="input-group-text">€</span>
              </div>
            </td>
            <td class="text-center">
              <input v-model="drafts[item.id].boxed_as_new" type="checkbox" class="form-check-input"
                     :class="fieldClass(item.id, 'boxed_as_new')" title="Spiel ist noch eingeschweißt (OVP)"
                     :data-row="row" :data-col="3" @change="saveField(item, 'boxed_as_new')"
                     @keydown.enter.prevent="onEnter(row, 3)">
            </td>
            <td v-if="session.permissions.donation" class="text-center">
              <input v-model="drafts[item.id].donation" type="checkbox" class="form-check-input"
                     :class="fieldClass(item.id, 'donation')" title="Spenden annehmen" :data-row="row" :data-col="4"
                     @change="saveField(item, 'donation')" @keydown.enter.prevent="onEnter(row, 4)">
            </td>
            <td v-if="session.permissions.multiSale" class="text-center">
              <input v-model="drafts[item.id].multi_sale" type="checkbox" class="form-check-input"
                     :class="fieldClass(item.id, 'multi_sale')" title="mehrfach verkaufen" :data-row="row"
                     :data-col="5" @change="saveField(item, 'multi_sale')" @keydown.enter.prevent="onEnter(row, 5)">
            </td>
          </template>

          <template v-else>
            <td>{{ item.name }}</td>
            <td>{{ item.publisher }}</td>
            <td class="text-nowrap">{{ formatPrice(item.price) }}</td>
            <td class="text-center">
              <AppIcon name="cube" :inactive="!item.boxed_as_new"
                       :title="item.boxed_as_new ? 'Spiel ist ungeöffnet. (OVP)' : 'Spiel ist geöffnet.'" />
            </td>
            <td v-if="session.permissions.donation" class="text-center">{{ item.donation ? '✓' : '' }}</td>
            <td v-if="session.permissions.multiSale" class="text-center">{{ item.multi_sale ? '✓' : '' }}</td>
          </template>

          <td class="text-nowrap">
            <AppIcon v-for="icon in stateIcons" :key="icon.state" :name="icon.icon" class="me-1"
                     :inactive="!itemStateReached(item.state, icon.state)" :title="stateIconTitle(item.state, icon)" />
          </td>
          <td class="text-nowrap text-end">
            <button v-if="editable(item)" type="button" class="btn btn-sm btn-outline-danger" tabindex="-1"
                    @click="emit('remove', item)">löschen</button>
            <button v-if="item.state === 'labeled'" type="button" class="btn btn-sm btn-outline-secondary"
                    tabindex="-1" @click="emit('unlabel', item)">Etikett nochmal?</button>
          </td>
        </tr>

        <!-- new item -->
        <tr v-if="canAdd" class="table-light">
          <td class="text-end text-muted">{{ items.length + 1 }}</td>
          <td>
            <input v-model="newDraft.name" type="text" class="form-control form-control-sm"
                   :class="fieldClass('new', 'name')" :maxlength="itemLimits.nameMaxLength"
                   placeholder="neues Spiel" :title="errors.new.name ? itemInvalidTexts.name : ''"
                   :data-row="items.length" :data-col="0" @keydown.enter.prevent="create">
          </td>
          <td>
            <input v-model="newDraft.publisher" type="text" class="form-control form-control-sm"
                   :class="fieldClass('new', 'publisher')" :maxlength="itemLimits.publisherMaxLength"
                   :title="errors.new.publisher ? itemInvalidTexts.publisher : ''" :data-row="items.length"
                   :data-col="1" @keydown.enter.prevent="create">
          </td>
          <td>
            <div class="input-group input-group-sm price">
              <input v-model="newDraft.price" type="text" inputmode="decimal" maxlength="6" class="form-control" placeholder="Preis"
                     :class="fieldClass('new', 'price')" :title="priceTitle(null)"
                     :data-row="items.length" :data-col="2" @keydown.enter.prevent="create"
                     @keydown.up.prevent="newDraft.price = stepItemPrice(newDraft.price, 1, priceRange)"
                     @keydown.down.prevent="newDraft.price = stepItemPrice(newDraft.price, -1, priceRange)">
              <span class="input-group-text">€</span>
            </div>
          </td>
          <td class="text-center">
            <input v-model="newDraft.boxed_as_new" type="checkbox" class="form-check-input"
                   title="Spiel ist noch eingeschweißt (OVP)" :data-row="items.length" :data-col="3"
                   @keydown.enter.prevent="create">
          </td>
          <td v-if="session.permissions.donation" class="text-center">
            <input v-model="newDraft.donation" type="checkbox" class="form-check-input"
                   :class="fieldClass('new', 'donation')" title="Spenden annehmen" :data-row="items.length"
                   :data-col="4" @keydown.enter.prevent="create">
          </td>
          <td v-if="session.permissions.multiSale" class="text-center">
            <input v-model="newDraft.multi_sale" type="checkbox" class="form-check-input"
                   :class="fieldClass('new', 'multi_sale')" title="mehrfach verkaufen" :data-row="items.length"
                   :data-col="5" @keydown.enter.prevent="create">
          </td>
          <td></td>
          <td class="text-end">
            <button type="button" class="btn btn-sm btn-primary text-nowrap" :disabled="creating" @click="create">
              hinzufügen
            </button>
          </td>
        </tr>
      </tbody>
    </table>
  </div>

  <div v-if="Object.values(errors).some((fields) => Object.values(fields).some(Boolean))"
       class="alert alert-danger py-2" role="alert">
    <template v-if="errors.new.limit">{{ itemInvalidTexts.limit }}</template>
    <template v-else>
      Rot markierte Felder sind ungültig (Details beim Darüberfahren mit der Maus) und wurden nicht gespeichert.
      <br>Spielename und Verlag: nur Buchstaben (auch Umlaute), Zahlen, Leerzeichen und /_+&amp;.-
      · Preis: {{ priceRangeText(priceRange) }} in Schritten von 50 Cent.
    </template>
  </div>

  <div v-if="!canAdd" class="alert alert-warning py-2" role="alert">
    {{ itemInvalidTexts.limit }}
    <button type="button" class="btn btn-sm btn-success ms-2" @click="emit('limitRequest')">mehr Spiele?</button>
  </div>

  <p class="small text-muted">
    Änderungen werden beim Verlassen eines Feldes gespeichert. Enter springt in die nächste Zeile bzw. fügt das neue
    Spiel hinzu, Esc verwirft die Änderung eines Feldes. Nur Spiele ohne Etikett können bearbeitet werden.
    <template v-if="items.some((item) => editable(item) && savedPriceOutOfRange(item))">
      Orange umrandete Preise liegen außerhalb der aktuellen Preisgrenzen ({{ priceRangeText(priceRange) }}): Sie bleiben
      so, bis das Spiel geändert wird, dann muss der Preis angepasst werden.
    </template>
  </p>
</template>

<style scoped>
.item-table .price {
  width: 7.5rem;
}

.item-table td {
  min-width: 3rem;
}
</style>
