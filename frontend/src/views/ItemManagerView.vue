<script setup lang="ts">
import { onMounted, ref } from 'vue'
import ItemEditorModal from '../components/ItemEditorModal.vue'
import LimitRequestModal from '../components/LimitRequestModal.vue'
import { api } from '../api'
import { confirmDialog, errorDialog } from '../dialogs'
import { formatPrice } from '../format'
import { itemStateReached } from '../itemState'
import { session } from '../session'
import type { Item, ItemState } from '../types'

const items = ref<Item[]>([])
const limit = ref<number | null>(null)

/** item editor: null = closed, 'new' = add item, number = edit item with this id */
const editor = ref<'new' | number | null>(null)
const limitRequestOpen = ref(false)

const stateIcons: { state: ItemState; icon: string; yes: string; no: string }[] = [
  { state: 'labeled', icon: 'tag_blue', yes: 'Etikett wurde bereits erzeugt.', no: 'Etikett wurde noch nicht erzeugt.' },
  { state: 'transfered', icon: 'shop', yes: 'Spiel abgegeben.', no: 'Spiel nicht abgegeben.' },
  { state: 'sold', icon: 'coins', yes: 'Spiel wurde verkauft.', no: 'Spiel nicht verkauft.' },
]

async function load(): Promise<void> {
  try {
    const [loadedItems, loadedLimit] = await Promise.all([api.items(), api.limit()])
    items.value = loadedItems
    limit.value = loadedLimit.current
  } catch {
    errorDialog()
  }
}

function replaceItem(item: Item): void {
  const index = items.value.findIndex((existing) => existing.id === item.id)
  if (index >= 0) {
    items.value[index] = item
  } else {
    items.value.push(item)
  }
}

function onSaved(item: Item): void {
  editor.value = null
  replaceItem(item)
}

async function unlabel(item: Item): Promise<void> {
  if (await confirmDialog('Spiel beim Erstellen von Etiketten wirklich erneut berücksichtigen?')) {
    await unlabelItems([item])
  }
}

async function unlabelAll(): Promise<void> {
  if (await confirmDialog('Wirklich <b>alle</b> Spiele beim Erstellen von Etiketten erneut berücksichtigen?')) {
    await unlabelItems(items.value.filter((item) => item.state === 'labeled'))
  }
}

async function unlabelItems(toUnlabel: Item[]): Promise<void> {
  try {
    const results = await Promise.all(toUnlabel.map((item) => api.editItem(item.id, { unlabel: true })))
    results.forEach((result) => result.item && replaceItem(result.item))
  } catch {
    errorDialog()
  }
}

async function remove(item: Item): Promise<void> {
  if (!(await confirmDialog('Spiel wirklich löschen?'))) {
    return
  }
  try {
    await api.deleteItem(item.id)
    items.value = items.value.filter((existing) => existing.id !== item.id)
  } catch {
    errorDialog()
  }
}

onMounted(load)
</script>

<template>
  <h1 class="mb-4">Spiele eingeben und verwalten</h1>

  <div class="row g-3">

    <div v-for="item in items" :key="item.id" class="col-sm-12 col-md-6 col-lg-4">
      <div class="card h-100">
        <div class="card-header fw-bold">
          <img v-if="item.comment" src="img/icons/comment.png" class="float-end" :title="item.comment" alt="Notiz">
          {{ item.name }} ({{ item.publisher }})
        </div>
        <div class="card-body">
          <h6 class="card-subtitle mb-2 text-muted">für {{ formatPrice(item.price) }}</h6>
        </div>
        <div class="card-footer bg-white border-top-0 d-flex justify-content-between">
          <img :src="item.boxed_as_new ? 'img/icons/ice_cube.png' : 'img/icons/ice_cube_inactive.png'"
               :title="item.boxed_as_new ? 'Spiel ist ungeöffnet. (OVP)' : 'Spiel ist geöffnet.'" alt="OVP">
          <span>
            <img v-for="icon in stateIcons" :key="icon.state"
                 :src="`img/icons/${icon.icon}${itemStateReached(item.state, icon.state) ? '' : '_inactive'}.png`"
                 :title="itemStateReached(item.state, icon.state) ? icon.yes : icon.no" :alt="icon.state">
          </span>
        </div>
        <div class="card-footer">
          <template v-if="item.state === 'created'">
            <button type="button" class="btn btn-sm btn-outline-warning me-1"
                    :disabled="session.config.itemsTransferred" @click="editor = item.id">bearbeiten</button>
            <button type="button" class="btn btn-sm btn-outline-danger"
                    :disabled="session.config.itemsTransferred" @click="remove(item)">löschen</button>
          </template>
          <button v-if="item.state === 'labeled'" type="button" class="btn btn-sm btn-outline-secondary"
                  @click="unlabel(item)">Etikett nochmal?</button>
        </div>
      </div>
    </div>

    <div class="col-sm-12 col-md-6 col-lg-4">
      <div class="card h-100" style="min-height: 275px">
        <div class="card-header fw-bold">
          {{ items.length }} / {{ limit ?? '?' }} Spiele
        </div>
        <div class="card-body d-flex justify-content-center">
          <template v-if="session.config.itemsTransferred">
            Die eingetragenen Daten wurden ins Kassensystem übernommen, Spiele hinzuzufügen oder zu bearbeiten ist
            leider nicht mehr möglich.
          </template>
          <button v-else type="button" class="btn btn-lg btn-primary align-self-center" @click="editor = 'new'">
            Spiel hinzufügen
          </button>
        </div>
        <div class="card-footer">
          <button type="button" class="btn btn-sm btn-success me-1" :disabled="session.config.itemsTransferred"
                  @click="limitRequestOpen = true">mehr Spiele?</button>
          <button type="button" class="btn btn-sm btn-outline-secondary" @click="unlabelAll">
            alle Etiketten nochmal?
          </button>
        </div>
      </div>
    </div>

  </div>

  <ItemEditorModal v-if="editor !== null" :item-id="editor === 'new' ? undefined : editor"
                   @close="editor = null" @saved="onSaved" />
  <LimitRequestModal v-if="limitRequestOpen" :current-limit="limit ?? 0" @close="limitRequestOpen = false" />
</template>
