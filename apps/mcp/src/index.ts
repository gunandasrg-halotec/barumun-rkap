import { buatServer } from './server.js';

// SRS-01, SRS-22: dengarkan di loopback; TLS di reverse proxy.
const port = Number(process.env.MCP_PORT ?? 3001);
if (!Number.isInteger(port) || port < 1 || port > 65535) {
  throw new Error('MCP_PORT harus berupa nomor port yang sah.');
}

buatServer({
  pdo: process.env.MCP_AUTH_TOKEN_PDO,
  panen: process.env.MCP_AUTH_TOKEN_PANEN,
  pmo: process.env.MCP_AUTH_TOKEN_PMO,
}, {
  url: process.env.RKAP_API_URL ?? 'http://127.0.0.1:8000',
  token: process.env.RKAP_INTERNAL_TOKEN ?? '',
}).listen(port, '127.0.0.1', () => {
  console.log(`barumun-rkap mendengarkan pada 127.0.0.1:${port}`);
});
