import {render, screen, cleanup} from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import {afterEach, expect, it, vi} from 'vitest'
import {PemetaanMekari} from './PemetaanMekari'

afterEach(() => {cleanup(); vi.unstubAllGlobals()})
it('ENT-32 mengirim rekening dan unit pilihan, bukan nama/kode dari klien', async () => {
  const fetch = vi.fn(async () => Response.json({success:true,data:{unit:[{id:'bn',code:'BN'}],
    akun:[{id:'101',kode:'4-001',nama:'Pendapatan BN'}],pemetaan:[]}}))
  vi.stubGlobal('fetch',fetch)
  render(<PemetaanMekari sesi={{token:'uji',peran:'ADMIN',pengguna:{id:'a',nama:'A',email:'a@uji.id'},unit:[]}} kedaluwarsa={vi.fn()}/>)
  await screen.findByText('BN')
  await userEvent.selectOptions(screen.getByLabelText('Unit kebun'),'bn')
  await userEvent.selectOptions(screen.getByLabelText('Akun pendapatan'),'101')
  await userEvent.click(screen.getByText('Simpan pemetaan'))
  expect(fetch).toHaveBeenCalledWith('/api/v1/mekari/pemetaan',expect.objectContaining({
    method:'PUT',body:JSON.stringify({unit_ref:'bn',akun_id:'101',jenis:'pendapatan_tbs',aktif:true})
  }))
})
