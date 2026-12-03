import {useState} from 'react'
import {api} from './api'
import {FormAnggaran} from './anggaranBersama'

// API-20, FR-RKP-01: pilihan header hanya tahun yang sudah ada; tahun baru lewat form.
export function BukaTahun({daftar,token,kedaluwarsa,dibuka}:{daftar:{tahun:number}[];token:string;kedaluwarsa:()=>void;dibuka:(tahun:string)=>void}) {
  const [tahun,aturTahun]=useState('')
  const sebelumnya=Number(tahun)-1
  return <details className="kartu" open={daftar.length === 0}>
    <summary>Buka tahun anggaran baru</summary>
    <FormAnggaran judul="Buka tahun anggaran" kedaluwarsa={kedaluwarsa} kirim={async f=>{
      const y=Number(tahun)
      if(daftar.some(t=>t.tahun===y)) throw new Error('Tahun anggaran sudah dibuka.')
      await api('/tahun',{metode:'POST',token,data:{tahun:y,...(f.has('salin')?{salin_dari:sebelumnya}:{})}})
      dibuka(tahun); aturTahun('')
    }}>
      <label>Tahun baru<input name="tahun" type="number" required min={1900} max={9999} value={tahun} onChange={e=>aturTahun(e.target.value)}/></label>
      {daftar.some(t=>t.tahun===sebelumnya) && <label key={sebelumnya}><input type="checkbox" name="salin"/> Salin dari {sebelumnya}</label>}
    </FormAnggaran>
  </details>
}
