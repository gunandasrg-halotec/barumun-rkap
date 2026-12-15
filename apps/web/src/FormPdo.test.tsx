import { cleanup, render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { PanelFormPdo } from './FormPdo'

afterEach(() => { cleanup(); vi.unstubAllGlobals() })
const konteks = { tahun: '2027', sesi: { token: 'uji', pengguna: { id: 'u', nama: 'Uji', email: 'u@test' }, peran: 'MANAJER_KEUANGAN', unit: [] }, kedaluwarsa: vi.fn() }
const KP = { id: 'a', code: 'KP', name: 'Kota Pinang', is_active: true }
const refs = { unit: [KP], kebun: [{ id: 'k', code: 'KP', name: 'Kota Pinang', units: [KP] }] }
const sukses = (data: object) => Response.json({ success: true, data })
const bln = (anggaran: number, pengajuan: number) => ({ anggaran, pengajuan })

// FR-PDO-03/04/05, BR-PGU-01…03: pagu kumulatif, justifikasi saat melampaui, blokir di luar RKAP.
it('menampilkan pagu, justifikasi untuk pelampauan, dan blokir baris di luar RKAP', async () => {
  vi.stubGlobal('fetch', vi.fn(async (path: string) => path.endsWith('/referensi/unit') ? sukses(refs) : sukses({
    versi: { id: 'v', kode: 'v0', status: 'disahkan' },
    baris: [
      { unit_kode: 'KP', subcategory_id: 's1', subcategory_name: 'Pemeliharaan TM', total: { anggaran_setahun: 1200 }, bulan: [bln(100, 90), bln(100, 90), bln(100, 150)] },
      { unit_kode: 'KP', subcategory_id: 's2', subcategory_name: 'Bantuan', total: { anggaran_setahun: 0 }, bulan: [bln(0, 0), bln(0, 0), bln(0, 20)] },
    ],
  })))
  render(<PanelFormPdo {...konteks}/>)
  await userEvent.selectOptions(await screen.findByLabelText('Periode PDO'), '3')
  expect(await screen.findByText('Melampaui pagu s.d. bulan')).toBeTruthy()
  expect(screen.getByText('Di luar RKAP · diblokir')).toBeTruthy()
  expect(screen.getByRole('alert').textContent).toContain('Bantuan')
  expect((screen.getByRole('button', { name: 'Ajukan PDO' }) as HTMLButtonElement).disabled).toBe(true)
  await userEvent.type(screen.getByPlaceholderText('Alasan pelampauan…'), 'harga naik')
  expect((screen.getByPlaceholderText('Alasan pelampauan…') as HTMLTextAreaElement).value).toBe('harga naik')
})
