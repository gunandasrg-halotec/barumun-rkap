import { cleanup, render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, expect, it, vi } from 'vitest'
import { App } from './App'
import { formatAngka, formatRupiah } from './format'

afterEach(() => {
  cleanup()
  vi.unstubAllGlobals()
  window.sessionStorage.clear()
  window.history.replaceState(null, '', '/')
})

function buatApi(peran = 'MANAJER_KEBUN', statusHttp = 200) {
  const profil = { pengguna: { id: 'u1', nama: 'Pengguna Uji', email: 'uji@example.test' }, peran,
    unit: ['UNIT-KP', 'UNIT-SSR'] }
  const request = vi.fn(async (jalur: string) => {
    if (jalur === '/api/v1/auth/login') return Response.json({ success: true, data: { ...profil, token: 'token-uji' } })
    if (jalur === '/api/v1/tahun') return Response.json({ success: true, data: [{ tahun: 2031, status: 'dibuka' }, { tahun: 2030, status: 'ditutup' }] })
    if (jalur === '/api/v1/me') return Response.json({ success: true, data: profil })
    if (jalur === '/api/v1/referensi/unit') return Response.json({ success: true, data: { kebun: [], unit: [
      { id: 'unit-kp', code: 'KP', name: 'Kota Pinang', is_active: true },
      { id: 'unit-ssr', code: 'SS-RPL', name: 'Sosa - Replanting', is_active: true },
    ] } })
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

// API-03, K-44: peran terikat unit melihat kode unit, bukan UUID, dan SS-RPL tidak tampil.
it('API-03: profil menampilkan kode unit, bukan UUID PDO', async () => {
  buatApi('ASISTEN_KEBUN')
  render(<App />)
  await masuk()
  expect(await screen.findByText('Unit: KP')).toBeTruthy()
  expect(screen.queryByText(/SS-RPL|UNIT-KP/i)).toBeNull()
})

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
  // Manajer Kebun berakses semua unit: tidak ada daftar UUID di bawah nama.
  expect(screen.getByText('Unit: semua unit')).toBeTruthy()
  expect(screen.queryByText(/UNIT-KP/i)).toBeNull()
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

// Memuat ulang halaman tidak meminta login lagi selama tab masih terbuka; Keluar menghapus sesi tab.
it('API-01: sesi bertahan saat halaman dimuat ulang dan hilang setelah Keluar', async () => {
  buatApi()
  render(<App />)
  await masuk()
  cleanup()
  render(<App />)
  expect(await screen.findByRole('navigation', { name: 'Navigasi utama' })).toBeTruthy()
  await userEvent.setup().click(screen.getByRole('button', { name: 'Keluar' }))
  expect(await screen.findByRole('heading', { name: 'Masuk ke RKAP' })).toBeTruthy()
  expect(window.sessionStorage.getItem('rkap.sesi')).toBeNull()
  cleanup()
  render(<App />)
  expect(screen.getByRole('heading', { name: 'Masuk ke RKAP' })).toBeTruthy()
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
  expect(screen.getByRole('link', { name: 'Draft RKAP 2030' })).toBeTruthy()
  await pengguna.click(within(navigasi).getByRole('link', { name: 'Harga Satuan' }))
  await waitFor(() => expect(screen.getByRole('heading', { name: 'Harga Satuan 2030' })).toBeTruthy())
  expect(screen.queryByText('FR-DAT-06')).toBeNull()
})

it('NFR-09, FR-PDO-03: peta layar tidak tampil dan Form PDO + Pagu tampil sebagai pratinjau baca-saja', async () => {
  buatApi()
  render(<App />)
  const pengguna = await masuk()
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })
  expect(within(navigasi).queryByText('Dokumen')).toBeNull()
  expect(within(navigasi).queryByRole('link', { name: 'Peta Layar ↔ PRD' })).toBeNull()
  await pengguna.click(within(navigasi).getByRole('link', { name: /Form PDO \+ Pagu/ }))
  expect(await screen.findByLabelText('Periode PDO')).toBeTruthy()
  expect(screen.getByText(/pengajuan diisi dan diajukan di aplikasi PDO/)).toBeTruthy()
})

it('NFR-02: angka dan Rupiah memakai locale id-ID tanpa desimal Rupiah', () => {
  expect(formatAngka(1234.5)).toBe('1.234,5')
  expect(formatRupiah(1234.4).replace(/\s/g, '')).toBe('Rp1.234')
  expect(formatRupiah(999999999999999999n).replace(/\s/g, '')).toBe('Rp999.999.999.999.999.999')
})

it.each([{awal:[]},{awal:[2030]}])('FR-RKP-01: manajer membuka tahun baru dari daftar $awal',async({awal})=>{
  const tahun:number[]=[...awal]
  const profil={pengguna:{id:'u',nama:'Manajer',email:'uji@example.test'},peran:'MANAJER_KEUANGAN',unit:[]}
  const request=vi.fn(async(jalur:string,init:RequestInit)=>{
    if(jalur.endsWith('/tahun') && init.method==='POST'){tahun.push(2031);return Response.json({success:true,data:{tahun:2031}})}
    const data=jalur.endsWith('/tahun') ? tahun.map(t=>({tahun:t,status:'dibuka'}))
      : jalur.endsWith('/auth/login') ? {...profil,token:'uji'} : jalur.endsWith('/me') ? profil : jalur.includes('/unit?') ? {versi:{id:'v0',kode:'v0',status:'draf'},unit:[],total:{}} : {versi:[]}
    return Response.json({success:true,data})
  })
  vi.stubGlobal('fetch',request)
  window.history.replaceState(null,'','/#/rkap')
  render(<App/>)
  const user=await masuk()
  const detail=(await screen.findByText('Buka tahun anggaran baru')).closest('details')!
  if(!detail.open) await user.click(screen.getByText('Buka tahun anggaran baru'))
  await user.type(screen.getByRole('spinbutton',{name:'Tahun baru'}),'2031')
  if(tahun.includes(2030)) await user.click(screen.getByLabelText('Salin dari 2030'))
  const copy=tahun.includes(2030)
  await user.click(screen.getByRole('button',{name:'Buka tahun anggaran'}))
  await waitFor(()=>expect((screen.getByLabelText('Tahun anggaran') as HTMLSelectElement).value).toBe('2031'))
  expect(request).toHaveBeenCalledWith('/api/v1/tahun',expect.objectContaining({method:'POST',body:JSON.stringify(copy?{tahun:2031,salin_dari:2030}:{tahun:2031})}))
})

// NFR-11: menu utama Overview → Penyusunan → Pengendalian → Data Dasar.
it('NFR-11: grup menu dan judul layar mengikuti struktur baru', async () => {
  buatApi()
  render(<App />)
  await masuk()
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })
  expect(Array.from(navigasi.querySelectorAll('.nav-grup'), g => g.textContent))
    .toEqual(['Overview', 'Penyusunan', 'Pengendalian', 'Data Dasar'])
  const overview = navigasi.querySelector('div')!
  expect(Array.from(overview.querySelectorAll('a'), a => a.getAttribute('href')))
    .toEqual(['#/dasbor', '#/anggaran', '#/unit', '#/bulanan'])
  expect(within(navigasi).getByRole('link', { name: /Anggaran per Unit\/Kebun/ })).toBeTruthy()
  expect(within(navigasi).getByRole('link', { name: /Draft RKAP/ })).toBeTruthy()
  // Gaji & Biaya Umum tidak punya menu sendiri, tetapi rutenya tetap dikenali.
  expect(within(navigasi).queryByRole('link', { name: /Gaji & Biaya Umum/ })).toBeNull()
})

// S2-17, K-40: nama layar mengikuti mockup — "Kalender Kerja & Asumsi Data Keuangan".
it('S2-17: menu dan judul layar memakai nama Kalender Kerja & Asumsi Data Keuangan', async () => {
  buatApi('MANAJER_KEUANGAN')
  render(<App />)
  const pengguna = await masuk()
  const navigasi = screen.getByRole('navigation', { name: 'Navigasi utama' })
  const menu = within(navigasi).getByRole('link', { name: 'Kalender Kerja & Asumsi Data Keuangan' })
  expect(within(navigasi).queryByRole('link', { name: 'Kalender & Asumsi' })).toBeNull()
  await pengguna.click(menu)
  expect(await screen.findByRole('heading', { name: 'Kalender Kerja & Asumsi Data Keuangan 2031' })).toBeTruthy()
})

// NFR-12: sidebar dapat disembunyikan lewat tombol ☰ dan Ctrl/⌘ + B; pilihan diingat.
it('NFR-12: tombol menu menyembunyikan sidebar dan menyimpan pilihan di peramban', async () => {
  window.localStorage.removeItem('rkap.sideOff')
  buatApi()
  render(<App />)
  const pengguna = await masuk()
  const tombol = screen.getByRole('button', { name: 'Sembunyikan menu' })
  expect(screen.getByRole('navigation', { name: 'Navigasi utama' })).toBeTruthy()
  await pengguna.click(tombol)
  expect(screen.queryByRole('navigation', { name: 'Navigasi utama' })).toBeNull()
  expect(screen.getByRole('button', { name: 'Tampilkan menu' })).toBeTruthy()
  expect(window.localStorage.getItem('rkap.sideOff')).toBe('1')
  // Konten melebar penuh saat sidebar tersembunyi.
  expect(document.querySelector('.app')?.classList.contains('sidebar-tersembunyi')).toBe(true)
  await pengguna.keyboard('{Control>}b{/Control}')
  expect(await screen.findByRole('navigation', { name: 'Navigasi utama' })).toBeTruthy()
  expect(window.localStorage.getItem('rkap.sideOff')).toBe('0')
})
