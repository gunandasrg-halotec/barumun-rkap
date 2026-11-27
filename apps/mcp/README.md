# apps/mcp — MCP server `barumun-rkap` (TypeScript)

Belum di-scaffold. Spesifikasi: SRS RKAP §6.2 (SRS-22..24, tool RKT-01..04). Pola sama dengan
`barumun-pdo/apps/mcp`: hanya baca, memanggil `apps/api` (endpoint `/api/v1/internal/*`) dengan akun layanan,
mode Streamable HTTP + Bearer token per klien, `/healthz`.
