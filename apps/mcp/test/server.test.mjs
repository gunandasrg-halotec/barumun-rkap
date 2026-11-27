import assert from 'node:assert/strict';
import { once } from 'node:events';
import { test } from 'node:test';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';
import { buatServer } from '../dist/server.js';

test('SRS-22: healthcheck publik, MCP antar-layanan dan belum mendaftarkan tool', async (t) => {
  const server = buatServer(['token-uji-pdo', undefined, 'token-uji-pmo']);
  server.listen(0, '127.0.0.1');
  await once(server, 'listening');
  t.after(() => new Promise((resolve) => server.close(resolve)));

  const url = new URL(`http://127.0.0.1:${server.address().port}/mcp`);
  const health = await fetch(new URL('/healthz', url));
  assert.equal(health.status, 200);
  assert.deepEqual(await health.json(), { status: 'ok' });

  const ditolak = await fetch(url, { method: 'POST' });
  assert.equal(ditolak.status, 401);
  assert.equal(ditolak.headers.get('WWW-Authenticate'), 'Bearer');

  const headers = { Authorization: 'Bearer token-uji-pmo' };
  const browser = await fetch(url, { method: 'POST', headers: { ...headers, Origin: 'http://localhost' } });
  assert.equal(browser.status, 403);

  const bukanPost = await fetch(url, { headers });
  assert.equal(bukanPost.status, 405);
  assert.equal(bukanPost.headers.get('Allow'), 'POST');

  const client = new Client({ name: 'uji-rkap', version: '0.1.0' });
  try {
    await client.connect(new StreamableHTTPClientTransport(url, { requestInit: { headers } }));
    assert.equal(client.getServerVersion()?.name, 'barumun-rkap');
    assert.deepEqual(await client.listTools(), { tools: [] });
  } finally {
    await client.close();
  }
});
