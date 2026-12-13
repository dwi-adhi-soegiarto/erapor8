# Desain Fail-Safe & Safe-Guard e-Rapor SMK

Tanggal: 2026-12-13
Branch target: `lokal/erapor-sekolah`

## Ringkasan Tujuan

Memperkuat ketahanan sistem terhadap kehilangan data dan kesalahan operasional saat restore database, menjalankan `app:update` manual, serta memulihkan pengaturan login `belajar.id` setelah restore backup lama.

## 1. Prioritas 1: Safe Restore CLI (`app:restore`) & GUI (`backup-restore.vue`)

### Arsitektur (`App\Services\PostgresRestoreService`)
Menggantikan pemanggilan `wnx/laravel-backup-restore` di `app:restore` dan UI dengan satu service terpusat:
1. **Validasi Arsip:** Gunakan `BackupArchiveService::validateZip()` untuk memastikan arsip `.zip` valid dan memiliki file `.sql` non-kosong di `db-dumps/`.
2. **Safety Backup Pra-Restore:** Buat `safety-pre-restore-YYYY-MM-DD-HH-ii-ss.zip` sebelum menyentuh database aktif (menggunakan `backup:run --only-db --disable-notifications`, dengan fallback `DumpPostgres` jika `proc_open`/`pg_dump` gagal).
3. **Clean Schema Reset:** Putus koneksi aktif lain bila perlu, lalu `DROP SCHEMA IF EXISTS ... CASCADE` dan `CREATE SCHEMA` untuk `public`, `dapodik`, dan `ref` agar tidak ada sisa tabel/constraint yang bentrok.
4. **Strict SQL Import:** Ekstrak `.sql` ke direktori sementara dan jalankan `psql -v ON_ERROR_STOP=1` (binary `psql.exe` dideteksi otomatis dari konfigurasi PostgreSQL / `C:\eRaporSMK\database\bin\psql.exe` / `PATH`).
5. **Post-Restore Migration:** Jalankan `php artisan app:update --skip-backup` setelah import sukses.
6. **Auto-Rollback & Cleanup:**
   - Jika `psql` atau `app:update` gagal → otomatis rollback database menggunakan `safety-pre-restore-*.zip` dan kembalikan pesan error yang jelas.
   - Jika sukses → hapus `safety-pre-restore-*.zip` dan direktori ekstrak sementara.

### Endpoint & UI
- **`SettingController::proses_restore()`** (`POST /api/setting/proses-restore`):
  - Dilindungi oleh `bukanAdminBackup()` (khusus Administrator).
  - Validasi nama file lewat `berkasBackup()`.
  - `set_time_limit(0)` untuk mendukung file backup berukuran besar.
  - Memanggil `PostgresRestoreService` dan mengembalikan JSON status terstruktur (`color`, `title`, `text`).
- **`backup-restore.vue`:**
  - Menambahkan tombol **Restore** di setiap baris daftar backup dengan dialog konfirmasi peringatan sebelum eksekusi dan notifikasi hasil.
- **`app/Console/Commands/Restore.php` (`php artisan app:restore`):**
  - Menggunakan `PostgresRestoreService` yang sama.

## 2. Prioritas 2: Proteksi `app:update` Manual & Scheduler Backup Opsional

- **Pre-Update Backup di `Update.php`:**
  - Tambahkan opsi `--skip-backup` pada signature `app:update` (dipakai internal oleh `app:restore` dan `sync-upstream.ps1` jika sudah backup sebelumnya).
  - Saat `app:update` dijalankan tanpa `--skip-backup`, otomatis membuat backup DB terlebih dahulu sebelum menjalankan `migrate` dan seeder.
- **Seeder Truncate Guard Test:**
  - Feature test baru yang memindai seluruh seeder yang dipanggil di `Update.php` agar tidak ada pemanggilan `->truncate()` yang memicu `TRUNCATE ... CASCADE` di PostgreSQL.
- **Scheduler Backup Harian Opsional (`scripts/toggle-backup-schedule.ps1` & `custom-tools/`):**
  - Skrip PowerShell opsional (tidak aktif secara default) agar user bisa memilih sendiri untuk mengaktifkan (`-Enable`), menonaktifkan (`-Disable`), atau mengecek status (`-Status`) jadwal backup harian via Windows Task Scheduler (`schtasks`).

## 3. Prioritas 3: Ketahanan Konfigurasi `belajar.id`

- Memastikan `SettingController` dan `SocialAuthController` konsisten membaca fallback `.env` (`GOOGLE_OAUTH_ENABLED`, `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`) saat tabel `settings` di DB hasil restore kosong.
- Menyinkronkan/mendokumentasikan penyimpanan kredensial lokal di `.env` (yang tidak pernah masuk Git dan tidak tertimpa saat update/restore).
