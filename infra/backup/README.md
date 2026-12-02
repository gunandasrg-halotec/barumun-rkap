# Cadangan dan pemulihan PostgreSQL (SRS-36)

Runbook produksi AWS untuk PostgreSQL 15 RKAP. Docker Compose tetap untuk pengembangan.
Jangan arahkan pekerjaan cadangan dan drill ini ke database PDO atau aplikasi lain.

## Konfigurasi

1. Gunakan instance RDS PostgreSQL 15 privat dan terenkripsi dengan AWS KMS. Aktifkan automated
   backups (`BackupRetentionPeriod=7`) untuk PITR tujuh hari; simpan deletion protection.
2. Dalam AWS Backup, buat vault terenkripsi dengan akses operator terpisah. Buat satu aturan
   **harian** dengan jadwal UTC `cron(0 19 * * ? *)` (02.00 WIB) dan
   `DeleteAfterDays=30`; jangan pilih *continuous backup* pada aturan ini. Pilih hanya ARN
   instance RKAP. Atur backup window agar tidak bertabrakan dengan maintenance RDS.
3. Beri notifikasi bila pekerjaan backup gagal atau tidak ada recovery point harian selesai
   dalam 26 jam. Catat hasil drill restore, durasi, recovery point dan waktu tujuan. Jalankan
   setelah instalasi, perubahan konfigurasi, dan berkala.
4. Lindungi file impor dan aset S3 secara terpisah: bucket privat, versioning, kebijakan
   retensi, dan akses baca restore. Aplikasi menyimpan referensi objek, bukan isi file, di DB;
   pemulihan DB tidak memulihkan objek S3 atau state antrean Redis.

## Verifikasi di AWS (baca saja)

Set `RKAP_RDS_ID`, `RKAP_RDS_ARN`, `RKAP_BACKUP_PLAN_ID`, dan `AWS_REGION` sesuai staging,
lalu dari profil operator yang terotorisasi:

```sh
aws rds describe-db-instances --db-instance-identifier "$RKAP_RDS_ID" \
  --query 'DBInstances[0].{Versi:EngineVersion,Retensi:BackupRetentionPeriod,Publik:PubliclyAccessible,Enkripsi:StorageEncrypted,PITRTerakhir:LatestRestorableTime}'
aws rds describe-db-instance-automated-backups --db-instance-identifier "$RKAP_RDS_ID" \
  --query 'DBInstanceAutomatedBackups[].{Retensi:BackupRetentionPeriod,Jendela:RestoreWindow}'
aws backup get-backup-plan --backup-plan-id "$RKAP_BACKUP_PLAN_ID" \
  --query 'BackupPlan.Rules[].{Jadwal:ScheduleExpression,Retensi:Lifecycle.DeleteAfterDays,Vault:TargetBackupVaultName}'
aws backup list-recovery-points-by-resource --resource-arn "$RKAP_RDS_ARN" \
  --query 'RecoveryPoints[].{Status:Status,Dibuat:CreationDate,ARN:RecoveryPointArn}'
```

Terima jika instance privat/terenkripsi, retensi PITR tujuh hari, jendela pemulihan
bergerak maju, dan recovery point harian selesai dengan aturan retensi 30 hari.
Jendela tujuh hari baru penuh setelah layanan berjalan minimal tujuh hari.

## Drill pemulihan

- Jalankan `sh infra/backup/uji-pitr.sh` dari root repo untuk uji lokal fisik: Docker PostgreSQL
  15 tanpa port/jaringan, `pg_basebackup`, `pg_verifybackup`, dan replay WAL. Uji lulus hanya
  jika data setelah backup tetapi sebelum target ada, dan data setelah target tidak ikut.
  Uji hanya menyentuh kontainer serta volume sementara miliknya.
- Di staging, pilih recovery point AWS Backup dan pulihkan ke **instance baru** pada subnet
  privat. Uji PITR native RDS terpisah dengan target UTC di dalam jendela pemulihan; gunakan
  penanda transaksi staging sebelum/sesudah target dan pastikan hasil cocok. Jangan aktifkan
  worker/tugas terjadwal atau koneksi MCP/WhatsApp pada lingkungan drill.
- Baca hasil migrasi, hitung baris audit dan verifikasi versi berlaku/pagu dari hasil
  pemulihan. Periksa sampel referensi file impor S3. Jika valid, catat bukti dan durasi;
  hentikan sumber daya drill sesuai prosedur operasional. Pemindahan produksi butuh
  persetujuan operator, penghentian penulisan, dan verifikasi antrean sebelum dibuka kembali.
