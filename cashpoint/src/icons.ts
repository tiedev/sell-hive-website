/**
 * Self-drawn line icons for AppIcon (viewBox 0 0 24 24, stroke only), in the style of the icons of the website
 * (frontend/src/icons.ts). color: when set, otherwise the text color of the button.
 */
export const icons = {
  // camera scanner of the labels: barcode in the frame of the scanner, crossed by the laser
  scan: {
    color: undefined,
    svg: '<path d="M3 7V4h3"/><path d="M18 4h3v3"/><path d="M21 17v3h-3"/><path d="M6 20H3v-3"/>'
      + '<path d="M7 8v8"/><path d="M10.5 8v8"/><path d="M14 8v8"/><path d="M17 8v8"/>'
      + '<path d="M2 12h20" stroke="#dc3545"/>',
  },
  // download the data again: two arrows in a circle
  refresh: {
    color: undefined,
    svg: '<path d="M4 12a8 8 0 0 1 13.66-5.66L20 8.5"/><path d="M20 3.5v5h-5"/>'
      + '<path d="M20 12a8 8 0 0 1-13.66 5.66L4 15.5"/><path d="M4 20.5v-5h5"/>',
  },
  // secret of the cashpoint: show / hide
  eye: {
    color: undefined,
    svg: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
  },
  eyeOff: {
    color: undefined,
    svg: '<path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>'
      + '<path d="M3 21 21 3"/>',
  },
  // QR code of the cashpoint (page "Kassen" of the website), the same icon as there
  qr: {
    color: undefined,
    svg: '<rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/>'
      + '<rect x="3" y="14" width="7" height="7" rx="1"/><path d="M14 14h3v3h-3z"/><path d="M21 14v.01"/>'
      + '<path d="M14 21h.01"/><path d="M17.5 21H21v-3.5"/>',
  },
  // delete the data of the device: dustbin
  trash: {
    color: undefined,
    svg: '<path d="M3 6h18"/><path d="M9 6V4h6v2"/><path d="M5.5 6l1 14h11l1-14"/><path d="M10 10v6"/>'
      + '<path d="M14 10v6"/>',
  },
} satisfies Record<string, { color: string | undefined; svg: string }>

export type IconName = keyof typeof icons
