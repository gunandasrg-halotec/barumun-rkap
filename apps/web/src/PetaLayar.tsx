// SRS-04, NFR-09: peta ini mencatat cakupan mockup, bukan status implementasi.
const peta = [
  ['Dasbor', 'dasbor', 'FR-LAP-01, BR-HIT-05/06/07, BR-PND-01'],
  ['Anggaran Tahunan', 'anggaran', 'FR-LAP-08, BR-STR-01/02, BR-HIT-06/07, BR-TRK-01, BR-HO-01, K-35, K-37'],
  ['Draft RKAP', 'rkap', 'FR-RKP-01, BR-HIT-06/07, BR-PND-01, BR-HO-01, FR-RKP-10/11, FR-VAL-01, BR-APR-01, K-14, K-17'],
  ['Anggaran per Unit/Kebun (Level 1)', 'unit', 'FR-RKP-02/05/06/12, BR-HIT-03/05, BR-FAS-01'],
  ['Rincian (Level 2, drawer)', 'unit', 'FR-RKP-03/04, BR-HIT-01/02, BR-HRG-01/02, BR-FAS-01'],
  ['Produksi & Pendapatan', 'produksi', 'FR-RKP-08/09, BR-PRD-01/02, BR-PND-01'],
  ['Anggaran & Realisasi per Bulan', 'bulanan', 'FR-LAP-07, FR-LAP-03, FR-PDO-02, BR-PND-01/02, BR-FAS-01, BR-HO-01, K-20, K-23, IS-11, IS-12'],
  ['Impor Excel', 'impor', 'FR-IMP-01…07, BR-HRG-02/03, K-06, K-11'],
  ['Persetujuan', 'persetujuan', 'FR-APR-01…04, BR-APR-01…05, BR-REV-01/02, K-15'],
  ['Serapan vs PDO', 'serapan', 'FR-PDO-02, FR-LAP-02, BR-PGU-01…03, FR-PDO-05'],
  ['Pemetaan Sub-kategori PDO', 'pemetaan', 'FR-PDO-06, BR-PGU-05, BR-REV-01/02, K-39'],
  ['Form PDO + Pagu (di PDO)', 'pdo', 'FR-PDO-03/04/05, BR-PGU-01…04, NFR-06'],
  ['Gaji & Biaya Umum', 'umum/KP', 'FR-RKP-11, BR-HIT-08, BR-FAS-01, FR-IMP-01, K-26, IS-14'],
  ['Proyek Tanam Ulang (WBD)', 'unit/RPL-27', 'FR-RKP-10, FR-RKP-14, K-24, IS-10, IS-12'],
  ['Blok & Areal Statemen', 'areal', 'FR-DAT-02/03, K-09'],
  ['Harga Satuan', 'harga', 'FR-DAT-06, BR-HRG-01/02, K-07/08'],
  ['Kegiatan, Bahan & Satuan', 'kegiatan', 'FR-DAT-04/05/07, BR-HRG-03/04'],
  ['Kalender Kerja & Asumsi Data Keuangan', 'kalender', 'FR-DAT-08/09, BR-PRD-02, BR-PND-01, NFR-11'],
]

const diLuarMockup = [
  'FR-LAP-05 (rekap konsolidasi)',
  'FR-LAP-06 (perbandingan tahun lalu)',
  'FR-RKP-07 (layar RKB per blok × bulan)',
  'FR-RKP-13 (komentar per baris)',
  'FR-VAL-02 (peringatan kewajaran — hanya ambang di Asumsi)',
]

export function PanelPetaLayar({ tahun }: { tahun: string }) {
  return <div className="grid gap-4">
    <section className="kartu" aria-labelledby="judul-peta">
      <h2 id="judul-peta">Layar dan kode PRD yang diwujudkan</h2>
      <p className="text-xs">Acuan: product/PRD_Barumun_RKAP_v1.0.md</p>
      <div className="tabel-data">
        <table aria-labelledby="judul-peta">
          <thead><tr><th scope="col">Layar</th><th scope="col">Kode PRD</th></tr></thead>
          <tbody>{peta.map(([nama, rute, kode]) => <tr key={nama}>
            <th scope="row"><a className="hover:underline" href={`#/${rute}`}>{rute === 'rkap' ? `Draft RKAP ${tahun}` : nama}</a></th>
            <td><code>{kode}</code></td>
          </tr>)}</tbody>
        </table>
      </div>
    </section>
    <section className="kartu" aria-labelledby="judul-di-luar-mockup">
      <h2 id="judul-di-luar-mockup">Belum ada di mockup ini</h2>
      <p className="text-xs">Dicatat agar tidak hilang saat penyusunan SRS</p>
      <ul className="mt-3 list-disc pl-5">
        {diLuarMockup.map(item => <li key={item}>{item}</li>)}
      </ul>
    </section>
  </div>
}
