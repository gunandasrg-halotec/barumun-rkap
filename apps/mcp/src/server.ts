import { createHash, timingSafeEqual } from 'node:crypto';
import { createServer, type ServerResponse } from 'node:http';
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { daftarTool, type ApiRkap, type KlienRkap } from './tools.js';
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js';

function ringkasToken(token: string) {
  return createHash('sha256').update(token).digest();
}

function galat(res: ServerResponse, status: number, code: number, message: string) {
  res.writeHead(status, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ jsonrpc: '2.0', error: { code, message }, id: null }));
}

// SRS-22: token klien berbeda agar hanya tool domain untuk klien tersebut yang terlihat.
export function buatServer(tokenKlien: Partial<Record<KlienRkap, string | undefined>>, api: ApiRkap) {
  const entri = Object.entries(tokenKlien) as [KlienRkap, string | undefined][];
  const aktif = entri.filter((entry): entry is [KlienRkap, string] => Boolean(entry[1]?.trim()));
  if (new Set(aktif.map(([, token]) => token)).size !== aktif.length) throw new Error('Token klien MCP harus berbeda.');
  if (!api.token.trim() || aktif.some(([, token]) => token === api.token)) throw new Error('Token internal RKAP wajib dan harus terpisah.');
  const tokenTerdaftar = aktif.map(([peran, token]) => ({ peran, hash: ringkasToken(token) }));

  return createServer(async (req, res) => {
    if (req.method === 'GET' && req.url === '/healthz') {
      res.writeHead(200, { 'Content-Type': 'application/json' }).end(JSON.stringify({ status: 'ok' }));
      return;
    }

    if (req.url !== '/mcp') {
      galat(res, 404, -32000, 'Endpoint tidak ditemukan.');
      return;
    }

    // Endpoint khusus layanan; permintaan dengan Origin tidak diizinkan.
    if (req.headers.origin !== undefined) {
      galat(res, 403, -32000, 'Origin tidak diizinkan.');
      return;
    }

    const token = /^Bearer (\S+)$/i.exec(req.headers.authorization ?? '')?.[1];
    const klien = token ? tokenTerdaftar.find(({ hash }) => timingSafeEqual(ringkasToken(token), hash)) : undefined;
    if (!klien) {
      res.setHeader('WWW-Authenticate', 'Bearer');
      galat(res, 401, -32000, 'Token layanan tidak sah.');
      return;
    }

    if (req.method !== 'POST') {
      // shortcut: tidak ada sesi/SSE mandiri; tinjau ulang jika tool perlu notifikasi server.
      res.setHeader('Allow', 'POST');
      galat(res, 405, -32000, 'Metode tidak didukung.');
      return;
    }

    const server = new McpServer({ name: 'barumun-rkap', version: '0.1.0' }, { capabilities: { tools: {} } });
    daftarTool(server, klien.peran, api);
    const transport = new StreamableHTTPServerTransport({
      sessionIdGenerator: undefined,
      enableJsonResponse: true,
    });
    res.once('close', () => { void server.close(); });

    try {
      await server.connect(transport);
      await transport.handleRequest(req, res);
    } catch {
      if (!res.headersSent) galat(res, 500, -32603, 'Galat internal MCP.');
      else res.destroy();
    }
  });
}
