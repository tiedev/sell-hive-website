// Reading the labels with the camera: the labels carry the code of the item (e.g. I211) as barcode Code 39
// (backend PdfCode39); QR codes with the same text are read as well. The decoder is ZXing (WebAssembly), the same in
// the browser and in the Android app (WebView), shipped with the app: it works offline.

import { prepareZXingModule, readBarcodes } from 'zxing-wasm/reader'
import wasmUrl from 'zxing-wasm/reader/zxing_reader.wasm?url'

let prepared = false

function prepare() {
  if (!prepared) {
    // default: the wasm file from a CDN; the app uses its own copy
    prepareZXingModule({
      overrides: { locateFile: (path: string, prefix: string) => (path.endsWith('.wasm') ? wasmUrl : prefix + path) },
    })
    prepared = true
  }
}

/** the codes on the image (raw text) */
export async function decode(image: ImageData): Promise<string[]> {
  prepare()
  const results = await readBarcodes(image, {
    formats: ['Code39', 'QRCode'],
    tryHarder: true,
    tryRotate: true,
    maxNumberOfSymbols: 1,
  })
  return results.filter((result) => result.isValid).map((result) => result.text)
}

/** code of the item from the text of a barcode: without the start / stop sign of Code 39 and spaces, upper case */
export function codeOfScan(text: string): string {
  return text.replace(/[*\s]/g, '').toUpperCase()
}

/**
 * A label stays in front of the camera for several frames: a code counts once until it was out of sight for
 * `pauseMs` (then the same item can be scanned again, e.g. by mistake: the cart refuses it).
 */
export class ScanFilter {
  private lastCode: string | null = null
  private lastSeen = 0

  constructor(private readonly pauseMs = 1500) {}

  /** true: a new scan of the code */
  accept(code: string, now: number): boolean {
    const repeated = code === this.lastCode && now - this.lastSeen < this.pauseMs
    this.lastCode = code
    this.lastSeen = now
    return !repeated
  }
}
