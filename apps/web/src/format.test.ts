import { expect, it } from 'vitest'
import { formatTon, nilaiIsian } from './format'

// S2-03, FR-LAP-01: satu aturan desimal untuk tonase di kartu maupun tabel.
it('S2-03: tonase memakai 1 desimal dan tanpa desimal mulai 1.000 ton', () => {
  expect(formatTon(638_950)).toBe('639,0')
  expect(formatTon(231_728)).toBe('231,7')
  expect(formatTon(3_527_000)).toBe('3.527')
  expect(formatTon(999_949)).toBe('999,9')
  expect(formatTon(1_000_000)).toBe('1.000')
  expect(formatTon(0)).toBe('0,0')
})

// S2-16, ENT-14: desimal API dipakai sebagai isi kotak isian tanpa nol di belakang koma.
it('S2-16: nilai isian tanpa nol di belakang koma', () => {
  expect(nilaiIsian('3148.000000')).toBe('3148')
  expect(nilaiIsian('3020.000000')).toBe('3020')
  expect(nilaiIsian('2.500000')).toBe('2.5')
  expect(nilaiIsian('162.870000')).toBe('162.87')
  expect(nilaiIsian(1600)).toBe('1600')
  expect(nilaiIsian(null)).toBe('')
  expect(nilaiIsian(undefined)).toBe('')
  expect(nilaiIsian('')).toBe('')
})
