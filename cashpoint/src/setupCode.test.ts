import { describe, expect, it } from 'vitest'
import { connectionOfSetupCode } from './setupCode'

describe('connectionOfSetupCode', () => {
  it('reads address and secret of the QR code of the page Kassen', () => {
    const text = JSON.stringify({ type: 'sell-hive-cashpoint', url: 'https://site.example/flohmarkt/', secret: 'a1b2c3d4e5' })
    expect(connectionOfSetupCode(text)).toEqual({ url: 'https://site.example/flohmarkt', secret: 'a1b2c3d4e5' })
  })

  it('refuses other codes', () => {
    expect(connectionOfSetupCode('I211')).toBeNull()
    expect(connectionOfSetupCode('null')).toBeNull()
    expect(connectionOfSetupCode('{"url":"https://x.example","secret":"abc"}')).toBeNull() // no type
    expect(connectionOfSetupCode('{"type":"sell-hive-cashpoint","url":"ftp://x.example","secret":"abc"}')).toBeNull()
    expect(connectionOfSetupCode('{"type":"sell-hive-cashpoint","url":"https://x.example","secret":"a b"}')).toBeNull()
    expect(connectionOfSetupCode('{"type":"sell-hive-cashpoint","url":"https://x.example","secret":""}')).toBeNull()
    expect(connectionOfSetupCode('{"type":"sell-hive-cashpoint","url":"https://x.example","secret":42}')).toBeNull()
  })
})
