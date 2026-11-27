import assert from 'node:assert/strict';
import { once } from 'node:events';
import { createServer } from 'node:http';
import { test } from 'node:test';
import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/streamableHttp.js';
import { persiapkan, verifikasi } from '../scripts/kontrak.mjs';

const data = [{
  server: 'PDO', tool: 'list_units', argumen: {},
  skema: { type: 'array', minItems: 1, items: {
    type: 'object', required: ['id'], properties: { id: { type: 'string', format: 'uuid' } },
  } },
}];

const env = {
  RKAP_UJI_MCP_STAGING: 'ya', MCP_STAGING_PDO_URL: 'http://127.0.0.1:3001/mcp',
  MCP_STAGING_PDO_TOKEN: 'token-kontrak-uji',
};

test('SRS-50: menolak non-opt-in, tool di luar daftar, cakupan kurang, dan HTTP non-loopback', () => {
  assert.throws(() => persiapkan(data, {}), /memerlukan RKAP_UJI_MCP_STAGING/);
  assert.throws(() => persiapkan(data, env), /Cakupan SRS-50 belum lengkap/);
  assert.throws(() => persiapkan([{ ...data[0], tool: 'query' }], env, true), /tool domain/);
  assert.throws(() => persiapkan(data, { ...env, MCP_STAGING_PDO_URL: 'http://example.test/mcp' }, true), /URL staging HTTPS/);
});

test('SRS-50: memanggil domain tool dan membedakan respons sah dari skema berbeda', async (t) => {
  let dipanggil = 0;
  const stub = createServer(async (req, res) => {
    if (req.headers.authorization !== 'Bearer token-kontrak-uji') {
      res.writeHead(401).end();
      return;
    }
    const mcp = new McpServer({ name: 'pdo-stub', version: '1.0.0' });
    mcp.registerTool('list_units', {}, () => {
      dipanggil++;
      const contoh = dipanggil === 1 ? '00000000-0000-4000-8000-000000000001' : 123;
      return { content: [{ type: 'text', text: JSON.stringify([{ id: contoh }]) }] };
    });
    const transport = new StreamableHTTPServerTransport({ sessionIdGenerator: undefined, enableJsonResponse: true });
    res.once('close', () => { void mcp.close(); });
    await mcp.connect(transport);
    await transport.handleRequest(req, res);
  });
  stub.listen(0, '127.0.0.1');
  await once(stub, 'listening');
  t.after(() => new Promise((resolve) => stub.close(resolve)));
  const uji = persiapkan([...data, ...data], { ...env, MCP_STAGING_PDO_URL: `http://127.0.0.1:${stub.address().port}/mcp` }, true);
  assert.deepEqual(await verifikasi(uji), [
    { nama: 'PDO.list_units', status: 'lulus' },
    { nama: 'PDO.list_units', status: 'skema jawaban berbeda' },
  ]);
});
