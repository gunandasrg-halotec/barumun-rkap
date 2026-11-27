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
