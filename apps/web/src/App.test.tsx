import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { App } from './App'
import { formatAngka, formatRupiah } from './format'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  window.history.replaceState(null, '', '/')
})

function buatApi(peran = 'MANAJER_KEBUN', statusHttp = 200) {
  const profil = { pengguna: { id: 'u1', nama: 'Pengguna Uji', email: 'uji@example.test' }, peran, unit: ['KP'] }
  const request = vi.fn(async (jalur: string) => {
    if (jalur === '/api/v1/auth/login') return Response.json({ success: true, data: { ...profil, token: 'token-uji' } })
    if (jalur === '/api/v1/tahun') return Response.json({ success: true, data: [{ tahun: 2031, status: 'dibuka' }, { tahun: 2030, status: 'ditutup' }] })
    if (jalur === '/api/v1/me') return Response.json({ success: true, data: profil })
    if (jalur === '/api/v1/auth/logout') return Response.json({ success: true, data: null })
    if (jalur === '/api/v1/integrasi/status' && statusHttp === 200) {
      return Response.json({ success: true, data: [{ server: 'barumun-pdo', terakhir_sukses_pada: null, galat_terakhir: 'Koneksi gagal' }] })
    }
    if (jalur === '/api/v1/integrasi/status' && statusHttp === 401) {
      return Response.json({ success: false }, { status: 401 })
    }
    throw new Error(`Endpoint tak terduga: ${jalur}`)
  })
  vi.stubGlobal('fetch', request)
  return request
}

async function masuk() {
  const pengguna = userEvent.setup()
  await pengguna.type(screen.getByLabelText('Email'), 'uji@example.test')
  await pengguna.type(screen.getByLabelText('Kata sandi'), 'kata-sandi-uji')
  await pengguna.click(screen.getByRole('button', { name: 'Masuk' }))
  await screen.findByRole('navigation', { name: 'Navigasi utama' })
  return pengguna
}

it('API-01/02/03: formulir masuk memuat profil bearer dan Keluar mencabut sesi', async () => {
  const request = buatApi()
  render(<App />)
  expect(screen.queryByRole('navigation')).toBeNull()
  const pengguna = await masuk()
  expect(screen.getByText('Pengguna Uji')).toBeTruthy()
  expect(screen.getByText('Unit: KP')).toBeTruthy()
  expect(request).toHaveBeenCalledWith('/api/v1/auth/login', expect.objectContaining({
    method: 'POST', body: JSON.stringify({ email: 'uji@example.test', password: 'kata-sandi-uji' }),
  }))
  expect(request).toHaveBeenCalledWith('/api/v1/me', expect.objectContaining({
    headers: expect.objectContaining({ Authorization: 'Bearer token-uji' }),
  }))
  await pengguna.click(screen.getByRole('button', { name: 'Keluar' }))
  expect(await screen.findByRole('heading', { name: 'Masuk ke RKAP' })).toBeTruthy()
  expect(request).toHaveBeenCalledWith('/api/v1/auth/logout', expect.objectContaining({
    method: 'POST', headers: expect.objectContaining({ Authorization: 'Bearer token-uji' }),
  }))
})

it('API-01: galat kredensial tampil tanpa membuka aplikasi', async () => {
  vi.stubGlobal('fetch', vi.fn(async () =>
    Response.json({ success: false, error: { message: 'Email atau kata sandi salah.' } }, { status: 401 })))
  render(<App />)
  const pengguna = userEvent.setup()
  await pengguna.type(screen.getByLabelText('Email'), 'uji@example.test')
  await pengguna.type(screen.getByLabelText('Kata sandi'), 'salah')
  await pengguna.click(screen.getByRole('button', { name: 'Masuk' }))
  expect((await screen.findByRole('alert')).textContent).toBe('Email atau kata sandi salah.')
  expect(screen.queryByRole('navigation')).toBeNull()
})

it('API-06: admin melihat status terakhir dan galat sumber', async () => {
  buatApi('ADMIN')
  render(<App />)
  const pengguna = await masuk()
  await pengguna.click(screen.getByRole('link', { name: 'Status Integrasi' }))
  expect(await screen.findByRole('rowheader', { name: 'barumun-pdo' })).toBeTruthy()
  expect(screen.getByText('Koneksi gagal')).toBeTruthy()
})

it('API-06: peran lain tidak bisa memanggil status dari rute langsung', async () => {
  const request = buatApi('MANAJER_KEBUN')
  window.history.replaceState(null, '', '/#/integrasi')
  render(<App />)
  await masuk()
  expect(screen.queryByRole('link', { name: 'Status Integrasi' })).toBeNull()
  expect(screen.getByRole('heading', { name: 'Dasbor RKAP 2031' })).toBeTruthy()
  expect(request.mock.calls.map(([jalur]) => jalur)).not.toContain('/api/v1/integrasi/status')
})

it('API-06: sesi ditolak mengembalikan pengguna ke login', async () => {
  buatApi('MANAJER_KEUANGAN', 401)
  render(<App />)
  const pengguna = await masuk()
  await pengguna.click(screen.getByRole('link', { name: 'Status Integrasi' }))
  expect((await screen.findByRole('alert')).textContent).toContain('Silakan masuk kembali')
})

it('SRS-04: navigasi dan tahun tanpa kode PRD', async () => {
  buatApi()
  render(<App />)
  const pengguna = await masuk()
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })
  expect(screen.getByRole('heading', { name: 'Dasbor RKAP 2031' })).toBeTruthy()
  expect(within(navigasi).getByRole('link', { name: 'Dasbor' }).getAttribute('aria-current')).toBe('page')
  expect(screen.queryByRole('checkbox', { name: 'Kode PRD' })).toBeNull()
  expect(screen.queryByText('FR-LAP-01')).toBeNull()
  await pengguna.selectOptions(screen.getByRole('combobox', { name: 'Tahun anggaran' }), '2030')
  expect(screen.getByRole('heading', { name: 'Dasbor RKAP 2030' })).toBeTruthy()
  expect(screen.getByRole('link', { name: 'RKAP 2030' })).toBeTruthy()
  await pengguna.click(within(navigasi).getByRole('link', { name: 'Harga Satuan' }))
  await waitFor(() => expect(screen.getByRole('heading', { name: 'Harga Satuan 2030' })).toBeTruthy())
  expect(screen.queryByText('FR-DAT-06')).toBeNull()
})

it('NFR-09, FR-PDO-03: peta layar tidak tampil dan form tetap di aplikasi PDO', async () => {
  buatApi()
  render(<App />)
  const pengguna = await masuk()
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })
  expect(within(navigasi).queryByText('Dokumen')).toBeNull()
  expect(within(navigasi).queryByRole('link', { name: 'Peta Layar ↔ PRD' })).toBeNull()
  await pengguna.click(within(navigasi).getByRole('link', { name: /Form PDO \+ Pagu/ }))
  expect(await screen.findByRole('heading', { name: 'Pengajuan dana dilakukan di aplikasi PDO' })).toBeTruthy()
  expect(screen.queryByRole('form')).toBeNull()
})

it('NFR-02: angka dan Rupiah memakai locale id-ID tanpa desimal Rupiah', () => {
  expect(formatAngka(1234.5)).toBe('1.234,5')
  expect(formatRupiah(1234.4).replace(/\s/g, '')).toBe('Rp1.234')
  expect(formatRupiah(999999999999999999n).replace(/\s/g, '')).toBe('Rp999.999.999.999.999.999')
})
