import { afterEach, expect, it } from 'vitest'
import { KELAS_ZEBRA, terapkanZebra } from './tabelSeragam'
import { pintasanSidebar } from './sidebar'
// @ts-expect-error — apps/web tidak memasang @types/node; modul ini hanya dipakai saat uji.
import { existsSync, readFileSync } from 'node:fs'

declare const process: { cwd(): string }

afterEach(() => { document.body.innerHTML = '' })

function tabel(kelas: (string | null)[]): HTMLElement {
  const akar = document.createElement('div')
  akar.innerHTML = `<table><tbody>${kelas.map(k =>
    `<tr${k ? ` class="${k}"` : ''}><td>x</td></tr>`).join('')}</tbody></table>`
  document.body.append(akar)

  return akar
}

const selang = (akar: HTMLElement) => Array.from(akar.querySelectorAll('tbody tr'),
  tr => tr.classList.contains(KELAS_ZEBRA))

// S1-12, SRS-04: selang-seling dihitung per tabel hanya dari baris data; baris judul
// kelompok dan total dilewati dan hitungan berlanjut di bawahnya.
it('zebra melewati baris grup dan total serta melanjutkan hitungan', () => {
  const akar = tabel([null, null, 'grup-anggaran', null, null, 'baris-total', null])
  terapkanZebra(akar)
  expect(selang(akar)).toEqual([false, true, false, false, true, false, false])
})

it('zebra dihitung ulang per tabel, bukan lintas tabel', () => {
  const akar = document.createElement('div')
  akar.innerHTML = '<table><tbody><tr><td>a</td></tr></tbody></table>'
    + '<table><tbody><tr><td>b</td></tr><tr><td>c</td></tr></tbody></table>'
  document.body.append(akar)
  terapkanZebra(akar)
  expect(selang(akar)).toEqual([false, false, true])
})

it('baris terpilih tidak diberi kelas selang-seling', () => {
  const akar = tabel([null, 'baris-terpilih', null])
  terapkanZebra(akar)
  expect(selang(akar)).toEqual([false, false, true])
})

it('zebra lama dibersihkan saat baris berubah menjadi grup', () => {
  const akar = tabel([null, null])
  terapkanZebra(akar)
  expect(selang(akar)).toEqual([false, true])
  akar.querySelectorAll('tr')[1].classList.add('baris-total')
  terapkanZebra(akar)
  expect(selang(akar)).toEqual([false, false])
})

// S2-14, SRS-04: gaya header hijau-putih hanya untuk `thead th`. Judul baris di badan
// tabel (`tbody th`) memakai warna teks dan garis sel data, agar tidak putih di atas
// latar putih/mint (regresi S1-12 pada pohon anggaran, Kalender, dan Harga TBS).
it('S2-14: gaya header tidak dipakai judul baris di badan tabel', () => {
  const berkas = ['src/style.css', 'apps/web/src/style.css']
    .map(jalur => `${process.cwd()}/${jalur}`).find(existsSync)
  expect(berkas).toBeTruthy()
  const gaya = readFileSync(berkas as string, 'utf8')
  const aturan = (pemilih: string) => {
    const mulai = gaya.indexOf(`\n${pemilih} {`)

    return mulai < 0 ? null : gaya.slice(mulai + 1, gaya.indexOf('}', mulai))
  }
  // Tidak ada lagi aturan header yang berlaku untuk semua `th`.
  expect(gaya).not.toMatch(/\n\.app table th \{/)
  expect(aturan('.app table thead th')).toContain('color: #fff')
  expect(aturan('.app table tbody th')).toContain('color: var(--tinta)')
  // Judul baris memakai garis sel data, bukan garis header.
  expect(aturan('.app table td, .app table tbody th')).toContain('#8fa396')
  // Baris grup pohon anggaran terbaca: hijau tebal di atas mint.
  expect(aturan('.app table tbody tr.grup-anggaran > *')).toContain('color: var(--hijau)')
})

// NFR-12: pintasan tidak aktif saat fokus di input/select/textarea.
it('pintasan Ctrl/Cmd + B aktif hanya di luar kolom isian', () => {
  const tombol = document.createElement('button')
  const isian = document.createElement('input')
  document.body.append(tombol, isian)
  const tekan = (target: Element, init: KeyboardEventInit) => {
    const e = new KeyboardEvent('keydown', { ...init, bubbles: true })
    Object.defineProperty(e, 'target', { value: target })

    return pintasanSidebar(e)
  }
  expect(tekan(tombol, { key: 'b', ctrlKey: true })).toBe(true)
  expect(tekan(tombol, { key: 'B', metaKey: true })).toBe(true)
  expect(tekan(tombol, { key: 'b' })).toBe(false)
  expect(tekan(isian, { key: 'b', ctrlKey: true })).toBe(false)
})
