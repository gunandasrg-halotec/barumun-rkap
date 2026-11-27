import { createHash, timingSafeEqual } from 'node:crypto';
import { createServer, type ServerResponse } from 'node:http';
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js';

function ringkasToken(token: string) {
  return createHash('sha256').update(token).digest();
}

function galat(res: ServerResponse, status: number, code: number, message: string) {
  res.writeHead(status, { 'Content-Type': 'application/json' });
  res.end(JSON.stringify({ jsonrpc: '2.0', error: { code, message }, id: null }));
}

// SRS-01, SRS-22: fondasi transport; RKT-01..04 di Fase 5.
export function buatServer(tokenKlien: (string | undefined)[]) {
  const tokenTerdaftar = tokenKlien
    .filter((token): token is string => Boolean(token?.trim()))
    .map(ringkasToken);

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
    if (!token || !tokenTerdaftar.some((terdaftar) => timingSafeEqual(ringkasToken(token), terdaftar))) {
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
