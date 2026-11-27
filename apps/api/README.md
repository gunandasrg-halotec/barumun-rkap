# apps/api — Backend RKAP (Laravel 13 / PHP 8.4)

Belum di-scaffold. Isi folder ini mengikuti `DOCS/specs/SRS_Barumun_RKAP_v1.0.md`:
§2 (arsitektur, SRS-01..08), §3 (entitas ENT-01..34), §4 (mesin hitung CALC-01..09), §5 (API-01..65),
§6.1 (klien MCP, SRS-20/21), §7 (persetujuan), §8 (impor), §9 (laporan), §11 (JOB), §12 (ERR).

Pola kode sama dengan PDO: Controller tipis → Service → Model, Form Request, `AuditLog::append()`,
respons `{success, data, message}`. Panduan langkah pengembangan: `DOCS/guides/Prompt_Codex_Pengembangan_RKAP.md`.
