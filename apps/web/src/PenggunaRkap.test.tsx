import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelPenggunaRkap } from './PenggunaRkap'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
})

const sesi = { peran: 'ADMIN', unit: [], token: 'uji', pengguna: { id: 'a', nama: 'Admin', email: 'admin@example.test' } }

// Peran tambahan RKAP: Admin menetapkan Staf Agronomi untuk akun PDO beserta unitnya.
it('Admin menetapkan Staf Agronomi dengan email akun PDO dan unit', async () => {
  const calls = vi.fn(async (jalur: string, opsi: RequestInit) => {
    const kode = `${opsi.method ?? 'GET'} ${jalur.replace('/api/v1', '')}`
    const data = ({
      'GET /pengguna-rkap': [{ id: 'p1', email: 'lama@example.test', nama: null, peran: 'STAFF_AGRONOMI', unit_refs: ['unit-bn'] }],
      'GET /referensi/unit': { unit: [
        { id: 'unit-bn', code: 'BN', name: 'Binanga', is_active: true },
        { id: 'unit-kp', code: 'KP', name: 'Kota Pinang', is_active: true },
        { id: 'unit-ho', code: 'HO', name: 'Head Office', is_active: true },
      ], kebun: [] },
      'PUT /pengguna-rkap': {},
    } as Record<string, unknown>)[kode]
    if (data === undefined) throw new Error(`Permintaan tak terduga: ${kode}`)
    return Response.json({ success: true, data })
  })
  vi.stubGlobal('fetch', calls)
  render(<PanelPenggunaRkap sesi={sesi} kedaluwarsa={vi.fn()} />)
  expect(await screen.findByText('lama@example.test')).toBeTruthy()
  expect(screen.getByRole('cell', { name: 'BN' })).toBeTruthy()
  expect(screen.queryByLabelText('HO')).toBeNull()

  const u = userEvent.setup()
  await u.type(screen.getByLabelText('Email akun PDO'), 'agronomi@example.test')
  await u.click(screen.getByLabelText('KP'))
  await u.click(screen.getByRole('button', { name: 'Simpan sebagai Staf Agronomi' }))
  expect(calls).toHaveBeenCalledWith('/api/v1/pengguna-rkap', expect.objectContaining({
    method: 'PUT', body: JSON.stringify({ email: 'agronomi@example.test', nama: null, peran: 'STAFF_AGRONOMI', unit_refs: ['unit-kp'] }),
  }))
})
