import type { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { z } from 'zod';

export type KlienRkap = 'pdo' | 'panen' | 'pmo';
export type ApiRkap = { url: string; token: string };

const year = z.number().int().min(1900).max(9999);
const unit = z.string().trim().min(1).max(64);

// RKT-01..04. Tool hanya membaca endpoint domain dengan URL tetap dan akun layanan.
export function daftarTool(server: McpServer, klien: KlienRkap, api: ApiRkap) {
  async function baca(path: string, input: Record<string, string | number | string[] | undefined>) {
    try {
      const url = new URL('/api/v1/internal/' + path, api.url);
      for (const [key, value] of Object.entries(input)) {
        if (Array.isArray(value)) {
          for (const item of value) url.searchParams.append(key + '[]', item);
        } else if (value !== undefined) {
          url.searchParams.set(key, String(value));
        }
      }
      const res = await fetch(url, {
        headers: { Authorization: 'Bearer ' + api.token, Accept: 'application/json' },
        redirect: 'error',
        signal: AbortSignal.timeout(4000),
      });
      if (!res.ok) {
        const pesan = res.status === 404 ? 'Data RKAP tidak ditemukan.'
          : res.status === 422 ? 'Parameter atau identitas data RKAP tidak valid.'
          : 'Layanan RKAP tidak tersedia.';
        return { isError: true, content: [{ type: 'text' as const, text: pesan }] };
      }
      const data = await res.json() as { success?: boolean; data?: unknown };
      if (data.success !== true || data.data === undefined) throw new Error();
      return { content: [{ type: 'text' as const, text: JSON.stringify(data.data) }] };
    } catch {
      return { isError: true, content: [{ type: 'text' as const, text: 'Layanan RKAP tidak tersedia.' }] };
    }
  }

  if (klien === 'pdo') {
    server.registerTool('get_pagu', {
      description: 'Baca pagu bulanan dan kumulatif unit dari RKAP Berlaku.',
      inputSchema: { unit, year, month: z.number().int().min(1).max(12).optional(),
        subcategories: z.array(z.uuid()).max(300).optional() },
    }, (input) => baca('pagu', input));
  }

  if (klien === 'panen') {
    server.registerTool('get_target_produksi', {
      description: 'Baca target produksi TBS unit dari RKAP Berlaku.',
      inputSchema: { unit, year },
    }, (input) => baca('target-produksi', input));
  }

  if (klien === 'pmo') {
    server.registerTool('get_wbd_proyek', {
      description: 'Baca WBD proyek yang sudah disahkan. Tanpa versi, pakai RKAP Berlaku.',
      inputSchema: { project: z.string().trim().min(1).max(255), version: z.string().trim().min(1).max(64).optional() },
    }, (input) => baca('wbd', input));
  }

  server.registerTool('list_versions', {
    description: 'Daftar versi yang disahkan dan riwayat versi berlaku dalam satu tahun.',
    inputSchema: { year },
  }, (input) => baca('versi', input));
}
