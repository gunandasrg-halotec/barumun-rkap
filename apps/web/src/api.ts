// SRS-02, API-01..03, API-06
export type Profil = {
  pengguna: { id: string; nama: string; email: string }
  peran: string
  unit: string[]
}

export type Sesi = Profil & { token: string }

export type StatusIntegrasi = {
  server: string
  terakhir_sukses_pada: string | null
  galat_terakhir: string | null
}

export class GalatApi extends Error {
  constructor(readonly status: number, pesan: string) {
    super(pesan)
  }
}

type OpsiApi = { metode?: 'POST' | 'PUT' | 'DELETE'; token?: string; data?: object; signal?: AbortSignal }
export type SumberBasi = { server: string; terakhir_sukses_pada: string }

// Jawaban tanpa amplop RKAP datang dari nginx, bukan dari API (mis. batas unggah atau API mati).
function pesanTanpaAmplop(status: number) {
  if (status === 413) return 'Berkas terlalu besar untuk diterima server. Batas unggah 10 MB.'
  if (status === 502 || status === 503 || status === 504) return 'Layanan RKAP sedang tidak dapat dihubungi. Coba lagi beberapa saat.'
  return 'Layanan RKAP tidak tersedia.'
}

export async function apiDenganMeta<T>(jalur: string, opsi: OpsiApi = {}) {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opsi.token) headers.Authorization = `Bearer ${opsi.token}`
  const multipart = opsi.data instanceof FormData
  if (opsi.data && !multipart) headers['Content-Type'] = 'application/json'

  const respons = await fetch(`/api/v1${jalur}`, {
    headers,
    method: opsi.metode,
    body: multipart ? opsi.data as FormData : opsi.data ? JSON.stringify(opsi.data) : undefined,
    cache: 'no-store',
    credentials: 'omit',
    redirect: 'error',
    signal: opsi.signal,
  })
  const isi = await respons.json().catch(() => null)
  if (!respons.ok || isi?.success !== true) {
    throw new GalatApi(respons.status, isi?.error?.message || pesanTanpaAmplop(respons.status))
  }
  return { data: isi.data as T, sumberBasi: isi.meta?.sumber_basi as SumberBasi | undefined }
}

// API-40: unduhan privat, tetap memakai token RKAP.
export async function unduhTemplat(jenis: string, token: string) {
  const respons = await fetch(`/api/v1/templat/${encodeURIComponent(jenis)}`, {
    headers: { Authorization: `Bearer ${token}` }, cache: 'no-store', credentials: 'omit', redirect: 'error',
  })
  if (!respons.ok) {
    const isi = await respons.json().catch(() => null)
    throw new GalatApi(respons.status, isi?.error?.message || 'Templat tidak dapat diunduh.')
  }
  const tautan = URL.createObjectURL(await respons.blob())
  const a = document.createElement('a')
  a.href = tautan
  a.download = `templat-rkap-${jenis}.xlsx`
  a.click()
  window.setTimeout(() => URL.revokeObjectURL(tautan), 1000)
}

export async function api<T>(jalur: string, opsi?: OpsiApi) {
  return (await apiDenganMeta<T>(jalur, opsi)).data
}
