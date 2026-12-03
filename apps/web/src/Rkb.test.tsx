import {cleanup,render,screen} from '@testing-library/react'
import {afterEach,expect,it,vi} from 'vitest'
import {PanelRkb} from './ModulAnggaran'

afterEach(()=>{cleanup(); vi.unstubAllGlobals()})
it('FR-RKP-07: tampilkan realisasi Panen sesuai periode rencana, bukan proyeksi bulanan',async()=>{
  vi.stubGlobal('fetch',vi.fn(async(url:string)=>Response.json({success:true,data:url.endsWith('/rkb') ? {
    baris:[],realisasi:[{rkp_id:'R1',pekerjaan:'Pupuk',blok:'II A',periode:'2026-04-01 s/d 2026-05-25',target:25,realisasi:24,satuan:'ha',pct_tercapai:96,hk_realisasi:11}]
  }:[]})))
  render(<PanelRkb tahun="2026" versi="v1" unit={{id:'u1',unit_kode:'KP',kebun_kode:'KP',jenis:'kebun',status_siap:'draf'}} peran="ADMIN" bolehUbah={false} token="uji" kedaluwarsa={vi.fn()} />)
  expect(await screen.findByRole('columnheader',{name:'Realisasi'})).toBeTruthy()
  expect(screen.getByText('24 ha')).toBeTruthy()
  expect(screen.getByText('2026-04-01 s/d 2026-05-25')).toBeTruthy()
})
