import { backendUrl } from './api'
import { dialogs } from './dialogs'

/** opens a generated pdf in a new tab, shows a hint if the pop-up blocker prevents that */
export function openPdf(path: string | undefined): void {
  if (!path) {
    return
  }
  const opened = window.open(backendUrl(path), '_blank')
  if (opened) {
    opened.focus()
  } else {
    dialogs.blockedPdf = backendUrl(path)
  }
}
