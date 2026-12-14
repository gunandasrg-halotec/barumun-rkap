import { useCallback, useState, useSyncExternalStore } from 'react'
import { BukaTahun } from './BukaTahun'
import { PanelAnggaran } from './Anggaran'
import { PanelImpor } from './Impor'
import { PanelDasbor, PanelSerapan } from './Laporan'
import { PanelAnggaranTahunan } from './AnggaranTahunan'
import { PanelArusKas } from './ArusKas'
import { aksesPersetujuan, labelStatusVersi, PanelPersetujuan, type VersiRkap } from './Persetujuan'
import { Galat, useDataAnggaran } from './anggaranBersama'
import { PemetaanMekari } from './PemetaanMekari'
import { PanelPemetaan, PERAN_PEMETAAN } from './PemetaanDraf'
import { PanelPenggunaRkap } from './PenggunaRkap'
import { PanelAreal } from './DataDasar'
import { PanelHarga, PanelKalender, PanelKegiatan } from './MasterData'
import { FormMasuk, PanelIntegrasi, RingkasanProfil } from './Akses'
import { api, GalatApi, type Sesi } from './api'
import { useSidebar } from './sidebar'
import { useZebraTabel } from './tabelSeragam'

// NFR-11, SRS-04: Overview → Penyusunan → Pengendalian → Data Dasar.
const navigasi = [
  { grup: 'Overview', menu: [
    { id: 'dasbor', ikon: '◧', nama: 'Dasbor' },
    // FR-LAP-08: Anggaran Tahunan tepat di bawah Dasbor (perubahan dokumen 2026-12-04).
    { id: 'anggaran', ikon: '▦', nama: 'Anggaran Tahunan' },
    { id: 'unit', ikon: '▦', nama: 'Anggaran per Unit/Kebun' },
    { id: 'bulanan', ikon: '▥', nama: 'Anggaran & Realisasi' },
  ] },
  { grup: 'Penyusunan', menu: [
    { id: 'rkap', ikon: '▤', nama: 'Draft RKAP' },
    { id: 'produksi', ikon: '▲', nama: 'Produksi & Pendapatan' },
    { id: 'impor', ikon: '⇪', nama: 'Impor Excel' },
    { id: 'persetujuan', ikon: '✓', nama: 'Persetujuan' },
  ] },
  { grup: 'Pengendalian', menu: [
    { id: 'serapan', ikon: '◔', nama: 'Serapan vs PDO' },
    { id: 'pemetaan', ikon: '⇢', nama: 'Pemetaan Sub-kategori PDO' },
    { id: 'pdo', ikon: '⇄', nama: 'Form PDO + Pagu' },
  ] },
  { grup: 'Data Dasar', menu: [
    { id: 'areal', ikon: '⌗', nama: 'Blok & Areal Statemen' },
    { id: 'harga', ikon: '₨', nama: 'Harga Satuan' },
    { id: 'kegiatan', ikon: '≣', nama: 'Kegiatan, Bahan & Satuan' },
    // S2-17: nama layar mengikuti mockup (K-40).
    { id: 'kalender', ikon: '☷', nama: 'Kalender Kerja & Asumsi Data Keuangan' },
  ] },
]
// NFR-11: Gaji & Biaya Umum dibuka dari Anggaran per Unit/Kebun, tanpa menu sendiri.
const ruteTersembunyi = [{ id: 'umum', ikon: '▥', nama: 'Gaji & Biaya Umum' }]
// API-06: pembatasan di web hanya untuk navigasi; API tetap memeriksa peran.
const menuIntegrasi = { id: 'integrasi', ikon: '⇄', nama: 'Status Integrasi' }
// Peran tambahan RKAP (Staff Agronomi): hanya Admin.
const menuPengguna = { id: 'pengguna', ikon: '☺', nama: 'Pengguna RKAP' }

function langgananRute(ubah: () => void) {
  window.addEventListener('hashchange', ubah)
  return () => window.removeEventListener('hashchange', ubah)
}

function ruteAktif() {
  return window.location.hash.slice(2) || 'dasbor'
}

const KUNCI_SESI = 'rkap.sesi'

function bacaSesi(): Sesi | null {
  try {
    const sesi = JSON.parse(window.sessionStorage.getItem(KUNCI_SESI) ?? 'null') as Sesi | null
    return sesi && typeof sesi.token === 'string' && typeof sesi.peran === 'string' && Array.isArray(sesi.unit) ? sesi : null
  } catch {
    return null
  }
}

function simpanSesi(sesi: Sesi | null) {
  try {
    if (sesi) window.sessionStorage.setItem(KUNCI_SESI, JSON.stringify(sesi))
    else window.sessionStorage.removeItem(KUNCI_SESI)
  } catch { /* penyimpanan diblokir peramban: sesi tetap di memori saja */ }
}

// SRS-04, NFR-02, NFR-08, API-01..03
export function App() {
  const [rute, kodeUnit] = useSyncExternalStore(langgananRute, ruteAktif).split('/')
  const [pilihanTahun, aturTahun] = useState('')
  // Sesi disimpan di sessionStorage tab ini: bertahan saat halaman dimuat ulang, hilang saat tab
  // ditutup atau keluar. Token kedaluwarsa (8 jam, SRS-05) tetap dijawab 401 → kembali ke login.
  const [sesi, aturSesiMemori] = useState<Sesi | null>(bacaSesi)
  const aturSesi = useCallback((baru: Sesi | null) => { simpanSesi(baru); aturSesiMemori(baru) }, [])
  const [pesanMasuk, aturPesanMasuk] = useState('')
  const [keluarBerjalan, aturKeluarBerjalan] = useState(false)
  const [pilihanVersi, aturPilihanVersi] = useState<{ tahun: string; id: string }>()
  const { sembunyi: sembunyiSide, alihkan: alihkanSide } = useSidebar()
  useZebraTabel()
  const kedaluwarsa = useCallback(() => {
    aturPesanMasuk('Sesi tidak berlaku. Silakan masuk kembali.')
    aturSesi(null)
    aturPilihanVersi(undefined)
  }, [aturSesi])

  const tahunApi = useDataAnggaran<{ tahun: number; status: string }[]>(sesi ? '/tahun' : null, sesi?.token ?? '', kedaluwarsa)
  const opsiTahun = tahunApi.data ?? []
  const tahun = opsiTahun.some(t => String(t.tahun) === pilihanTahun) ? pilihanTahun : String(opsiTahun[0]?.tahun ?? '')
  const tampilVersi = !!tahun && !!sesi && (['rkap', 'unit', 'umum', 'produksi', 'impor'].includes(rute) || (rute === 'persetujuan' && aksesPersetujuan(sesi.peran)))
  const daftar = useDataAnggaran<{ versi: VersiRkap[] }>(tampilVersi ? `/versi?tahun=${tahun}` : null, sesi?.token ?? '', kedaluwarsa)
  const opsiVersi = daftar.data?.versi ?? []
  const versi = opsiVersi.find(v => pilihanVersi?.tahun === tahun && v.id === pilihanVersi.id)
    ?? opsiVersi.find(v => ['draf', 'dikembalikan', 'diajukan', 'disetujui_sebagian'].includes(v.status))
    ?? opsiVersi.find(v => v.status === 'disahkan') ?? opsiVersi[0]
  function muatVersi(id?: string) {
    if (id) aturPilihanVersi({ tahun, id })
    daftar.muat()
  }

  async function keluar() {
    if (!sesi || keluarBerjalan) return
    aturKeluarBerjalan(true)
    aturPesanMasuk('')
    try {
      await api('/auth/logout', { metode: 'POST', token: sesi.token })
    } catch (error) {
      if (!(error instanceof GalatApi && error.status === 401)) {
        aturPesanMasuk('Anda telah keluar dari perangkat ini, tetapi pencabutan sesi di server tidak terkonfirmasi.')
      }
    } finally {
      aturSesi(null)
      aturPilihanVersi(undefined)
      aturKeluarBerjalan(false)
    }
  }

  if (!sesi) return <FormMasuk masuk={aturSesi} pesan={pesanMasuk} />
  const labelSide = sembunyiSide ? 'Tampilkan menu' : 'Sembunyikan menu'

  // Pemetaan Sub-kategori PDO: hanya Manajer Keuangan dan Staff Keuangan (API tetap memeriksa peran).
  const navPeran = PERAN_PEMETAAN.includes(sesi.peran) ? navigasi
    : navigasi.map(g => ({ ...g, menu: g.menu.filter(m => m.id !== 'pemetaan') }))
  const menu = ['ADMIN', 'MANAJER_KEUANGAN'].includes(sesi.peran)
    ? [...navPeran, { grup: 'Integrasi', menu: [menuIntegrasi, {id:'mekari', ikon:'⇄', nama:'Pemetaan Mekari'},
      ...(sesi.peran === 'ADMIN' ? [menuPengguna] : [])] }] : navPeran
  const daftarMenu = [...menu.flatMap(({ menu }) => menu), ...ruteTersembunyi]
  const aktif = daftarMenu.find(({ id }) => id === rute) ?? daftarMenu[0]
  const PanelData = { areal: PanelAreal, harga: PanelHarga, kegiatan: PanelKegiatan }[aktif.id]
  const judul = ({
    dasbor: `Dasbor RKAP ${tahun}`, anggaran: `Anggaran Tahunan ${tahun}`, rkap: `Draft RKAP ${tahun}`, impor: 'Impor Excel RKAP',
    persetujuan: `Persetujuan RKAP ${tahun}`, bulanan: 'Anggaran & Realisasi per Bulan',
    serapan: 'Serapan Anggaran vs PDO', pdo: 'Form PDO dengan Pagu RKAP',
    pemetaan: `Pemetaan Sub-kategori PDO${kodeUnit ? ` — ${kodeUnit}` : ''}`,
    areal: `Blok & Areal Statemen ${tahun}`, harga: `Harga Satuan ${tahun}`,
    kalender: `Kalender Kerja & Asumsi Data Keuangan ${tahun}`,
    // NFR-11: judul layar menyertakan unit yang sedang dibuka.
    unit: `Anggaran per Unit/Kebun${kodeUnit ? ` — ${kodeUnit}` : ''}`,
    umum: `Gaji & Biaya Umum${kodeUnit ? ` — ${kodeUnit}` : ''}`,
  } as Record<string, string>)[aktif.id] ?? aktif.nama
  const konteks = ({
    dasbor: `Tahun anggaran ${tahun}`,
    anggaran: 'Struktur pos anggaran · Pendapatan → OPEX → EBITDA → CAPEX → KPI',
    rkap: 'Daftar unit, proyek, dan versi',
    unit: 'Level 1 · nominal per pusat biaya & kelompok kegiatan',
    umum: 'Anggaran per Unit/Kebun · templat RKAP Biaya Umum · nominal per bulan',
    produksi: `RKAP produksi TBS ${tahun}`,
    bulanan: `Pendapatan dan biaya · RKAP ${tahun} vs realisasi`,
    impor: 'Unggah → validasi → hitung ulang → pratinjau → simpan',
    persetujuan: 'Alur: Draf → Diajukan → Disetujui Sebagian → Disahkan',
    pdo: 'Tampilan di aplikasi PDO',
    areal: 'Blok dari Aplikasi Panen (MCP) · fase tahun anggaran milik RKAP',
    harga: 'Satu daftar per kebun per tahun',
    kegiatan: 'Master milik RKAP; sub-kategori PDO dibaca dari PDO',
    kalender: 'Hari efektif panen dan asumsi tahunan',
  } as Record<string, string>)[aktif.id] ?? `RKAP ${tahun}`

  return (
    <div className={`app min-h-screen${sembunyiSide ? ' sidebar-tersembunyi' : ''}`}>
      <aside className="sidebar" hidden={sembunyiSide}>
        <div className="brand flex items-center gap-3">
          <span className="logo" aria-hidden="true">RKAP</span>
          <div><strong>RKAP Barumun</strong><small>PT Barumun Palma Nauli</small></div>
        </div>
        <nav aria-label="Navigasi utama">
          {menu.map(({ grup, menu }) => (
            <div key={grup}>
              <div className="nav-grup">{grup}</div>
              {menu.map(({ id, nama, ikon }) => (
                <a key={id} href={`#/${id}`} aria-current={aktif.id === id ? 'page' : undefined}>
                  <span className="ikon" aria-hidden="true">{ikon}</span>
                  {id === 'rkap' ? `Draft RKAP ${tahun}` : nama}
                  {id === 'pdo' && <span className="pdo">PDO</span>}
                </a>
              ))}
            </div>
          ))}
        </nav>
        <div className="profil">
          <RingkasanProfil profil={sesi} />
          <button className="tombol-keluar" type="button" disabled={keluarBerjalan} onClick={keluar}>
            {keluarBerjalan ? 'Mengakhiri sesi...' : 'Keluar'}
          </button>
        </div>
      </aside>
      <div className="min-w-0">
        <header className="top flex flex-wrap items-center gap-3">
          {/* NFR-12: tombol ☰ dan pintasan Ctrl/⌘ + B. */}
          <button type="button" className="tombol-menu" aria-expanded={!sembunyiSide}
            title={`${labelSide} (Ctrl + B)`} aria-label={labelSide} onClick={alihkanSide}>☰</button>
          <div className="grow">
            <div className="crumb">{konteks}</div>
            <h1>{judul}</h1>
          </div>
          <select className="tahun" aria-label="Tahun anggaran" value={tahun} onChange={e => aturTahun(e.target.value)}>
            {opsiTahun.map(t => <option key={t.tahun} value={t.tahun}>Tahun Anggaran {t.tahun}</option>)}
          </select>
          {tampilVersi && versi && <select className="tahun" aria-label="Versi RKAP" value={versi.id} onChange={e => aturPilihanVersi({ tahun, id: e.target.value })}>
            {opsiVersi.map(v => <option key={v.id} value={v.id}>{v.kode} · {labelStatusVersi(v.status)}</option>)}
          </select>}
        </header>
        <main className="konten">
          {sesi.peran === 'MANAJER_KEUANGAN' && tahunApi.data && (aktif.id === 'rkap' || (!tahun && aktif.id === 'dasbor')) &&
            <BukaTahun daftar={opsiTahun} token={sesi.token} kedaluwarsa={kedaluwarsa} dibuka={baru=>{aturTahun(baru); tahunApi.muat()}}/>}

          {!tahun && !['integrasi', 'pengguna'].includes(aktif.id) ? <section className="kartu">{tahunApi.galat ? <Galat pesan={tahunApi.galat}/> : tahunApi.data ? 'Belum ada tahun anggaran.' : 'Memuat tahun anggaran…'}</section> : aktif.id === 'pdo' ? (
            <section className="kartu" aria-labelledby="pdo-di-aplikasi-sumber">
              <h2 id="pdo-di-aplikasi-sumber">Pengajuan dana dilakukan di aplikasi PDO</h2>
              <p>RKAP menyediakan pagu dari versi yang berlaku. Buka aplikasi PDO untuk membuat pengajuan dan melihat pengecekan pagu.</p>
            </section>
          ) : aktif.id === 'mekari' ? <PemetaanMekari sesi={sesi} kedaluwarsa={kedaluwarsa} /> 
          : aktif.id === 'pengguna' ? <PanelPenggunaRkap sesi={sesi} kedaluwarsa={kedaluwarsa} /> : aktif.id === 'integrasi' ? <PanelIntegrasi sesi={sesi} kedaluwarsa={kedaluwarsa} /> : aktif.id === 'kalender' ? (
            // S2-10: `#/kalender/<kebun>` membuka layar ini langsung pada isian harga kebun itu.
            <PanelKalender key={`kalender:${tahun}:${kodeUnit ?? ''}`} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} kodeKebun={kodeUnit} />
          ) : PanelData ? (
            <PanelData key={`${aktif.id}:${tahun}`} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'dasbor' ? (
            <PanelDasbor key={tahun} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'anggaran' ? (
            <PanelAnggaranTahunan key={tahun} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'bulanan' ? (
            <PanelArusKas key={tahun} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'serapan' ? (
            <PanelSerapan key={`${tahun}:${kodeUnit ?? ''}`} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} kodeUnit={kodeUnit} />
          ) : aktif.id === 'pemetaan' ? (
            <PanelPemetaan key={`${tahun}:${kodeUnit ?? ''}`} tahun={tahun} kodeUnit={kodeUnit} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : tampilVersi && !daftar.data ? (
            <section className="kartu">{daftar.galat ? <Galat pesan={daftar.galat} /> : <p role="status">Memuat versi RKAP…</p>}</section>
          ) : aktif.id === 'persetujuan' ? (
            !aksesPersetujuan(sesi.peran) ? <section className="kartu"><p>Persetujuan konsolidasi hanya tersedia bagi peran dengan akses semua unit.</p></section>
              : <PanelPersetujuan key={`${tahun}:${versi?.id ?? ''}`} tahun={tahun} versi={versi?.id} daftarVersi={opsiVersi} muatVersi={muatVersi} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'impor' ? (
            <PanelImpor key={`${tahun}:${versi?.id ?? ''}:${kodeUnit ?? ''}`} tahun={tahun} versi={versi?.id} sesi={sesi} kedaluwarsa={kedaluwarsa} kodeUnit={kodeUnit} />
          ) : ['rkap', 'unit', 'umum', 'produksi'].includes(aktif.id) ? (
            <PanelAnggaran key={`${tahun}:${versi?.id ?? ''}`} tahun={tahun} versi={versi?.id} muatVersi={muatVersi} sesi={sesi} kedaluwarsa={kedaluwarsa} rute={aktif.id} kodeUnit={kodeUnit} />
          ) : null}
        </main>
      </div>
    </div>
  )
}
