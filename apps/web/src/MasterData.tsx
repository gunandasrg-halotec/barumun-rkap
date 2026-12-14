import { useState, type FormEvent } from 'react'
import { PERAN_AGRONOMI } from './unit'
import { KalenderKerja, lintasUnit, useData, useSimpan, StatusData, Tabel, type Konteks, type Referensi } from './DataDasar'
import { formatAngka, formatRupiah, nilaiIsian } from './format'
import { kebunPenghasilTbs, penghasilTbs } from './unit'

type Nilai = string | number
type Satuan = { id: string; kode: string; nama: string; sinonim: string[] }
type Bahan = Satuan & { jenis: string; satuan_kode: string; isi_kemasan?: Nilai | null; subkategori_ref_default?: string | null }
type Kegiatan = { id: string; kode: string; nama: string; satuan_basis: string; pusat_biaya_kode: string; subkategori_ref_default?: string | null; aktif: boolean }
type Subkategori = { id: string; name: string; category: { name: string } }
type Harga = { bahan_id: string; satuan_kode: string; harga: Nilai; sumber: string; catatan?: string }
type Norma = { id: string; unit_ref: string; blok_ref?: string; bahan_id?: string; kegiatan_id?: string; semester: number; dosis: Nilai; satuan: string; sumber: string }
// S2-10: jejak penetapan dari audit (API-16).
type Asumsi = { id: string; kunci: string; kebun_kode?: string; nilai: Nilai; satuan: string
  ditetapkan_oleh?: string | null; ditetapkan_pada?: string | null }

const rp = (nilai: Nilai) => {
  const pecahan = /^(\d+)(?:\.(\d+))?$/.exec(String(nilai))
  return formatRupiah(pecahan ? BigInt(pecahan[1]) + (Number(pecahan[2]?.[0] ?? 0) >= 5 ? 1n : 0n) : Number(nilai))
}
const teks = (data: FormData, nama: string) => String(data.get(nama) ?? '').trim()
const angka = (nilai: Nilai | null | undefined) => nilai == null ? '—' : formatAngka(Number(nilai))

type Field = { nama: string; label: string; pilihan?: [string, string][]; jenis?: 'number' | 'checkbox'; opsional?: boolean }

function Editor({ fields, awal, sibuk, kirim, batal }: {
  fields: Field[]; awal?: Record<string, unknown>; sibuk: boolean; kirim: (data: FormData) => void; batal?: () => void
}) {
  function submit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    kirim(new FormData(event.currentTarget))
  }
  return <form className="editor-data" onSubmit={submit}>
    <fieldset disabled={sibuk} className="bidang-data">{fields.map(f =>
      <label key={f.nama}>{f.label}
        {f.pilihan ? <select name={f.nama} required={!f.opsional} defaultValue={String(awal?.[f.nama] ?? '')}>
          <option value="">{f.opsional ? 'Tidak dipilih' : 'Pilih'}</option>{f.pilihan.map(([id, label]) => <option key={id} value={id}>{label}</option>)}
        </select> : f.jenis === 'checkbox' ? <input type="checkbox" name={f.nama} defaultChecked={awal?.[f.nama] !== false} />
          : <input name={f.nama} type={f.jenis ?? 'text'} required={!f.opsional} min={f.jenis === 'number' ? 0 : undefined}
            step={f.jenis === 'number' ? 'any' : undefined} defaultValue={Array.isArray(awal?.[f.nama]) ? String(awal[f.nama]).split(',').join(', ') : String(awal?.[f.nama] ?? '')} />}
      </label>)}</fieldset>
    <div className="mt-3 flex gap-2"><button className="tombol-utama" type="submit" disabled={sibuk}>Simpan</button>
      {batal && <button className="tombol-data" type="button" disabled={sibuk} onClick={batal}>Batal</button>}</div>
  </form>
}

const daftar = <T extends { id: string; nama: string }>(rows: T[]) => rows.map(r => [r.id, r.nama] as [string, string])
const dasar: Field[] = [{ nama: 'kode', label: 'Kode' }, { nama: 'nama', label: 'Nama' }]
const sinonim: Field = { nama: 'sinonim', label: 'Sinonim, pisahkan dengan koma', opsional: true }

// FR-DAT-04/05/07, API-12/14
export function PanelKegiatan(konteks: Konteks) {
  const kegiatan = useData<Kegiatan[]>('/kegiatan', konteks)
  const bahan = useData<Bahan[]>('/bahan', konteks)
  const satuan = useData<Satuan[]>('/satuan', konteks)
  const sub = useData<Subkategori[]>('/referensi/subkategori', konteks)
  const pilihanSatuan: [string, string][] = (satuan.data ?? []).map(s => [s.kode, s.nama])
  const subkategori: Field = { nama: 'subkategori_ref_default', label: 'Sub-kategori PDO default', opsional: true,
    pilihan: (sub.data ?? []).map(s => [s.id, `${s.category.name} › ${s.name}`]) }
  const namaSub = (id?: string | null) => {
    const s = sub.data?.find(r => r.id === id)
    return s ? `${s.category.name} › ${s.name}` : '—'
  }
  return <div className="tumpuk-data">
    <div className="grid-data">
      <MasterTabel konteks={konteks} jalur="/kegiatan" judul="Kegiatan per pusat biaya" subjudul="Satuan basis dan sub-kategori PDO default."
        data={kegiatan} kolom={['Kode', 'Kegiatan', 'Satuan basis', 'Sub-kategori PDO default', 'Pusat biaya', 'Aktif']}
        isi={r => [r.kode, r.nama, r.satuan_basis, namaSub(r.subkategori_ref_default), r.pusat_biaya_kode, r.aktif ? 'Ya' : 'Tidak']}
        fields={[...dasar, { nama: 'pusat_biaya_kode', label: 'Pusat biaya' }, { nama: 'satuan_basis', label: 'Satuan basis', pilihan: pilihanSatuan }, subkategori,
          { nama: 'aktif', label: 'Aktif', jenis: 'checkbox' }]} />
      <div className="tumpuk-data">
        <MasterTabel konteks={konteks} jalur="/bahan" judul="Bahan & satuan" subjudul="Impor mencocokkan uraian dengan kode bahan."
          data={bahan} kolom={['Kode', 'Bahan', 'Jenis', 'Satuan', 'Isi', 'Sinonim impor']}
          isi={r => [r.kode, r.nama, r.jenis, r.satuan_kode, angka(r.isi_kemasan), r.sinonim.join(', ') || '—']}
          fields={[...dasar, { nama: 'jenis', label: 'Jenis' }, { nama: 'satuan_kode', label: 'Satuan', pilihan: pilihanSatuan },
            { nama: 'isi_kemasan', label: 'Isi kemasan', jenis: 'number', opsional: true }, sinonim, subkategori]} />
        <MasterTabel konteks={konteks} jalur="/satuan" judul="Satuan baku" data={satuan} kolom={['Kode', 'Satuan', 'Sinonim impor']}
          isi={r => [r.kode, r.nama, r.sinonim.join(', ') || '—']} fields={[...dasar, sinonim]} />
      </div>
    </div>
    <StatusData {...sub} />
    <PanelNorma konteks={konteks} bahan={bahan.data ?? []} kegiatan={kegiatan.data ?? []} satuan={pilihanSatuan} />
  </div>
}

function MasterTabel<T extends { id: string; nama: string }>({ konteks, jalur, judul, subjudul, data, kolom, isi, fields }: {
  konteks: Konteks; jalur: string; judul: string; subjudul?: string; data: ReturnType<typeof useData<T[]>>;
  kolom: string[]; isi: (row: T) => string[]; fields: Field[]
}) {
  const [edit, ubahEdit] = useState<T | 'baru' | null>(null)
  const simpan = useSimpan(konteks, () => { data.muatUlang(); ubahEdit(null) })
  const bolehUbah = konteks.sesi.peran === 'ADMIN'
  return <section className="kartu min-w-0">
    <div className="bar-data"><h2>{judul}</h2>{bolehUbah && <button className="tombol-data" type="button" disabled={simpan.sibuk} onClick={() => ubahEdit('baru')}>Tambah</button>}</div>
    {subjudul && <p>{subjudul}</p>}
    <StatusData {...data} /><StatusData galat={simpan.galat} />{simpan.pesan && <p role="status">{simpan.pesan}</p>}
    {data.data?.length ? <Tabel nama={judul} kolom={bolehUbah ? [...kolom, 'Aksi'] : kolom} anak={data.data.map(r =>
      <tr key={r.id}>{isi(r).map((nilai, i) => i === 0 ? <th scope="row" key={i}>{nilai}</th> : <td key={i}>{nilai}</td>)}
        {bolehUbah && <td><div className="flex gap-1">
          <button className="tombol-data" type="button" disabled={simpan.sibuk} onClick={() => ubahEdit(r)} aria-label={`Ubah ${r.nama}`}>Ubah</button>
          <button className="tombol-data" type="button" disabled={simpan.sibuk} aria-label={`Hapus ${r.nama}`}
            onClick={() => { if (window.confirm(`Hapus ${r.nama}?`)) void simpan.simpan(`${jalur}/${r.id}`, 'DELETE') }}>Hapus</button>
        </div></td>}</tr>)} /> : data.data && <p>Belum ada data.</p>}
    {edit && <Editor key={edit === 'baru' ? 'baru' : edit.id} fields={fields} awal={edit === 'baru' ? undefined : edit} sibuk={simpan.sibuk}
      batal={() => ubahEdit(null)} kirim={form => {
        const body = Object.fromEntries(fields.map(f => {
          const nilai = teks(form, f.nama)
          return [f.nama, f.nama === 'sinonim' ? nilai.split(',').map(s => s.trim()).filter(Boolean) : f.jenis === 'checkbox' ? form.has(f.nama) : nilai || null]
        }))
        void simpan.simpan(edit === 'baru' ? jalur : `${jalur}/${edit.id}`, edit === 'baru' ? 'POST' : 'PUT', body)
      }} />}
  </section>
}

function PanelNorma({ konteks, bahan, kegiatan, satuan }: { konteks: Konteks; bahan: Bahan[]; kegiatan: Kegiatan[]; satuan: [string, string][] }) {
  const refs = useData<Referensi>('/referensi/unit', konteks)
  const [pilihan, pilih] = useState('')
  const units = refs.data?.unit.filter(u => u.is_active) ?? []
  const unit = units.find(u => u.id === pilihan) ?? units[0]
  const jalur = `/tahun/${konteks.tahun}/norma`
  const norma = useData<Norma[]>(unit ? `${jalur}?unit=${encodeURIComponent(unit.id)}` : null, konteks)
  return <section className="kartu min-w-0">
    <div className="bar-data"><h2>Norma & dosis — rekomendasi pupuk</h2><label>Unit norma <select value={unit?.id ?? ''} onChange={e => pilih(e.target.value)}>
      {!unit && <option value="">Belum tersedia</option>}{units.map(u => <option key={u.id} value={u.id}>{u.code}</option>)}</select></label></div>
    <p>Dosis per blok per semester menjadi nilai default dosis baris pemupukan.</p>
    <StatusData {...refs} /><StatusData {...norma} />
    {unit && <NormaUnit key={unit.id} konteks={konteks} jalur={jalur} unit={unit.id} data={norma} bahan={bahan} kegiatan={kegiatan} satuan={satuan} />}
  </section>
}

function NormaUnit({ konteks, jalur, unit, data, bahan, kegiatan, satuan }: {
  konteks: Konteks; jalur: string; unit: string; data: ReturnType<typeof useData<Norma[]>>; bahan: Bahan[]; kegiatan: Kegiatan[]; satuan: [string, string][]
}) {
  const [edit, ubahEdit] = useState<Norma | 'baru' | null>(null)
  const [galat, aturGalat] = useState('')
  const simpan = useSimpan(konteks, () => { data.muatUlang(); ubahEdit(null) })
  const boleh = PERAN_AGRONOMI.includes(konteks.sesi.peran) && (lintasUnit(konteks.sesi.peran) || konteks.sesi.unit.includes(unit))
  type RingkasBlok = { blok: { id: string; kode_blok: string; aktif: boolean }[] }
  const blok = useData<RingkasBlok>(`/tahun/${konteks.tahun}/areal?unit=${encodeURIComponent(unit)}`, konteks)
  return <>
    <StatusData galat={galat || simpan.galat} />{simpan.pesan && <p role="status">{simpan.pesan}</p>}
    {data.data?.length ? <Tabel nama="Norma dan dosis" kolom={['Blok', 'Semester', 'Bahan/Kegiatan', 'Dosis', 'Satuan', 'Sumber', ...(boleh ? ['Aksi'] : [])]}
      anak={data.data.map(r => <tr key={r.id}><th scope="row">{r.blok_ref ? blok.data?.blok.find(b => b.id === r.blok_ref)?.kode_blok ?? r.blok_ref : 'Semua blok'}</th>
        <td>SM {r.semester}</td><td>{bahan.find(b => b.id === r.bahan_id)?.nama ?? kegiatan.find(k => k.id === r.kegiatan_id)?.nama ?? '—'}</td>
        <td>{angka(r.dosis)}</td><td>{r.satuan}</td><td>{r.sumber}</td>
        {boleh && <td><button type="button" className="tombol-data" disabled={simpan.sibuk} onClick={() => { aturGalat(''); ubahEdit(r) }}>Ubah</button></td>}</tr>)} />
      : data.data && <p>Belum ada norma.</p>}
    {boleh && <button className="tombol-data mt-3" type="button" disabled={simpan.sibuk} onClick={() => { aturGalat(''); ubahEdit('baru') }}>Tambah norma</button>}
    {edit && <><StatusData {...blok} /><Editor key={edit === 'baru' ? 'baru' : edit.id} sibuk={simpan.sibuk} batal={() => { aturGalat(''); ubahEdit(null) }}
      awal={edit === 'baru' ? undefined : edit}
      fields={[{ nama: 'blok_ref', label: 'Blok (opsional)', pilihan: (blok.data?.blok ?? []).filter(b => b.aktif).map(b => [b.id, b.kode_blok]), opsional: true },
        { nama: 'semester', label: 'Semester', pilihan: [['1', 'SM I'], ['2', 'SM II']] },
        { nama: 'bahan_id', label: 'Bahan', pilihan: daftar(bahan), opsional: true },
        { nama: 'kegiatan_id', label: 'Kegiatan', pilihan: daftar(kegiatan), opsional: true },
        { nama: 'dosis', label: 'Dosis', jenis: 'number' }, { nama: 'satuan', label: 'Satuan dosis', pilihan: satuan },
        { nama: 'sumber', label: 'Sumber', pilihan: [['PPKS', 'Rekomendasi PPKS'], ['norma', 'Norma kerja']] }]} kirim={form => {
        const bahan_id = teks(form, 'bahan_id') || null
        const kegiatan_id = teks(form, 'kegiatan_id') || null
        if (Boolean(bahan_id) === Boolean(kegiatan_id)) { aturGalat('Pilih satu bahan atau satu kegiatan.'); return }
        aturGalat('')
        void simpan.simpan(jalur, 'PUT', { ...(edit === 'baru' ? {} : { id: edit.id }), unit_ref: unit, bahan_id, kegiatan_id,
          blok_ref: teks(form, 'blok_ref') || null, semester: Number(teks(form, 'semester')), dosis: teks(form, 'dosis'),
          satuan: teks(form, 'satuan'), sumber: teks(form, 'sumber') })
      }} /></>}
  </>
}

type DaftarHarga = {
  harga: Harga[]
  riwayat: { id: string; aksi: string; pada: string; sebelum: Harga | null; sesudah: Harga | null }[]
  tarif_upah: { kode_pekerjaan: string; nama: string; satuan: string; tarif: Nilai; berlaku_mulai: string | null }[]
}

// FR-DAT-06, API-13, MCP-07
export function PanelHarga(konteks: Konteks) {
  const refs = useData<Referensi>('/referensi/unit', konteks)
  const bahan = useData<Bahan[]>('/bahan', konteks)
  const satuan = useData<Satuan[]>('/satuan', konteks)
  return <div className="tumpuk-data">
    <div className="catatan-data">Harga bahan, alat, BBM, dan jasa berlaku per kebun per tahun. Tarif upah pekerjaan dibaca dari <b>Aplikasi Panen</b> per unit dan tidak dapat diedit di RKAP.</div>
    <StatusData {...refs} /><StatusData {...bahan} /><StatusData {...satuan} />
    {refs.data && <HargaKebun konteks={konteks} refs={refs.data} bahan={bahan.data ?? []} satuan={satuan.data ?? []} />}
  </div>
}

function HargaKebun({ konteks, refs, bahan, satuan }: { konteks: Konteks; refs: Referensi; bahan: Bahan[]; satuan: Satuan[] }) {
  const [kode, aturKode] = useState('')
  const [unit, aturUnit] = useState('')
  const kebun = refs.kebun.find(k => k.code === kode) ?? refs.kebun[0]
  const [edit, ubahEdit] = useState<Harga | 'baru' | null>(null)
  const jalur = kebun ? `/tahun/${konteks.tahun}/harga?kebun=${encodeURIComponent(kebun.code)}` : null
  const data = useData<DaftarHarga>(jalur, konteks)
  const upah = useData<DaftarHarga>(jalur && unit ? `${jalur}&unit=${encodeURIComponent(unit)}` : null, konteks)
  const simpan = useSimpan(konteks, () => { data.muatUlang(); ubahEdit(null) })
  const boleh = konteks.sesi.peran === 'MANAJER_KEUANGAN'
  return <>
    <section className="kartu">
      <div className="bar-data"><h2>Daftar harga</h2><label>Kebun <select value={kebun?.code ?? ''} onChange={e => { aturKode(e.target.value); aturUnit(''); ubahEdit(null) }}>
        {!kebun && <option value="">Belum tersedia</option>}{refs.kebun.map(k => <option key={k.id} value={k.code}>{k.name} ({k.units.map(u => u.code).join(', ')})</option>)}</select></label>
        {boleh && jalur && <button className="tombol-data" type="button" disabled={simpan.sibuk} onClick={() => ubahEdit('baru')}>+ Harga</button>}</div>
      <StatusData {...data} /><StatusData galat={simpan.galat} />{simpan.pesan && <p role="status">{simpan.pesan}</p>}
      {data.data?.harga.length ? <Tabel nama="Harga satuan" kolom={['Bahan / alat / jasa', 'Satuan harga', 'Isi kemasan', kebun?.name ?? 'Harga', 'Sumber', 'Catatan', ...(boleh ? ['Aksi'] : [])]}
        anak={data.data.harga.map(h => {
          const item = bahan.find(b => b.id === h.bahan_id)
          return <tr key={h.bahan_id}><th scope="row">{item?.nama ?? h.bahan_id}</th><td>{h.satuan_kode}</td><td>{angka(item?.isi_kemasan)}</td><td>{rp(h.harga)}</td>
            <td>{h.sumber === 'impor_termahal' ? 'Harga termahal' : h.sumber}</td><td>{h.catatan || '—'}</td>
            {boleh && <td><button type="button" className="tombol-data" disabled={simpan.sibuk} onClick={() => ubahEdit(h)}>Ubah</button></td>}</tr>
        })} /> : data.data && <p>Belum ada harga untuk kebun ini.</p>}
      {edit && jalur && <Editor key={edit === 'baru' ? 'baru' : edit.bahan_id} sibuk={simpan.sibuk} awal={edit === 'baru' ? undefined : edit} batal={() => ubahEdit(null)}
        fields={[{ nama: 'bahan_id', label: 'Bahan / alat / jasa', pilihan: daftar(edit === 'baru' ? bahan : bahan.filter(b => b.id === edit.bahan_id)) },
          { nama: 'satuan_kode', label: 'Satuan harga', pilihan: satuan.map(s => [s.kode, s.nama]) },
          { nama: 'harga', label: 'Harga (Rp)', jenis: 'number' }, { nama: 'catatan', label: 'Catatan', opsional: true }]}
        kirim={form => { void simpan.simpan(jalur, 'PUT', { bahan_id: teks(form, 'bahan_id'), satuan_kode: teks(form, 'satuan_kode'), harga: teks(form, 'harga'), catatan: teks(form, 'catatan') || null }) }} />}
      {data.data?.riwayat?.length ? <details className="mt-4"><summary>Riwayat perubahan harga</summary>
        <Tabel nama="Riwayat harga" kolom={['Waktu', 'Bahan', 'Aksi', 'Sebelum', 'Sesudah']} anak={data.data.riwayat.map(h =>
          <tr key={h.id}><td>{h.pada ? new Date(h.pada).toLocaleString('id-ID') : '—'}</td>
            <td>{bahan.find(b => b.id === (h.sesudah ?? h.sebelum)?.bahan_id)?.nama ?? '—'}</td><td>{h.aksi}</td>
            <td>{h.sebelum ? rp(h.sebelum.harga) : '—'}</td><td>{h.sesudah ? rp(h.sesudah.harga) : '—'}</td></tr>)} /></details> : null}
    </section>
    <section className="kartu">
      <div className="bar-data"><h2>Upah pekerjaan — Aplikasi Panen</h2><label>Unit upah <select value={unit} onChange={e => aturUnit(e.target.value)}>
        <option value="">Pilih unit</option>{kebun?.units.filter(u => u.is_active).map(u => <option key={u.id} value={u.id}>{u.code}</option>)}</select></label></div>
      <StatusData {...upah} />
      {upah.data?.tarif_upah.length ? <Tabel nama="Tarif upah pekerjaan" kolom={['Kode', 'Pekerjaan', 'Satuan', 'Tarif', 'Berlaku mulai']}
        anak={upah.data.tarif_upah.map(t => <tr key={`${t.kode_pekerjaan}:${t.berlaku_mulai}`}><th scope="row">{t.kode_pekerjaan}</th><td>{t.nama}</td><td>{t.satuan}</td><td>{rp(t.tarif)}</td><td>{t.berlaku_mulai ?? '—'}</td></tr>)} />
        : upah.data && <p>Belum ada tarif dari Aplikasi Panen.</p>}
    </section>
  </>
}

// FR-DAT-08/09, API-15/16; S2-10: `kodeKebun` membuka layar ini pada isian harga satu kebun.
export function PanelKalender({ kodeKebun, ...konteks }: Konteks & { kodeKebun?: string }) {
  const refs = useData<Referensi>('/referensi/unit', konteks)
  const [pilihan, pilih] = useState('')
  const units = refs.data?.unit.filter(u => u.is_active) ?? []
  const unit = units.find(u => u.id === pilihan) ?? units[0]
  const jalur = `/tahun/${konteks.tahun}/asumsi`
  const data = useData<Asumsi[]>(jalur, konteks)
  const simpan = useSimpan(konteks, data.muatUlang)
  const boleh = konteks.sesi.peran === 'MANAJER_KEUANGAN'
  const kebunTbs = (refs.data?.kebun ?? []).filter(kebunPenghasilTbs)
  const asumsi = (kunci: string, kebun?: string) => data.data?.find(a => a.kunci === kunci && (!kebun || a.kebun_kode === kebun))
  const nilai = (kunci: string, kebun?: string) => asumsi(kunci, kebun)?.nilai
  return <div className="tumpuk-data">
    <StatusData {...refs} />
    <label>Unit kalender <select value={unit?.id ?? ''} onChange={e => pilih(e.target.value)}>
      {!unit && <option value="">Belum tersedia</option>}{units.map(u => <option key={u.id} value={u.id}>{u.code}</option>)}</select></label>
    <div className="grid-data">
      <KalenderKerja konteks={konteks} unit={unit} />
      <section className="kartu min-w-0"><h2>Asumsi tahunan</h2><p>Ditetapkan Manajer Keuangan.</p>
        <StatusData {...data} /><StatusData galat={simpan.galat} />{simpan.pesan && <p role="status">{simpan.pesan}</p>}
        {data.data && <>
          <h3 className="mt-3 font-semibold">Harga TBS {konteks.tahun} (Rp/kg) — satu angka per kebun</h3>
          {/* S2-15: hanya kebun yang punya unit penghasil TBS — bukan HO, ternak, atau proyek tanam ulang. */}
          {kebunTbs.length ? <Tabel nama="Asumsi harga TBS" kolom={['Kebun', 'Unit', 'Harga TBS', 'Ditetapkan']} anak={kebunTbs.map(k =>
            <tr key={k.id} className={k.code === kodeKebun ? 'baris-disorot' : undefined}>
              <th scope="row">{k.name}</th><td>{k.units.filter(u => penghasilTbs(u.code)).map(u => u.code).join(', ')}</td>
              <td><NilaiAsumsi key={`${k.code}:${data.versi}`} judul={`Harga TBS ${k.name}`} nilai={nilai('harga_tbs', k.code)}
                boleh={boleh} sibuk={simpan.sibuk} rupiah satuan="kg" fokus={k.code === kodeKebun}
                kirim={nilai => simpan.simpan(jalur, 'PUT', { kunci: 'harga_tbs', kebun_kode: k.code, nilai, satuan: 'Rp/kg' })} /></td>
              {/* S2-10: siapa dan kapan menetapkan, dari audit. */}
              <td>{jejak(asumsi('harga_tbs', k.code))}</td></tr>
          )} /> : <p>Belum ada kebun penghasil TBS dalam cakupan.</p>}
          <p className="mt-3">Upah HK dan tarif pekerjaan dibaca dari Aplikasi Panen per unit.</p>
          {/* S2-18, K-43: UMK, faktor upah mandor, dan kenaikan upah tidak lagi diisi di RKAP. */}
          <p className="catatan-data mt-2">UMK, faktor upah mandor, dan kenaikan upah <b>tidak diisi di RKAP</b>:
            dihitung di kertas kerja (Excel); yang masuk ke RKAP adalah <b>angka hasilnya</b> sebagai tarif baris rincian.</p>
        </>}
      </section>
    </div>
  </div>
}

// S2-10: jejak penetapan dari audit; kosong selama belum pernah ditetapkan.
function jejak(a?: Asumsi) {
  if (!a?.ditetapkan_oleh && !a?.ditetapkan_pada) return <span className="sub-dasbor">Belum ditetapkan</span>
  const tanggal = a.ditetapkan_pada ? new Date(a.ditetapkan_pada).toLocaleDateString('id-ID', { dateStyle: 'medium' }) : null
  return <span className="sub-dasbor">{a.ditetapkan_oleh ?? 'Manajer Keuangan'}{tanggal ? ` · ${tanggal}` : ''}</span>
}

function NilaiAsumsi({ judul, nilai, boleh, sibuk, rupiah, satuan, fokus, kirim }: { judul: string; nilai?: Nilai; boleh: boolean; sibuk: boolean; rupiah?: boolean; satuan?: string; fokus?: boolean; kirim: (nilai: string) => void }) {
  // S2-10: peran selain Manajer Keuangan hanya melihat angka dan keterangan penetapnya.
  if (!boleh) return <div><span>{judul}: </span><b>{nilai == null ? 'Belum diisi' : rupiah ? rp(nilai) : angka(nilai)}</b>
    <small className="sub-dasbor"> Ditetapkan Manajer Keuangan</small></div>
  // S2-16: isian memakai nilai tanpa nol di belakang koma; nilai Rupiah ditampilkan terformat di sebelahnya.
  return <form className="flex flex-wrap items-end gap-2" onSubmit={event => { event.preventDefault(); kirim(teks(new FormData(event.currentTarget), 'nilai')) }}>
    <label className="grid gap-1">{judul}<input aria-label={judul} name="nilai" type="number" required min="0" step="any" autoFocus={fokus} defaultValue={nilaiIsian(nilai)} placeholder="Belum diisi" /></label>
    {rupiah && nilai != null && <span className="nilai-terformat">{rp(nilai)}{satuan ? `/${satuan}` : ''}</span>}
    <button className="tombol-data" type="submit" disabled={sibuk} aria-label={`Simpan ${judul}`}>Simpan</button>
  </form>
}
