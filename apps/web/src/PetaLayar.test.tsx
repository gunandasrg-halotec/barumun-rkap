import { cleanup, render, screen, within } from '@testing-library/react'
import { afterEach, expect, it } from 'vitest'
import { PanelPetaLayar } from './PetaLayar'

afterEach(cleanup)

it('NFR-09: peta mockup memuat rute, kode PRD, dan cakupan di luar mockup', () => {
  render(<PanelPetaLayar tahun="2026" />)
  const peta = screen.getByRole('table', { name: 'Layar dan kode PRD yang diwujudkan' })
  expect(within(peta).getAllByRole('rowheader')).toHaveLength(18)
  expect(within(peta).getByRole('link', { name: 'Draft RKAP 2026' }).getAttribute('href')).toBe('#/rkap')
  expect(within(peta).getByRole('link', { name: 'Anggaran Tahunan' }).getAttribute('href')).toBe('#/anggaran')
  expect(within(peta).getByRole('link', { name: 'Gaji & Biaya Umum' }).getAttribute('href')).toBe('#/umum/KP')
  expect(within(peta).getByText(/FR-RKP-11, BR-HIT-08/)).toBeTruthy()
  const diLuarMockup = screen.getByRole('region', { name: 'Belum ada di mockup ini' })
  expect(within(diLuarMockup).getAllByRole('listitem')).toHaveLength(5)
})
