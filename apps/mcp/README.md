# MCP `barumun-rkap`

Fondasi Fase 0 (SRS-01, SRS-22): Node.js 22+, TypeScript, Streamable HTTP stateless.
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

Belum ada tool domain atau akses ke API RKAP; RKT-01..04, endpoint internal,
dan reverse proxy TLS dikerjakan sebelum penggunaan lintas aplikasi.
