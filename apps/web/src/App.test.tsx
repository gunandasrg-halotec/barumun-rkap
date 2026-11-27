import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it } from 'vitest'
import { App } from './App'
import { formatAngka, formatRupiah } from './format'

afterEach(() => {
  cleanup()
  window.history.replaceState(null, '', '/')
})

it('SRS-04: navigasi, peran pratinjau dan toggle kode PRD mengikuti mockup', async () => {
  const pengguna = userEvent.setup()
  render(<App />)
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })

  expect(screen.getByRole('heading', { name: 'Dasbor RKAP 2027' })).toBeTruthy()
  expect(within(navigasi).getByRole('link', { name: 'Dasbor' }).getAttribute('aria-current')).toBe('page')
  expect(screen.getByText('FR-LAP-01')).toBeTruthy()
  const kode = screen.getByRole('checkbox', { name: 'Kode PRD' })
  await pengguna.click(kode)
  expect(screen.queryByText('FR-LAP-01')).toBeNull()

  await pengguna.selectOptions(screen.getByRole('combobox', { name: 'Lihat sebagai' }), '3')
  expect(screen.getByText('Direktur Keuangan', { selector: 'strong' })).toBeTruthy()

  await pengguna.click(within(navigasi).getByRole('link', { name: 'Harga Satuan' }))
  await waitFor(() => expect(screen.getByRole('heading', { name: 'Harga Satuan' })).toBeTruthy())
  expect(screen.queryByText('FR-DAT-06')).toBeNull()
  await pengguna.click(kode)
  expect(screen.getByText('FR-DAT-06')).toBeTruthy()
})

it('SRS-04: tahun pratinjau mengikuti pilihan pada header', async () => {
  render(<App />)
  await userEvent.selectOptions(screen.getByRole('combobox', { name: 'Tahun anggaran' }), '2026')
  expect(screen.getByRole('heading', { name: 'Dasbor RKAP 2026' })).toBeTruthy()
  expect(screen.getByRole('link', { name: 'RKAP 2026' })).toBeTruthy()
})

it('NFR-02: angka dan Rupiah memakai locale id-ID tanpa desimal Rupiah', () => {
  expect(formatAngka(1234.5)).toBe('1.234,5')
  expect(formatRupiah(1234.4).replace(/\s/g, '')).toBe('Rp1.234')
  expect(formatRupiah(999999999999999999n).replace(/\s/g, '')).toBe('Rp999.999.999.999.999.999')
})
