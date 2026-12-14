import { useState } from 'react'
import { api } from './api'
import { angka, bulan, FormAnggaran, Galat, useDataAnggaran, type Angka, type Konteks } from './anggaranBersama'

type Item = { id: string; uraian: string; subkategori_ref?: string | null; subkategori_nama?: string | null; bulan: Angka[]; total: Angka }
type Grid = { unit_kode: string; pusat_biaya: { kode: string; nama: string }; pos_anggaran_kode: string | null; item: Item[]; total: Angka }
type Sub = { id: string; name: string }

// FR-RKP-15 (a)/(c), BR-HIT-08, CALC-02: pendapatan lain-lain, pendapatan ternak, dan beban bunga
// diisi sebagai nominal per bulan. Baris pendapatan tidak memakai sub-kategori PDO (CALC-08).
export function PanelNominalBulanan(k: Konteks & { pusat: string }) {
  const jalur = `/versi/${k.versi}/unit/${k.unit.id}/nominal/${k.pusat}`
  const { data, galat, muat } = useDataAnggaran<Grid>(jalur, k.token, k.kedaluwarsa)
  const { data: sub } = useDataAnggaran<Sub[]>(k.pusat === 'HBB' ? '/referensi/subkategori' : null, k.token, k.kedaluwarsa)
  const [sel, setSel] = useState<Record<string, { baris_id: string; bulan: number; nilai: number }>>({})
  const [tambah, setTambah] = useState(false)
  const bolehUbah = k.bolehUbah && k.peran === 'MANAJER_KEUANGAN'
  const pendapatan = k.pusat !== 'HBB'
  if (!data) return <section className="kartu">{galat ? <Galat pesan={galat} /> : <p role="status">Memuat nominal bulanan…</p>}</section>
  return <section className="kartu">
    <div className="bar-data">
      <div><h2>{data.pusat_biaya.nama} — {data.unit_kode}</h2>
        <p>Pos anggaran {data.pos_anggaran_kode ?? 'belum ditetapkan'} · nominal per bulan{pendapatan ? ' · tanpa sub-kategori PDO' : ''}.</p></div>
      {bolehUbah && <button className="tombol-data" type="button" onClick={() => setTambah(x => !x)}>{tambah ? 'Tutup form' : '＋ Tambah item'}</button>}
    </div>
    {tambah && <FormAnggaran judul="Tambah item" kedaluwarsa={k.kedaluwarsa} kirim={async f => {
      await api(jalur, { metode: 'PUT', token: k.token, data: { item_baru: {
        uraian: String(f.get('uraian') ?? ''),
        ...(pendapatan ? {} : { subkategori_ref: String(f.get('subkategori_ref') ?? '') || null }),
      } } })
      setTambah(false); muat()
    }}>
      <div className="bidang-data">
        <label>Uraian item<input name="uraian" required maxLength={255} /></label>
        {!pendapatan && <label>Sub-kategori PDO<select name="subkategori_ref" required>
          <option value="">Pilih sub-kategori</option>{sub?.map(s => <option key={s.id} value={s.id}>{s.name}</option>)}
        </select></label>}
      </div>
    </FormAnggaran>}
    {/* Tanpa hak ubah, jelaskan alasannya agar panel tidak tampak "tidak bekerja". */}
    {!bolehUbah && <p className="catatan-data">{!k.bolehUbah
      ? 'Versi ini tidak berstatus draf atau dikembalikan, jadi item tidak dapat ditambah atau diubah.'
      : `Item ${pendapatan ? 'pendapatan' : 'biaya'} ini ditambah dan diisi oleh Manajer Keuangan.`}</p>}
    {!data.item.length && <p>Belum ada item.</p>}
    {!!data.item.length && <div className="tabel-data"><table>
      <thead><tr><th>Uraian</th>{bulan.map(b => <th key={b}>{b}</th>)}<th>Jumlah</th>{!pendapatan && <th>Sub-kategori PDO</th>}{bolehUbah && <th>Aksi</th>}</tr></thead>
      <tbody>{data.item.map(it => <tr key={it.id}>
        <th scope="row">{it.uraian}</th>
        {bulan.map((b, i) => <td key={b} className="angka-anggaran">{bolehUbah
          ? <input className="nominal-bulan" aria-label={`${it.uraian} ${b}`} type="number" min={0} step={1}
              value={sel[`${it.id}:${i}`]?.nilai ?? Number(it.bulan[i] ?? 0)}
              onChange={e => setSel(x => ({ ...x, [`${it.id}:${i}`]: { baris_id: it.id, bulan: i + 1, nilai: Number(e.target.value) } }))} />
          : angka(it.bulan[i], true)}</td>)}
        <td className="angka-anggaran">{angka(it.total, true)}</td>
        {!pendapatan && <td>{it.subkategori_nama ?? 'Belum dipetakan'}</td>}
        {bolehUbah && <td><button className="tombol-data" type="button" onClick={async () => {
          await api(jalur, { metode: 'PUT', token: k.token, data: { hapus: [it.id] } }); muat()
        }}>Hapus</button></td>}
      </tr>)}
      <tr className="grup-anggaran"><th>Jumlah</th><td colSpan={12} /><td className="angka-anggaran">{angka(data.total, true)}</td>
        {!pendapatan && <td />}{bolehUbah && <td />}</tr>
      </tbody>
    </table></div>}
    {bolehUbah && Object.keys(sel).length > 0 && <FormAnggaran judul="Simpan nominal" kedaluwarsa={k.kedaluwarsa} kirim={async () => {
      await api(jalur, { metode: 'PUT', token: k.token, data: { sel: Object.values(sel) } }); setSel({}); muat()
    }}><p>{Object.keys(sel).length} sel berubah. Jumlah diperbarui setelah disimpan.</p></FormAnggaran>}
  </section>
}
