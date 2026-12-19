import { reactive } from 'vue'
import { ApiError } from './api'

/** simple dialogs that can be opened from everywhere, rendered by App.vue */
interface DialogState {
  confirm: { html: string; resolve: (yes: boolean) => void } | null
  info: { title: string; text: string } | null
  blockedPdf: string | null
}

export const dialogs = reactive<DialogState>({
  confirm: null,
  info: null,
  blockedPdf: null,
})

/** security question, resolves with true for "yes" ('html' may contain markup, never user input) */
export function confirmDialog(html: string): Promise<boolean> {
  return new Promise((resolve) => {
    dialogs.confirm = { html, resolve }
  })
}

export function closeConfirm(yes: boolean): void {
  dialogs.confirm?.resolve(yes)
  dialogs.confirm = null
}

export function infoDialog(title: string, text: string): void {
  dialogs.info = { title, text }
}

export function errorDialog(): void {
  infoDialog('Fehler', 'Leider ist ein Fehler aufgetreten. Bitte lade die Seite neu und versuche es noch einmal.')
}

/** the backend refused to change an item (409): it got a label or was handed over meanwhile, e.g. in another tab */
export function isChangeRefused(error: unknown): boolean {
  return error instanceof ApiError && error.status === 409
}

export function changeRefusedDialog(): void {
  infoDialog('Nicht mehr änderbar', 'Das Spiel hat inzwischen ein Etikett oder wurde schon abgegeben und kann daher '
    + 'nicht mehr geändert werden. Die Liste zeigt jetzt den aktuellen Stand.')
}
