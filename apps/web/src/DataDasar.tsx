import { useEffect, useState, type FormEvent, type ReactNode } from 'react'
import { api, apiDenganMeta, GalatApi, type Sesi, type SumberBasi } from './api'
import { formatAngka, nilaiIsian } from './format'
import { PERAN_AGRONOMI } from './unit'

export type Konteks = { tahun: string; sesi: Sesi; kedaluwarsa: () => void }
export type Unit = { id: string; code: string; name: string; is_active: boolean }
export type Referensi = { unit: Unit[]; kebun: { id: string; code: string; name: string; units: Unit[] }[] }
// Peran berkedudukan HO tidak terikat satu kebun, jadi PDO tidak mengirim unit untuk mereka (X-07).
export const lintasUnit = (peran: string) => ['ADMIN', 'MANAJER_KEBUN', 'MANAJER_KEUANGAN', 'DIREKTUR_OPERASIONAL', 'DIREKTUR_KEUANGAN', 'STAFF_KEUANGAN', 'STAFF_PURCHASING', 'STAFF_AGRONOMI'].includes(peran)

export function useData<T>(jalur: string | null, { sesi, kedaluwarsa }: { sesi: Pick<Sesi, 'token'>; kedaluwarsa: () => void }) {
  const [versi, ubahVersi] = useState(0)
  const kunci = `${jalur}:${versi}`
  const [hasil, aturHasil] = useState<{ kunci: string; data?: T; sumberBasi?: SumberBasi; galat?: string }>()
  const muatUlang = () => ubahVersi(v => v + 1)

  useEffect(() => {
    if (!jalur) return
    const kontrol = new AbortController()
    apiDenganMeta<T>(jalur, { token: sesi.token, signal: kontrol.signal })
      .then(respons => { if (!kontrol.signal.aborted) aturHasil({ kunci, ...respons }) })
      .catch(error => {
        if (kontrol.signal.aborted) return
        if (error instanceof GalatApi && error.status === 401) kedaluwarsa()
        else aturHasil({ kunci, galat: pesanGalat(error) })
      })
    return () => kontrol.abort()
  }, [jalur, kunci, sesi.token, kedaluwarsa])

  return { ...(hasil?.kunci === kunci ? hasil : undefined), memuat: Boolean(jalur && hasil?.kunci !== kunci), muatUlang, versi }
}

export function pesanGalat(error: unknown) {
  return error instanceof GalatApi ? error.message : 'Tidak dapat menghubungi layanan RKAP.'
}

export function useSimpan({ sesi, kedaluwarsa }: Konteks, selesai: () => void) {
  const [pesan, aturPesan] = useState('')
  const [galat, aturGalat] = useState('')
  const [sibuk, aturSibuk] = useState(false)
  async function simpan(jalur: string, metode: 'POST' | 'PUT' | 'DELETE', data?: object) {
    if (sibuk) return
    aturSibuk(true)
    aturPesan('')
    aturGalat('')
    try {
      await api(jalur, { token: sesi.token, metode, data })
      selesai()
      aturPesan('Perubahan tersimpan.')
    } catch (error) {
      if (error instanceof GalatApi && error.status === 401) kedaluwarsa()
      else aturGalat(pesanGalat(error))
    } finally {
      aturSibuk(false)
    }
  }
  return { simpan, sibuk, pesan, galat }
}

const waktu = new Intl.DateTimeFormat('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
export function StatusData({ galat, memuat, sumberBasi }: { galat?: string; memuat?: boolean; sumberBasi?: SumberBasi }) {
  return <>{galat && <p className="pesan-galat" role="alert">{galat}</p>}{memuat && <p role="status">Memuat data…</p>}
    {sumberBasi && <div className="catatan-data">Sumber {sumberBasi.server} tidak tersedia. Data per {waktu.format(new Date(sumberBasi.terakhir_sukses_pada))}.</div>}</>
}

export function Tabel({ kolom, anak, nama }: { kolom: string[]; anak: ReactNode; nama: string }) {
  return <div className="tabel-data" role="region" aria-label={nama} tabIndex={0}><table>
    <thead><tr>{kolom.map(judul => <th key={judul} scope="col">{judul}</th>)}</tr></thead><tbody>{anak}</tbody>
  </table></div>
}

export const faseAreal = ['TM', 'TBM1', 'TBM2', 'TBM3', 'BIBITAN', 'TANAM_ULANG']
const labelFase: Record<string, string> = { TBM1: 'TBM I', TBM2: 'TBM II', TBM3: 'TBM III', TANAM_ULANG: 'Tanam ulang', BIBITAN: 'Bibitan' }
const jenisAreal = { kantor: 'Kantor', perumahan: 'Perumahan', bibitan: 'Bibitan', jalan: 'Jalan', lain: 'Lainnya' }
// ENT-15: satu blok dapat memuat beberapa tahun tanam, masing-masing dengan fase, luas, dan pokoknya.
type Bagian = { tahun_tanam: number; fase: string; luas_ha: number | string; pokok: number }
// Nilai dalam formulir disimpan sebagai teks supaya kolom angka dapat dikosongkan saat diketik.
type BarisBlok = { tahun_tanam: number | string; fase: string; luas_ha: string; pokok: string }
type Areal = {
  blok: { id: string; kode_blok: string; tahun_tanam: number; luas_ha: number | string; pokok: number; status: string; aktif: boolean; komposisi: Bagian[] }[]
  luas_non_tanaman: { jenis: string; luas_ha: string | number }[]
}

// FR-DAT-02/03, API-10/11, MCP-05
export function PanelAreal(konteks: Konteks) {
  const refs = useData<Referensi>('/referensi/unit', konteks)
  const unitAktif = refs.data?.unit.filter(u => u.is_active) ?? []
  const [pilihan, pilih] = useState('')
  const unit = unitAktif.find(u => u.id === pilihan) ?? unitAktif[0]
  return <div className="tumpuk-data">
    <StatusData {...refs} />
    <div className="tab-data" role="group" aria-label="Unit anggaran">
      {unitAktif.map(u => <button key={u.id} type="button" aria-pressed={u.id === unit?.id} onClick={() => pilih(u.id)}>{u.code}</button>)}
    </div>
    <div className="catatan-data">Daftar blok berasal dari <b>Aplikasi Panen</b>. RKAP menyimpan komposisi tahun tanam tiap blok beserta fase, luas, dan pokoknya untuk tahun anggaran, serta luas non-tanaman. Satu blok boleh memuat lebih dari satu tahun tanam.</div>
    {unit ? <ArealUnit key={unit.id} konteks={konteks} unit={unit} /> : refs.data && <p>Belum ada unit aktif dalam cakupan.</p>}
  </div>
}

function ArealUnit({ konteks, unit }: { konteks: Konteks; unit: Unit }) {
  const { tahun, sesi } = konteks
  const jalur = `/tahun/${tahun}/areal`
  const data = useData<Areal>(`${jalur}?unit=${encodeURIComponent(unit.id)}`, konteks)
  const simpan = useSimpan(konteks, data.muatUlang)
  const bolehUbah = PERAN_AGRONOMI.includes(sesi.peran) && (lintasUnit(sesi.peran) || sesi.unit.includes(unit.id))
  return <>
    <StatusData {...data} /><StatusData galat={simpan.galat} />
    {simpan.pesan && <p role="status">{simpan.pesan}</p>}
    <div className="bar-data"><h2>{unit.name}</h2><button className="tombol-data" onClick={data.muatUlang} type="button" disabled={simpan.sibuk}>Muat ulang dari Panen</button></div>
    {data.data && <FormAreal key={data.versi} areal={data.data} tahun={tahun} ubah={bolehUbah && !data.sumberBasi} sibuk={simpan.sibuk}
      salin={() => { if (window.confirm('Salin fase dari tahun lalu dan gantikan fase yang tersimpan?')) void simpan.simpan(`${jalur}/${unit.id}/salin-dari/${Number(tahun) - 1}`, 'POST') }}
      kirim={payload => simpan.simpan(`${jalur}/${unit.id}`, 'PUT', payload)} />}
  </>
}

function FormAreal({ areal, tahun, ubah, sibuk, salin, kirim }: { areal: Areal; tahun: string; ubah: boolean; sibuk: boolean; salin: () => void; kirim: (data: object) => void }) {
  // S2-16: luas dari API bertipe desimal ENT (`162.870000`) — isian memakai nilai tanpa nol di belakang koma.
  const awal = (): Record<string, BarisBlok[]> => Object.fromEntries(areal.blok.map(b => [b.id, b.komposisi?.length
    ? b.komposisi.map((k): BarisBlok => ({ tahun_tanam: k.tahun_tanam, fase: k.fase, luas_ha: nilaiIsian(k.luas_ha), pokok: nilaiIsian(k.pokok) }))
    : [{ tahun_tanam: b.tahun_tanam, fase: '', luas_ha: nilaiIsian(b.luas_ha), pokok: nilaiIsian(b.pokok) }]]))
  const [komposisi, aturKomposisi] = useState<Record<string, BarisBlok[]>>(awal)
  const [luas, aturLuas] = useState<Record<string, string>>(() => Object.fromEntries(areal.luas_non_tanaman.map(a => [a.jenis, nilaiIsian(a.luas_ha)])))
  const totalNon = Object.values(luas).reduce((sum, n) => sum + (Number(n) || 0), 0)
  const bagian = Object.values(komposisi).flat()
  const totalLuas = (saring: (k: { fase: string }) => boolean) => bagian.filter(saring).reduce((sum, k) => sum + (Number(k.luas_ha) || 0), 0)
  const tm = totalLuas(k => k.fase === 'TM')
  const tbm = totalLuas(k => k.fase.startsWith('TBM'))
  const ubahBagian = (id: string, i: number, nilai: Partial<BarisBlok>) =>
    aturKomposisi({ ...komposisi, [id]: komposisi[id].map((k, j) => j === i ? { ...k, ...nilai } : k) })
  const pecah = (id: string) => aturKomposisi({ ...komposisi, [id]: [...komposisi[id], { tahun_tanam: '', fase: '', luas_ha: '0', pokok: '0' }] })
  const hapus = (id: string, i: number) => aturKomposisi({ ...komposisi, [id]: komposisi[id].filter((_, j) => j !== i) })
  function submit(event: FormEvent) {
    event.preventDefault()
    kirim({
      blok: Object.entries(komposisi)
        .map(([blok_ref, bagian]) => ({
          blok_ref,
          komposisi: bagian.filter(k => k.fase && k.tahun_tanam !== '')
            .map(k => ({ tahun_tanam: Number(k.tahun_tanam), fase: k.fase, luas_ha: k.luas_ha || '0', pokok: Number(k.pokok) || 0 })),
        }))
        .filter(b => b.komposisi.length),
      luas_non_tanaman: Object.entries(luas).filter(([, nilai]) => nilai !== '').map(([jenis, nilai]) => ({ jenis, luas_ha: nilai })),
    })
  }
  return <>
    <div className="grid-kpi">{([['Luas TM', tm], ['Luas TBM', tbm], ['Luas non-tanaman', totalNon], ['Total areal', totalLuas(() => true) + totalNon]] as const).map(([judul, nilai]) =>
      <div className="kartu" key={judul}><p>{judul}</p><b>{formatAngka(nilai)} ha</b></div>)}</div>
    <form className="kartu" onSubmit={submit}>
      <div className="bar-data"><h2>Blok</h2>{ubah && <button className="tombol-data" type="button" disabled={sibuk} onClick={salin}>Salin dari {Number(tahun) - 1}</button>}</div>
      <fieldset disabled={!ubah || sibuk}>
        <Tabel nama="Blok Aplikasi Panen" kolom={['Blok', 'Tahun tanam', `Fase ${tahun}`, 'Luas (ha)', 'Jumlah pokok', 'Pokok/ha', 'Status Panen']} anak={areal.blok.flatMap(b => (komposisi[b.id] ?? []).map((k, i) => (
          <tr key={`${b.id}-${i}`}>
            <th scope="row">{i === 0 ? b.kode_blok : ''}</th>
            <td>{ubah && b.aktif
              ? <input aria-label={`Tahun tanam ${b.kode_blok} baris ${i + 1}`} type="number" min="1900" max="2999" step="1" value={k.tahun_tanam}
                onChange={e => ubahBagian(b.id, i, { tahun_tanam: e.target.value === '' ? '' : Number(e.target.value) })} />
              : k.tahun_tanam}</td>
            <td>{ubah && b.aktif
              ? <select aria-label={`Fase ${b.kode_blok} baris ${i + 1}`} value={k.fase} onChange={e => ubahBagian(b.id, i, { fase: e.target.value })}>
                <option value="">Belum diisi</option>{faseAreal.map(f => <option key={f} value={f}>{labelFase[f] ?? f}</option>)}</select>
              : labelFase[k.fase] ?? (k.fase || 'Belum diisi')}</td>
            <td>{ubah && b.aktif
              ? <input aria-label={`Luas ${b.kode_blok} baris ${i + 1}`} type="number" min="0" step="any" value={k.luas_ha} onChange={e => ubahBagian(b.id, i, { luas_ha: e.target.value })} />
              : formatAngka(Number(k.luas_ha))}</td>
            <td>{ubah && b.aktif
              ? <input aria-label={`Pokok ${b.kode_blok} baris ${i + 1}`} type="number" min="0" step="1" value={k.pokok} onChange={e => ubahBagian(b.id, i, { pokok: e.target.value })} />
              : formatAngka(Number(k.pokok))}</td>
            <td>{Number(k.luas_ha) > 0 ? formatAngka(Number(k.pokok) / Number(k.luas_ha)) : '—'}</td>
            <td>{i === 0 ? (b.aktif ? b.status : 'Tidak aktif') : ''}{ubah && b.aktif && <>
              {i === 0 && <button className="tombol-data" type="button" onClick={() => pecah(b.id)}>+ tahun tanam</button>}
              {i > 0 && <button className="tombol-data" type="button" onClick={() => hapus(b.id, i)}>Hapus</button>}</>}</td>
          </tr>
        )))} />
        {!areal.blok.length && <p>Belum ada blok dari Aplikasi Panen.</p>}
        <h2 className="mt-4">Luas non-tanaman</h2>
        <div className="bidang-data">{Object.entries(jenisAreal).map(([kode, label]) => (
          <label key={kode}>{label} (ha){ubah ? <input type="number" min="0" step="any" value={luas[kode] ?? ''} onChange={e => aturLuas({ ...luas, [kode]: e.target.value })} />
            : <span>{luas[kode] === undefined ? '—' : formatAngka(Number(luas[kode]))}</span>}</label>
        ))}</div>
      </fieldset>
      {ubah && <button className="tombol-utama mt-4" type="submit" disabled={sibuk}>Simpan areal</button>}
    </form>
  </>
}

const bulanNama = new Intl.DateTimeFormat('id-ID', { month: 'long', timeZone: 'UTC' })

// FR-DAT-08, API-15, MCP-06, BR-PRD-02
export function KalenderKerja({ konteks, unit }: { konteks: Konteks; unit?: Unit }) {
  const { tahun, sesi } = konteks
  const [segarkan, aturSegarkan] = useState(false)
  const data = useData<{
    hari_libur: { tanggal: string; nama: string; jenis: string }[]
    bulan: { bulan: number; hari_kalender: number; minggu: number; hari_libur: number; hari_efektif: number }[]
  }>(unit || lintasUnit(sesi.peran) ? `/tahun/${tahun}/kalender${[unit && `unit=${encodeURIComponent(unit.id)}`, segarkan && 'segarkan=1'].filter(Boolean).map((q, i) => `${i ? '&' : '?'}${q}`).join('')}` : null, konteks)
  return <section className="kartu min-w-0"><h2>Kalender kerja</h2><p>Hari libur dibaca dari Aplikasi Panen. Hari efektif dihitung oleh API. Data disimpan 1 hari; bila hari libur baru diinput di Aplikasi Panen, muat ulang.</p>
    <button type="button" disabled={data.memuat} onClick={() => { aturSegarkan(true); data.muatUlang() }}>Muat ulang dari Aplikasi Panen</button>
    <StatusData {...data} />
    {data.data && <Tabel nama="Hari kerja efektif" kolom={['Bulan', 'Hari', 'Minggu', 'Libur (tanggal)', 'Efektif']} anak={data.data.bulan.map(b =>
      <tr key={b.bulan}><th scope="row">{bulanNama.format(new Date(Date.UTC(Number(tahun), b.bulan - 1, 1)))}</th><td>{b.hari_kalender}</td><td>{b.minggu}</td>
        <td>{data.data?.hari_libur.filter(l => Number(l.tanggal.slice(5, 7)) === b.bulan).map(l => <div key={`${l.tanggal}:${l.nama}`}>{Number(l.tanggal.slice(8, 10))} · {l.nama}</div>)}</td>
        <td><b>{b.hari_efektif}</b></td></tr>)} />}
  </section>
}
