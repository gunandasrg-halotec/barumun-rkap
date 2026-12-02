import { readFile } from 'node:fs/promises';
import { pathToFileURL } from 'node:url';
import { Client } from '@modelcontextprotocol/sdk/client/index.js';
import { StreamableHTTPClientTransport } from '@modelcontextprotocol/sdk/client/streamableHttp.js';
import { AjvJsonSchemaValidator } from '@modelcontextprotocol/sdk/validation/ajv';

// SRS-50/SRS-21, K-20: tidak menerima nama server/tool bebas.
const ada = {
  PDO: ['list_units'],
  PANEN: ['get_production_summary', 'get_production_trend', 'get_production_vs_target', 'get_production_by_blok',
    'get_harga_tbs_trend', 'get_pemeliharaan_vs_rencana'],
  PMO: ['budget_vs_realization', 'project_dashboard'],
  MEKARI: ['sales_invoices_list', 'receive_payments_list', 'sales_by_product_get_api_v1_sales_by_products',
    'profit_loss_list', 'journal_entries_list'],
};
const baru = {
  PDO: ['list_estates', 'list_subcategories', 'budget_usage'],
  PANEN: ['list_blok', 'list_hari_libur', 'list_tarif_pekerjaan'],
  PMO: ['get_wbd'],
  MEKARI: [],
};

const objek = (v) => v !== null && typeof v === 'object' && !Array.isArray(v);

export function persiapkan(manifest, env, sebagian = false) {
  if (env.RKAP_UJI_MCP_STAGING !== 'ya') throw new Error('Uji staging memerlukan RKAP_UJI_MCP_STAGING=ya.');
  if (!Array.isArray(manifest) || manifest.length < 1 || manifest.length > 100) throw new Error('Manifest harus berisi 1-100 kasus.');
  const cakupan = new Set();
  const kasus = manifest.map((entry, i) => {
    if (!objek(entry) || !Object.hasOwn(ada, entry.server)
      || ![...ada[entry.server], ...baru[entry.server]].includes(entry.tool)
      || !objek(entry.argumen) || !objek(entry.skema)
      || !(['object', 'array'].includes(entry.skema.type))) {
      throw new Error(`Kasus ${i + 1}: server, tool domain, argumen atau skema tidak sah.`);
    }
    const { server, tool, argumen, skema } = entry;
    const nama = `${server}.${tool}`;
    cakupan.add(nama);
    let validasi;
    try {
      validasi = new AjvJsonSchemaValidator().getValidator(skema);
    } catch {
      throw new Error(`${nama}: skema JSON tidak dapat dikompilasi.`);
    }
    return { server, nama, tool, argumen, validasi };
  });
  const kurang = Object.entries(ada).flatMap(([server, tools]) => tools.map((tool) => `${server}.${tool}`))
    .filter((nama) => !cakupan.has(nama));
  if (!sebagian && kurang.length) throw new Error(`Cakupan SRS-50 belum lengkap: ${kurang.join(', ')}.`);

  const koneksi = new Map();
  for (const server of new Set(kasus.map(({ server }) => server))) {
    const token = env[`MCP_STAGING_${server}_TOKEN`];
    let url;
    try {
      url = new URL(env[`MCP_STAGING_${server}_URL`]);
    } catch {
      throw new Error(`${server}: URL staging belum sah.`);
    }
    const loopback = ['127.0.0.1', '[::1]', 'localhost'].includes(url.hostname);
    if (url.username || url.password || url.search || url.hash || (url.protocol !== 'https:' && !(url.protocol === 'http:' && loopback))
      || typeof token !== 'string' || !/^\S+$/.test(token)) {
      throw new Error(`${server}: perlu URL staging HTTPS (HTTP hanya loopback) dan Bearer token staging.`);
    }
    koneksi.set(server, { url, token });
  }

  return { kasus, koneksi, kurang };
}

function dataHasil(hasil) {
  if (hasil.structuredContent !== undefined) return hasil.structuredContent;
  if (hasil.content?.length !== 1 || hasil.content[0].type !== 'text') return undefined;
  try {
    return JSON.parse(hasil.content[0].text);
  } catch {
    return undefined;
  }
}

export async function verifikasi({ kasus, koneksi }) {
  const hasil = [];
  for (const { server, nama, tool, argumen, validasi } of kasus) {
    const { url, token } = koneksi.get(server);
    const client = new Client({ name: 'barumun-rkap-uji-kontrak', version: '0.1.0' });
    const transport = new StreamableHTTPClientTransport(url, {
      requestInit: { headers: { Authorization: 'Bearer ' + token } },
      fetch: (input, init) => fetch(input, {
        ...init,
        redirect: 'error',
        signal: AbortSignal.any([AbortSignal.timeout(8000), ...(init?.signal ? [init.signal] : [])]),
      }),
    });
    let status;
    try {
      await client.connect(transport);
      const jawaban = await client.callTool({ name: tool, arguments: argumen }, undefined, { timeout: 8000 });
      if (jawaban.isError) status = 'tool menolak panggilan';
      else status = validasi(dataHasil(jawaban)).valid ? 'lulus' : 'skema jawaban berbeda';
    } catch {
      status = 'koneksi/panggilan gagal';
    } finally {
      if (transport.sessionId) await transport.terminateSession().catch(() => {});
      await client.close().catch(() => {});
    }
    hasil.push({ nama, status });
  }
  return hasil;
}

async function main() {
  const arg = process.argv.slice(2);
  const sebagian = arg.includes('--sebagian');
  const file = arg.filter((v) => v !== '--sebagian');
  if (file.length !== 1 || file[0].startsWith('-')) throw new Error('Gunakan: npm run test:kontrak -- <manifest.json> [--sebagian]');
  let data;
  try {
    data = JSON.parse(await readFile(file[0], 'utf8'));
  } catch {
    throw new Error('Manifest JSON tidak dapat dibaca.');
  }
  const uji = persiapkan(data, process.env, sebagian);
  if (uji.kurang.length) console.log('Uji sebagian; belum mencakup: ' + uji.kurang.join(', '));
  const hasil = await verifikasi(uji);
  for (const { nama, status } of hasil) console.log(`${nama}: ${status}`);
  process.exitCode = hasil.every(({ status }) => status === 'lulus') ? 0 : 1;
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  main().catch((error) => {
    console.error(error.message);
    process.exitCode = 1;
  });
}
