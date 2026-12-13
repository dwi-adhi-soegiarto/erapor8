# Fail-Safe & Safe-Guard Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Mengamankan proses restore database (CLI `app:restore` & GUI `backup-restore.vue`) agar bebas dari *silent partial failure*, memproteksi `php artisan app:update` dari `TRUNCATE ... CASCADE` dan kehilangan data, menyediakan scheduler backup harian opsional, serta memastikan konfigurasi `belajar.id` tahan terhadap restore database lama.

**Architecture:**
- **`App\Services\PostgresRestoreService`**: Satu service terpusat yang memvalidasi `.zip` (`BackupArchiveService`), membuat *safety backup* pra-restore, mereset schema `public`, `dapodik`, `ref`, menjalankan `psql -v ON_ERROR_STOP=1`, menjalankan `app:update --skip-backup`, dan melakukan **auto-rollback** dari *safety backup* jika gagal.
- **CLI & GUI**: `app/Console/Commands/Restore.php` (`php artisan app:restore`) dan `SettingController::proses_restore()` (`POST /api/setting/proses-restore`) sama-sama memanggil `PostgresRestoreService`. Halaman `backup-restore.vue` mendapat tombol **Restore** dengan dialog konfirmasi.
- **`Update.php` & Seeder Guard**: `app:update` mendapat opsi `--skip-backup` dan otomatis membuat backup DB pra-update saat dijalankan tanpa `--skip-backup`. Feature test memastikan tidak ada seeder di `Update.php` yang memakai `->truncate()`.
- **Optional Scheduler & `.env` Fallback**: Skrip `scripts/toggle-backup-schedule.ps1` (dideploy ke `custom-tools/`) untuk mengaktifkan/menonaktifkan Task Scheduler harian secara opsional; `SettingController` & `SocialAuthController` konsisten membaca fallback `.env` untuk `GOOGLE_*`.

**Tech Stack:** Laravel 11/12 (PHP 8.2+), PostgreSQL (`psql.exe`), Vue 3 + Vuetify (`backup-restore.vue`), PHPUnit, Windows PowerShell 5.1 (`schtasks.exe`).

---

### Task 1: `PostgresRestoreService` + Unit/Feature Tests

**Files:**
- Create: `app/Services/PostgresRestoreService.php`
- Test: `tests/Feature/PostgresRestoreServiceTest.php`

**Step 1: Write the failing test**
Buat `tests/Feature/PostgresRestoreServiceTest.php` yang menguji:
- `findPsqlBinary()` menemukan `psql` atau mengembalikan path valid bila tersedia.
- `restoreFromZip()` menolak ZIP yang tidak valid (`BackupArchiveService::validateZip()` gagal) dan tidak menyentuh DB.
- `buildDropAndRecreateSchemasSql()` menghasilkan SQL `DROP SCHEMA IF EXISTS "public" CASCADE; DROP SCHEMA IF EXISTS "dapodik" CASCADE; DROP SCHEMA IF EXISTS "ref" CASCADE; CREATE SCHEMA "public"; CREATE SCHEMA "dapodik"; CREATE SCHEMA "ref";`.
- `buildPsqlArguments()` menyertakan `-v ON_ERROR_STOP=1` dan `-f <sqlPath>`.

**Step 2: Run test to verify it fails**
Run: `C:\eRaporSMK\php\php.exe artisan test tests/Feature/PostgresRestoreServiceTest.php`
Expected: FAIL because `App\Services\PostgresRestoreService` does not exist.

**Step 3: Write `app/Services/PostgresRestoreService.php`**
Implementasikan `PostgresRestoreService` dengan:
- Dependency `BackupArchiveService`.
- `restoreFromZip(string $zipPath, ?callable $log = null, bool $runUpdate = true): array{success: bool, message: string, rolled_back: bool, safety_backup: ?string}`
- Langkah:
  1. Validasi ZIP via `BackupArchiveService::validateZip($zipPath)`.
  2. Buat *safety backup* `safety-pre-restore-YYYY-MM-DD-HH-ii-ss.zip` di folder backup aplikasi (coba `Artisan::call('backup:run', ...)` lalu fallback `DumpPostgres::backupZip()` jika gagal).
  3. Ekstrak file `.sql` dari `db-dumps/` ke folder temporary unik di `storage/app/backup-temp/`.
  4. Putus koneksi DB lain pada database target (kecuali `pg_backend_pid()`), lalu reset schema `public`, `dapodik`, `ref` menggunakan `psql -v ON_ERROR_STOP=1`.
  5. Jalankan `psql -v ON_ERROR_STOP=1 -f <extracted.sql>` dengan `PGPASSWORD` di environment proses (tidak lewat argumen CLI).
  6. Jika sukses dan `$runUpdate === true`, jalankan `Artisan::call('app:update', ['--skip-backup' => true])` (throw jika exit code !== 0).
  7. Jika langkah 4/5/6 gagal → lakukan auto-rollback dari `$safetyPath` (jika tersedia), simpan `$safetyPath` bila perlu, bersihkan temp dir, dan kembalikan `['success' => false, ...]`.
  8. Jika sukses → hapus `$safetyPath` & temp dir, kembalikan `['success' => true, ...]`.

**Step 4: Run test to verify it passes**
Run: `C:\eRaporSMK\php\php.exe artisan test tests/Feature/PostgresRestoreServiceTest.php`
Expected: PASS.

**Step 5: Commit**
```bash
git add app/Services/PostgresRestoreService.php tests/Feature/PostgresRestoreServiceTest.php
git commit -m "feat(restore): add PostgresRestoreService with strict ON_ERROR_STOP and auto-rollback"
```

---

### Task 2: Hubungkan `app:restore` & `SettingController::proses_restore()` + `backup-restore.vue`

**Files:**
- Modify: `app/Console/Commands/Restore.php`
- Modify: `app/Http/Controllers/SettingController.php:1086-1092`
- Modify: `routes/api.php:84-87`
- Modify: `resources/js/pages/pengaturan/backup-restore.vue`
- Test: `tests/Feature/BackupRestoreEndpointTest.php`

**Step 1: Write the failing test**
Buat `tests/Feature/BackupRestoreEndpointTest.php` yang menguji:
- Route `POST /api/setting/proses-restore` membutuhkan autentikasi & role `admin` (non-admin ditolak 403).
- File yang tidak valid / path traversal ditolak (404/422).
- `app:restore` mendelegasikan proses ke `PostgresRestoreService`.

**Step 2: Run test to verify it fails**
Run: `C:\eRaporSMK\php\php.exe artisan test tests/Feature/BackupRestoreEndpointTest.php`
Expected: FAIL because route `/api/setting/proses-restore` does not exist.

**Step 3: Update `Restore.php`, `SettingController.php`, `routes/api.php`, dan `backup-restore.vue`**
- `Restore.php`: panggil `PostgresRestoreService::restoreFromZip($targetZip, fn ($msg) => $this->info($msg), true)`.
- `routes/api.php`: tambahkan `Route::post('/proses-restore', [SettingController::class, 'proses_restore']);` di dalam grup `/setting`.
- `SettingController::proses_restore(Request $request, PostgresRestoreService $restoreService)`:
  - Cek `$this->bukanAdminBackup()`.
  - Validasi `zip_file` lewat `$this->berkasBackup($request->zip_file)`.
  - `set_time_limit(0);`
  - Jalankan `$restoreService->restoreFromZip(Storage::disk('local')->path($path), null, true)`.
  - Kembalikan JSON `{ color, title, text, success }`.
- `backup-restore.vue`:
  - Tambah tombol **Restore** (warna `warning`, ikon `tabler-restore`) pada setiap baris tabel daftar backup.
  - Tambah dialog konfirmasi khusus Restore (memperingatkan bahwa database saat ini akan diganti & *safety backup* dibuat otomatis) dan tampilkan hasil restore (`VAlert` / dialog notif).
  - Jalankan `npm run build`.

**Step 4: Run test & build to verify**
Run:
- `C:\eRaporSMK\php\php.exe -l app/Console/Commands/Restore.php`
- `C:\eRaporSMK\php\php.exe -l app/Http/Controllers/SettingController.php`
- `C:\eRaporSMK\php\php.exe artisan test tests/Feature/BackupRestoreEndpointTest.php`
- `npm run build`
Expected: All PASS.

**Step 5: Commit**
```bash
git add app/Console/Commands/Restore.php app/Http/Controllers/SettingController.php routes/api.php resources/js/pages/pengaturan/backup-restore.vue public/build tests/Feature/BackupRestoreEndpointTest.php
git commit -m "feat(restore): wire PostgresRestoreService to app:restore and GUI backup-restore"
```

---

### Task 3: Pre-Update Backup di `Update.php` + Seeder Truncate Guard Test

**Files:**
- Modify: `app/Console/Commands/Update.php:24-40`
- Modify: `tests/Feature/UpdatePekerjaanSeederSafetyTest.php` (atau tambah test baru `tests/Feature/UpdateCommandSafeguardTest.php`)

**Step 1: Write the failing test**
Buat `tests/Feature/UpdateCommandSafeguardTest.php` yang memverifikasi:
- Signature `app:update` menerima opsi `--skip-backup`.
- Semua seeder yang direferensikan oleh `Update.php` (`db:seed --class=...`) tidak mengandung `->truncate(` atau `TRUNCATE ` (mencegah `TRUNCATE ... CASCADE` di PostgreSQL).

**Step 2: Run test to verify it fails**
Run: `C:\eRaporSMK\php\php.exe artisan test tests/Feature/UpdateCommandSafeguardTest.php`
Expected: FAIL because `--skip-backup` is not defined on `Update`.

**Step 3: Update `app/Console/Commands/Update.php`**
- Ubah `$signature = 'app:update {--skip-backup : Lewati backup database pra-update}';`.
- Di awal `handle()`, jika `!$this->option('skip-backup')`, buat backup database pra-update (`backup:run --only-db --disable-notifications`, fallback `DumpPostgres::backupZip()` jika `backup:run` gagal).

**Step 4: Run test to verify it passes**
Run:
- `C:\eRaporSMK\php\php.exe -l app/Console/Commands/Update.php`
- `C:\eRaporSMK\php\php.exe artisan test tests/Feature/UpdateCommandSafeguardTest.php tests/Feature/UpdatePekerjaanSeederSafetyTest.php`
Expected: PASS.

**Step 5: Commit**
```bash
git add app/Console/Commands/Update.php tests/Feature/UpdateCommandSafeguardTest.php
git commit -m "feat(update): add pre-update DB backup and seeder truncate guard"
```

---

### Task 4: Optional Backup Scheduler Script + Konsistensi Fallback `.env` `belajar.id`

**Files:**
- Create: `scripts/toggle-backup-schedule.ps1`
- Create: `scripts/tests/Test-ToggleBackupSchedule.ps1`
- Modify: `scripts/install-tools.ps1` (ikut menyalin `toggle-backup-schedule.ps1` ke `C:\eRaporSMK\custom-tools\`)
- Modify: `app/Http/Controllers/SettingController.php:135-139` (pastikan `google_oauth_enabled` memakai `config('services.google...')` / `env` secara konsisten + dokumentasi `.env` fallback)
- Test: `tests/Feature/GoogleOAuthFallbackTest.php`

**Step 1: Write failing tests**
- `tests/Feature/GoogleOAuthFallbackTest.php`: memverifikasi `SocialAuthController::getClientId()`, `getClientSecret()`, dan `isEnabled()` jatuh kembali ke `.env` (`config('services.google...')` / `GOOGLE_OAUTH_ENABLED`) saat tabel `settings` tidak memiliki key `google_*`.
- `scripts/tests/Test-ToggleBackupSchedule.ps1`: memverifikasi syntax AST `toggle-backup-schedule.ps1` serta mode `-WhatIf` / `-Status` tanpa mengubah Task Scheduler asli saat pengujian.

**Step 2: Run tests to verify they fail**
Expected: FAIL before script/test creation.

**Step 3: Implement `scripts/toggle-backup-schedule.ps1`, update `install-tools.ps1`, dan verifikasi `SettingController.php`**
- `toggle-backup-schedule.ps1` mendukung `-Enable` (default jam `22:00` atau `-Time`), `-Disable`, dan `-Status`, menggunakan `schtasks.exe` untuk task bernama `eRaporSMK-DailyBackup` yang menjalankan `C:\eRaporSMK\php\php.exe C:\eRaporSMK\dataweb\artisan backup:run --only-db --disable-notifications`.
- Deploy ke `C:\eRaporSMK\custom-tools\` lewat `install-tools.ps1`.

**Step 4: Run all tests & verification**
Run:
- `C:\eRaporSMK\php\php.exe artisan test tests/Feature/PostgresRestoreServiceTest.php tests/Feature/BackupRestoreEndpointTest.php tests/Feature/UpdateCommandSafeguardTest.php tests/Feature/UpdatePekerjaanSeederSafetyTest.php tests/Feature/GoogleOAuthFallbackTest.php tests/Feature/VersionCommandGuardTest.php`
- `powershell -NoProfile -ExecutionPolicy Bypass -File scripts/tests/Test-ToggleBackupSchedule.ps1`
Expected: All PASS.

**Step 5: Commit & Push**
```bash
git add scripts/toggle-backup-schedule.ps1 scripts/tests/Test-ToggleBackupSchedule.ps1 scripts/install-tools.ps1 tests/Feature/GoogleOAuthFallbackTest.php
git commit -m "feat(safeguard): add optional daily backup scheduler and Google OAuth fallback tests"
git push fork_pribadi lokal/erapor-sekolah
```
