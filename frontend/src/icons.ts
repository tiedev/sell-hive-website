/**
 * Self-drawn line icons for AppIcon (viewBox 0 0 24 24, stroke only). color: when active, otherwise the text color.
 */
export const icons = {
  // website (navbar, favicon public/favicon.svg): honeycomb of Sell-Hive, cells filled with honey
  hive: {
    color: '#f08c00',
    svg: '<path fill="#ffd43b" d="M12 3.25L16.33 5.75L16.33 10.75L12 13.25L7.67 10.75L7.67 5.75z"/>'
      + '<path fill="#ffe066" d="M7.67 10.75L12 13.25L12 18.25L7.67 20.75L3.34 18.25L3.34 13.25z"/>'
      + '<path fill="#fcc419" d="M16.33 10.75L20.66 13.25L20.66 18.25L16.33 20.75L12 18.25L12 13.25z"/>',
  },
  // notices (start page: error, warning, success, info)
  error: {
    color: '#dc3545',
    svg: '<path d="M8 2h8l6 6v8l-6 6H8l-6-6V8z"/><path d="M9 9l6 6"/><path d="M15 9l-6 6"/>',
  },
  warning: {
    color: '#fd7e14',
    svg: '<path d="M12 3 22 20H2z"/><path d="M12 9v5"/><path d="M12 17.5h.01"/>',
  },
  success: {
    color: '#198754',
    svg: '<circle cx="12" cy="12" r="10"/><path d="M7.5 12.5l3 3 6-6.5"/>',
  },
  // checklist: a step not done yet (grey; done: success)
  circle: {
    color: '#6c757d',
    svg: '<circle cx="12" cy="12" r="10"/>',
  },
  info: {
    color: '#0aa2c0',
    svg: '<circle cx="12" cy="12" r="10"/><path d="M12 11v6"/><path d="M12 7.5h.01"/>',
  },
  // admin: log in as a seller (arrow into a door)
  login: {
    color: '#0d6efd',
    svg: '<path d="M14 3h5a1 1 0 0 1 1 1v16a1 1 0 0 1-1 1h-5"/><path d="M3 12h11"/><path d="M10 8l4 4-4 4"/>',
  },
  // item: progress label / handed over / sold
  tag: {
    color: '#0d6efd',
    svg: '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
  },
  shop: {
    color: '#e67700',
    svg: '<path d="M3 9l2-5h14l2 5z"/><path d="M5 9v11h14V9"/><path d="M10 20v-6h4v6"/>',
  },
  coins: {
    color: '#c99700',
    svg: '<ellipse cx="12" cy="6" rx="7" ry="3"/><path d="M5 6v6c0 1.7 3.1 3 7 3s7-1.3 7-3V6"/>'
      + '<path d="M5 12v6c0 1.7 3.1 3 7 3s7-1.3 7-3v-6"/>',
  },
  // sellers: at home (entered / labeled), sum, limit, limit request, edit
  house: {
    color: '#198754',
    svg: '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
  },
  sum: {
    color: '#495057',
    svg: '<path d="M18 5V4H6l6 8-6 8h12v-1"/>',
  },
  limit: {
    color: '#dc3545',
    svg: '<path d="M8 2h8l6 6v8l-6 6H8l-6-6V8z"/><path d="M8 12h8"/>',
  },
  signpost: {
    color: '#20c997',
    svg: '<path d="M12 22V3"/><path d="M5 5h11l3 3-3 3H5z"/><path d="M9 22h6"/>',
  },
  pencil: {
    color: '#e0a800',
    svg: '<path d="M16 3l5 5L8 21H3v-5z"/><path d="M13.5 5.5l5 5"/>',
  },
  // settlement (PDF): sheet with lines and a sum
  receipt: {
    color: '#198754',
    svg: '<path d="M6 2h12v20l-3-2-3 2-3-2-3 2z"/><path d="M9 7h6"/><path d="M9 11h6"/><path d="M9 15h3"/>',
  },
  // dialog "Etiketten erstellen" (text color of the button): defaults, test frame, labels, close
  reset: {
    color: undefined,
    svg: '<path d="M3 12a9 9 0 1 0 2.6-6.4"/><path d="M3 4v5h5"/>',
  },
  frame: {
    color: undefined,
    svg: '<rect x="3" y="5" width="18" height="14" rx="1" stroke-dasharray="3 2.5"/><path d="M12 9v6"/><path d="M9 12h6"/>',
  },
  labels: {
    color: undefined,
    svg: '<path d="M3 3h8l10 10-8 8L3 11z"/><circle cx="7.5" cy="7.5" r="1.5"/>',
  },
  close: {
    color: undefined,
    svg: '<path d="M6 6l12 12"/><path d="M18 6 6 18"/>',
  },
  // checklist: go to the page of a step (text color of the button)
  chevron: {
    color: undefined,
    svg: '<path d="M9 6l6 6-6 6"/>',
  },
  // save (floppy disk, text color of the button)
  save: {
    color: undefined,
    svg: '<path d="M5 3h11l5 5v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2z"/>'
      + '<path d="M7 3v5h8V3"/><rect x="7" y="13" width="10" height="8"/>',
  },
  // access keys: show / hide, copy, generate anew (text color of the button)
  eye: {
    color: undefined,
    svg: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  },
  eyeOff: {
    color: undefined,
    svg: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'
      + '<path d="M3 21 21 3"/>',
  },
  copy: {
    color: undefined,
    svg: '<rect x="8" y="8" width="13" height="13" rx="2"/><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>',
  },
  refresh: {
    color: undefined,
    svg: '<path d="M20 12a8 8 0 1 1-2.34-5.66"/><path d="M20 3v5h-5"/>',
  },
  // exports of the page "Verkaufslog" (text color of the button): settlements (PDF), Excel list, SEPA transfers
  document: {
    color: undefined,
    svg: '<path d="M14 3H6a1 1 0 0 0-1 1v16a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V8z"/><path d="M14 3v5h5"/>'
      + '<path d="M9 13h6"/><path d="M9 17h6"/>',
  },
  table: {
    color: undefined,
    svg: '<rect x="3" y="4" width="18" height="16" rx="1"/><path d="M3 9h18"/><path d="M3 14.5h18"/><path d="M9 4v16"/>',
  },
  bank: {
    color: undefined,
    svg: '<path d="M3 10 12 4l9 6z"/><path d="M5 10v8"/><path d="M10 10v8"/><path d="M14 10v8"/><path d="M19 10v8"/>'
      + '<path d="M3 21h18"/>',
  },
  // QR code for the setup of the cashpoint app (page "Kassen")
  qr: {
    color: undefined,
    svg: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>'
      + '<rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3z"/><path d="M21 14v.01"/>'
      + '<path d="M14 21h.01"/><path d="M17.5 21H21v-3.5"/>',
  },
} satisfies Record<string, { color: string | undefined; svg: string }>

export type IconName = keyof typeof icons
