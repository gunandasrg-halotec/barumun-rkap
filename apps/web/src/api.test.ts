import { afterEach, describe, expect, it, vi } from 'vitest'
import { api } from './api'

afterEach(() => vi.unstubAllGlobals())

const jawabHtml = (status: number) => vi.stubGlobal('fetch', vi.fn(async () =>
  new Response('<html><body>nginx</body></html>', { status, headers: { 'Content-Type': 'text/html' } })))

describe('galat tanpa amplop RKAP (dari nginx)', () => {
  it('413 menjelaskan batas ukuran berkas', async () => {
    jawabHtml(413)
    await expect(api('/x', { metode: 'POST', data: new FormData() })).rejects.toThrow('Berkas terlalu besar')
  })

  it('502 meminta mencoba lagi', async () => {
    jawabHtml(502)
    await expect(api('/x')).rejects.toThrow('sedang tidak dapat dihubungi')
  })

  it('amplop RKAP tetap memakai pesan API', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => Response.json({ success: false, error: { message: 'Akses ditolak.' } }, { status: 403 })))
    await expect(api('/x')).rejects.toThrow('Akses ditolak.')
  })
})
