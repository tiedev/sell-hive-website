const euro = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' })
const time = new Intl.DateTimeFormat('de-DE', { hour: '2-digit', minute: '2-digit', second: '2-digit' })
const dateTime = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' })

export function formatPrice(cents: number): string {
  return euro.format(cents / 100)
}

/** unix timestamp: time of today, otherwise date and time */
export function formatTime(timestamp: number): string {
  const date = new Date(timestamp * 1000)
  return date.toDateString() === new Date().toDateString() ? time.format(date) : dateTime.format(date)
}

/**
 * address of the website to fill in at the setup: the build for the website (/cashpoint/, see compose service
 * cashpoint-build) sets VITE_SITE_URL to '..', relative to the page; empty for the Android and Windows app
 */
export function defaultSiteUrl(configured: string | undefined = import.meta.env.VITE_SITE_URL, page = location.href): string {
  if (!configured) {
    return ''
  }
  try {
    return new URL(configured, page).href.replace(/\/+$/, '')
  } catch {
    return ''
  }
}
