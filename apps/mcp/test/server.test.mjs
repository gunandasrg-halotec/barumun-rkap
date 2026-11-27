import assert from 'node:assert/strict';
import { createServer } from 'node:http';
import { once } from 'node:events';
import { test } from 'node:test';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';
import { buatServer } from '../dist/server.js';

test('SRS-22: healthcheck publik, MCP antar-layanan dan isolasi tool', async (t) => {
  const backend = createServer((req, res) => {
    assert.equal(req.headers.authorization, 'Bearer internal-uji');
    assert.equal(req.method, 'GET');
    assert.ok(['/api/v1/internal/pagu?unit=KP&year=2027&month=2',
      '/api/v1/internal/target-produksi?unit=KP&year=2027',
      '/api/v1/internal/wbd?project=Sosa',
      '/api/v1/internal/versi?year=2027'].includes(req.url), req.url);
    res.setHeader('Content-Type', 'application/json');
    res.end(JSON.stringify({ success: true, data: { versi: null } }));
  });
  backend.listen(0, '127.0.0.1');
  await once(backend, 'listening');
  t.after(() => new Promise((resolve) => backend.close(resolve)));
  const server = buatServer({ pdo: 'token-uji-pdo', panen: 'token-uji-panen', pmo: 'token-uji-pmo' },
    { url: `http://127.0.0.1:${backend.address().port}`, token: 'internal-uji' });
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
    assert.deepEqual((await client.listTools()).tools.map(({ name }) => name), ['get_wbd_proyek', 'list_versions']);
    const hasil = await client.callTool({ name: 'get_wbd_proyek', arguments: { project: 'Sosa' } });
    assert.deepEqual(JSON.parse(hasil.content[0].text), { versi: null });
    const daftar = await client.callTool({ name: 'list_versions', arguments: { year: 2027 } });
    assert.deepEqual(JSON.parse(daftar.content[0].text), { versi: null });
    const terlarang = await client.callTool({ name: 'get_pagu', arguments: { unit: 'KP', year: 2027 } });
    assert.equal(terlarang.isError, true);
  } finally {
    await client.close();
  }
  for (const [peran, name, args] of [
    ['pdo', 'get_pagu', { unit: 'KP', year: 2027, month: 2 }],
    ['panen', 'get_target_produksi', { unit: 'KP', year: 2027 }],
  ]) {
    const layanan = new Client({ name: peran, version: '0.1.0' });
    try {
      await layanan.connect(new StreamableHTTPClientTransport(url, {
        requestInit: { headers: { Authorization: 'Bearer token-uji-' + peran } },
      }));
      assert.deepEqual((await layanan.listTools()).tools.map((tool) => tool.name), [name, 'list_versions']);
      const hasil = await layanan.callTool({ name, arguments: args });
      assert.deepEqual(JSON.parse(hasil.content[0].text), { versi: null });
    } finally {
      await layanan.close();
    }
  }
});
