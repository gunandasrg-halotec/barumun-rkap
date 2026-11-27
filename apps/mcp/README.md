# MCP `barumun-rkap`

SRS-22, RKT-01..04: Node.js 22+, TypeScript, Streamable HTTP stateless.
`GET /healthz` untuk cek proses; `POST /mcp` memerlukan Bearer token dan tanpa header `Origin`.

```sh
cd apps/mcp
npm ci
npm run lint
npm test
cp .env.example .env
npm start
curl http://127.0.0.1:3001/healthz
```

Server hanya mendengarkan di loopback. Agar klien dapat mengakses MCP, isi token acak
dan berbeda per aplikasi (`MCP_AUTH_TOKEN_PDO`, `MCP_AUTH_TOKEN_PANEN`, `MCP_AUTH_TOKEN_PMO`)
di `.env`. Klien tanpa token yang terdaftar ditolak. Jangan simpan token di Git.

Isi `RKAP_API_URL` dengan alamat API dan `RKAP_INTERNAL_TOKEN` dengan token yang sama
di kedua layanan, terpisah dari token klien MCP. Sebelum deploy, arahkan hanya
`/mcp` dan bila perlu `/healthz` melalui reverse proxy TLS; jangan publikasikan
`/api/v1/internal/*` dari proxy web.

Token PDO membuka `get_pagu`, token Panen `get_target_produksi`, dan token PMO
`get_wbd_proyek`. Ketiganya membuka `list_versions` (hanya versi yang pernah
berlaku). Pagu dan target produksi selalu memakai versi berlaku.

## Uji kontrak staging (SRS-50)

Jalankan `npm run test:kontrak -- /path/kontrak-staging.json` hanya setelah
tim pemilik menyetujui endpoint, argumen, dan skema respons. Atur
`RKAP_UJI_MCP_STAGING=ya`, serta `MCP_STAGING_<SERVER>_URL` dan
`MCP_STAGING_<SERVER>_TOKEN` dari environment untuk setiap server yang diuji
(`PDO`, `PANEN`, `PMO`, `MEKARI`). Gunakan akun baca dan data uji staging,
bukan produksi. HTTP hanya diizinkan untuk stub loopback.

Manifest berupa daftar kasus; `skema` memvalidasi JSON mentah dari
`structuredContent` atau satu blok teks JSON, termasuk amplop jika ada.
Contoh minimum untuk PDO yang mengirim array langsung:

```json
[{
  "server": "PDO",
  "tool": "list_units",
  "argumen": {},
  "skema": {
    "type": "array",
    "minItems": 1,
    "items": {
      "type": "object",
      "required": ["id", "code", "name", "is_active"],
      "properties": {
        "id": { "type": "string", "format": "uuid" },
        "code": { "type": "string", "minLength": 1 },
        "name": { "type": "string", "minLength": 1 },
        "is_active": { "type": "boolean" }
      }
    }
  }
}]
```

Gunakan `--sebagian` untuk uji terarah seperti contoh itu; keluaran
menyebut tool yang belum tercakup. Tanpa opsi tersebut, cakupan semua tool
SRS-21 berstatus *ada* wajib; tool *baru* hanya ditambahkan setelah sepakat
dengan pemilik. Skrip keluar dengan kode nonnol jika koneksi, panggilan,
atau skema gagal; token, argumen, dan isi jawaban tidak dicetak.
