import type { PhpDateTime } from './types'

const euro = new Intl.NumberFormat('de-DE', { style: 'currency', currency: 'EUR' })
const date = new Intl.DateTimeFormat('de-DE', { day: '2-digit', month: '2-digit', year: 'numeric' })

export function formatPrice(cents: number): string {
  return euro.format(cents / 100)
}

/** PHP DateTime ("2025-03-07 00:00:00.000000") -> "yyyy-mm-dd" */
export function phpDateToIso(value: PhpDateTime | null): string {
  return value ? value.date.substring(0, 10) : ''
}

export function formatPhpDate(value: PhpDateTime | null): string {
  return formatIsoDate(phpDateToIso(value))
}

/** "yyyy-mm-dd" -> "dd.mm.yyyy"; '' for none */
export function formatIsoDate(value: string | null): string {
  if (!value) {
    return ''
  }
  const [y, m, d] = value.split('-').map(Number)
  return date.format(new Date(y, m - 1, d))
}

export function tomorrowIso(): string {
  const tomorrow = new Date()
  tomorrow.setDate(tomorrow.getDate() + 1)
  const pad = (n: number) => String(n).padStart(2, '0')
  return `${tomorrow.getFullYear()}-${pad(tomorrow.getMonth() + 1)}-${pad(tomorrow.getDate())}`
}
