import { useCallback, useState, useSyncExternalStore } from 'react'
import { PanelAnggaran } from './Anggaran'
import { PanelImpor } from './Impor'
import { PanelDasbor, PanelSerapan } from './Laporan'
import { PanelArusKas } from './ArusKas'
import { aksesPersetujuan, labelStatusVersi, PanelPersetujuan, type VersiRkap } from './Persetujuan'
import { Galat, useDataAnggaran } from './anggaranBersama'
import { PanelAreal } from './DataDasar'
import { PanelHarga, PanelKalender, PanelKegiatan } from './MasterData'
import { FormMasuk, PanelIntegrasi, RingkasanProfil } from './Akses'
import { api, GalatApi, type Sesi } from './api'

// SRS-04, NFR-09: kerangka navigasi mengikuti mockup; kode menandai acuan, bukan status implementasi.
const navigasi = [
  { grup: 'RKAP', menu: [
    { id: 'dasbor', ikon: '◧', nama: 'Dasbor', kode: ['FR-LAP-01', 'BR-HIT-06', 'BR-HIT-07'] },
    { id: 'rkap', ikon: '▤', nama: 'RKAP', kode: ['FR-RKP-01', 'BR-HO-01'] },
    { id: 'unit', ikon: '▦', nama: 'Anggaran Unit', kode: ['FR-RKP-02', 'FR-RKP-03', 'FR-RKP-11'] },
    { id: 'umum', ikon: '▥', nama: 'Gaji & Biaya Umum', kode: ['FR-RKP-11', 'BR-HIT-08'] },
    { id: 'produksi', ikon: '▲', nama: 'Produksi & Pendapatan', kode: ['FR-RKP-08', 'FR-RKP-09'] },
    { id: 'bulanan', ikon: '▥', nama: 'Anggaran & Realisasi', kode: ['FR-LAP-07', 'BR-HO-01'] },
    { id: 'impor', ikon: '⇪', nama: 'Impor Excel', kode: ['FR-IMP-01', 'FR-IMP-02', 'FR-IMP-03', 'FR-IMP-04', 'FR-IMP-05', 'FR-IMP-06', 'FR-IMP-07', 'BR-HRG-02', 'BR-HRG-03'] },
    { id: 'persetujuan', ikon: '✓', nama: 'Persetujuan', kode: ['FR-APR-01', 'FR-APR-02', 'FR-APR-03', 'FR-APR-04', 'BR-APR-01', 'BR-APR-02', 'BR-APR-03', 'BR-APR-04', 'BR-APR-05', 'BR-REV-01', 'BR-REV-02', 'K-15'] },
  ] },
  { grup: 'Pengendalian', menu: [
    { id: 'serapan', ikon: '◔', nama: 'Serapan vs PDO', kode: ['FR-LAP-02', 'FR-PDO-02'] },
    { id: 'pdo', ikon: '⇄', nama: 'Form PDO + Pagu', kode: ['FR-PDO-03', 'FR-PDO-04'] },
  ] },
  { grup: 'Data Dasar', menu: [
    { id: 'areal', ikon: '⌗', nama: 'Blok & Areal Statemen', kode: ['FR-DAT-02', 'FR-DAT-03'] },
    { id: 'harga', ikon: '₨', nama: 'Harga Satuan', kode: ['FR-DAT-06', 'BR-HRG-01'] },
    { id: 'kegiatan', ikon: '≣', nama: 'Kegiatan, Bahan & Satuan', kode: ['FR-DAT-04', 'FR-DAT-05', 'FR-DAT-07'] },
    { id: 'kalender', ikon: '☷', nama: 'Kalender & Asumsi', kode: ['FR-DAT-08', 'FR-DAT-09'] },
  ] },
  { grup: 'Dokumen', menu: [
    { id: 'trace', ikon: '⌘', nama: 'Peta Layar ↔ PRD', kode: ['NFR-09'] },
  ] },
]
// API-06: pembatasan di web hanya untuk navigasi; API tetap memeriksa peran.
const menuIntegrasi = { id: 'integrasi', ikon: '⇄', nama: 'Status Integrasi', kode: ['NFR-10'] }

function langgananRute(ubah: () => void) {
  window.addEventListener('hashchange', ubah)
  return () => window.removeEventListener('hashchange', ubah)
}

function ruteAktif() {
  return window.location.hash.slice(2) || 'dasbor'
}

// SRS-04, NFR-02, NFR-08, API-01..03
export function App() {
  const [rute, kodeUnit] = useSyncExternalStore(langgananRute, ruteAktif).split('/')
  const [tahun, aturTahun] = useState('2027')
  // Token hanya berada dalam memori; memuat ulang halaman meminta login kembali.
  const [sesi, aturSesi] = useState<Sesi | null>(null)
  const [pesanMasuk, aturPesanMasuk] = useState('')
  const [keluarBerjalan, aturKeluarBerjalan] = useState(false)
  const [kodeAktif, aturKode] = useState(true)
  const [pilihanVersi, aturPilihanVersi] = useState<{ tahun: string; id: string }>()
  const kedaluwarsa = useCallback(() => {
    aturPesanMasuk('Sesi tidak berlaku. Silakan masuk kembali.')
    aturSesi(null)
    aturPilihanVersi(undefined)
  }, [])

  const tampilVersi = !!sesi && (['rkap', 'unit', 'umum', 'produksi', 'impor'].includes(rute) || (rute === 'persetujuan' && aksesPersetujuan(sesi.peran)))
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

  const menu = ['ADMIN', 'MANAJER_KEUANGAN'].includes(sesi.peran)
    ? [...navigasi, { grup: 'Integrasi', menu: [menuIntegrasi] }] : navigasi
  const daftarMenu = menu.flatMap(({ menu }) => menu)
  const aktif = daftarMenu.find(({ id }) => id === rute) ?? daftarMenu[0]
  const PanelData = { areal: PanelAreal, harga: PanelHarga, kegiatan: PanelKegiatan, kalender: PanelKalender }[aktif.id]
  const judul = aktif.id === 'dasbor' ? `Dasbor RKAP ${tahun}` : aktif.id === 'rkap' ? `RKAP ${tahun}` : aktif.id === 'impor' ? 'Impor Excel RKAP' : aktif.id === 'persetujuan' ? `Persetujuan RKAP ${tahun}` : aktif.nama

  return (
    <div className="app min-h-screen">
      <aside className="sidebar">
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
                  {id === 'rkap' ? `RKAP ${tahun}` : nama}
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
          <div className="grow">
            <div className="crumb">RKAP {tahun}</div>
            <h1>{judul}</h1>
          </div>
          <select className="tahun" aria-label="Tahun anggaran" value={tahun} onChange={e => aturTahun(e.target.value)}>
            <option value="2027">Tahun Anggaran 2027</option>
            <option value="2026">Tahun Anggaran 2026</option>
          </select>
          {tampilVersi && versi && <select className="tahun" aria-label="Versi RKAP" value={versi.id} onChange={e => aturPilihanVersi({ tahun, id: e.target.value })}>
            {opsiVersi.map(v => <option key={v.id} value={v.id}>{v.kode} · {labelStatusVersi(v.status)}</option>)}
          </select>}
          <label className="kontrol">
            <input type="checkbox" checked={kodeAktif} onChange={e => aturKode(e.target.checked)} />
            Kode PRD
          </label>
        </header>
        <main className="konten">
          {kodeAktif && (
            <div className="trace flex flex-wrap items-center gap-1.5">
              Keterlacakan PRD: {aktif.kode.map(kode => <code key={kode}>{kode}</code>)}
            </div>
          )}
          {aktif.id === 'integrasi' ? <PanelIntegrasi sesi={sesi} kedaluwarsa={kedaluwarsa} /> : PanelData ? (
            <PanelData key={`${aktif.id}:${tahun}`} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'dasbor' ? (
            <PanelDasbor key={tahun} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'bulanan' ? (
            <PanelArusKas key={tahun} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'serapan' ? (
            <PanelSerapan key={`${tahun}:${kodeUnit ?? ''}`} tahun={tahun} sesi={sesi} kedaluwarsa={kedaluwarsa} kodeUnit={kodeUnit} />
          ) : tampilVersi && !daftar.data ? (
            <section className="kartu">{daftar.galat ? <Galat pesan={daftar.galat} /> : <p role="status">Memuat versi RKAP…</p>}</section>
          ) : aktif.id === 'persetujuan' ? (
            !aksesPersetujuan(sesi.peran) ? <section className="kartu"><p>Persetujuan konsolidasi hanya tersedia bagi peran dengan akses semua unit.</p></section>
              : <PanelPersetujuan key={`${tahun}:${versi?.id ?? ''}`} tahun={tahun} versi={versi?.id} daftarVersi={opsiVersi} muatVersi={muatVersi} sesi={sesi} kedaluwarsa={kedaluwarsa} />
          ) : aktif.id === 'impor' ? (
            <PanelImpor key={`${tahun}:${versi?.id ?? ''}:${kodeUnit ?? ''}`} tahun={tahun} versi={versi?.id} sesi={sesi} kedaluwarsa={kedaluwarsa} kodeUnit={kodeUnit} />
          ) : ['rkap', 'unit', 'umum', 'produksi'].includes(aktif.id) ? (
            <PanelAnggaran key={`${tahun}:${versi?.id ?? ''}`} tahun={tahun} versi={versi?.id} muatVersi={muatVersi} sesi={sesi} kedaluwarsa={kedaluwarsa} rute={aktif.id} kodeUnit={kodeUnit} />
          ) : (
            <section className="kartu" aria-labelledby="status-layar">
              <h2 id="status-layar">Layar belum tersedia</h2>
              <p>Belum ada data atau aktivitas anggaran.</p>
            </section>
          )}
        </main>
      </div>
    </div>
  )
}
