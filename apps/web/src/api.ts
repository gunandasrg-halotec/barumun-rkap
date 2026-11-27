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

export async function api<T>(jalur: string, opsi: { metode?: 'POST'; token?: string; data?: object; signal?: AbortSignal } = {}) {
  const headers: Record<string, string> = { Accept: 'application/json' }
  if (opsi.token) headers.Authorization = `Bearer ${opsi.token}`
  if (opsi.data) headers['Content-Type'] = 'application/json'

  const respons = await fetch(`/api/v1${jalur}`, {
    headers,
    method: opsi.metode,
    body: opsi.data ? JSON.stringify(opsi.data) : undefined,
    cache: 'no-store',
    credentials: 'omit',
    redirect: 'error',
    signal: opsi.signal,
  })
  const isi = await respons.json().catch(() => null)
  if (!respons.ok || isi?.success !== true) {
    throw new GalatApi(respons.status, isi?.error?.message || 'Layanan RKAP tidak tersedia.')
  }
  return isi.data as T
}
