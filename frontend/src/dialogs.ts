import { reactive } from 'vue'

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
