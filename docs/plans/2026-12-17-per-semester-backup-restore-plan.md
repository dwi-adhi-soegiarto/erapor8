# Per-Semester Backup & Restore Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Mendukung backup dan restore per-semester (baik restore selektif dari full backup `.zip` maupun export/restore paket `.zip` khusus per-semester) secara atomik dan kompatibel penuh di Windows & Linux.

**Architecture:** `BackupArchiveService` mengenali dua format arsip (`full_sql` dan `semester_bundle`). `SemesterGraphService` mengelola pemetaan relasi FK lintas ~40 tabel transaksi, 12 tabel akar `semester_id` (termasuk `settings` ber-`semester_id`), dan tabel master (`insertOrIgnore`). `SemesterBackupService` mengekspor paket `.zip` JSON murni PHP, `TempDatabaseInspector` memuat `full_sql` ke DB temporary PostgreSQL secara cross-platform, dan `PostgresRestoreService::restoreSemesters()` mengeksekusi restore secara atomik dalam 1 transaksi DB setelah safety backup.

**Tech Stack:** Laravel 11 (PHP 8.2+), PostgreSQL / SQLite (testing), ZipArchive, Symfony Process, Vue 3 + Vuetify (`backup-restore.vue`), PHPUnit.

---

### Task 1: `BackupArchiveService` Archive Type Inspection (`full_sql` vs `semester_bundle`)

**Files:**
- Modify: `C:\eRaporSMK\dataweb\app\Services\BackupArchiveService.php:1-61`
- Test: `C:\eRaporSMK\dataweb\tests\Unit\BackupArchiveServiceTest.php`

**Step 1: Write the failing test**

Tambahkan test di `tests/Unit/BackupArchiveServiceTest.php` untuk memverifikasi `inspectZip()` mengenali:
1. `full_sql` (ada `db-dumps/*.sql` non-empty).
2. `semester_bundle` (ada `manifest.json` dengan `format === 'semester-bundle-v1'` dan folder `data/`).
3. Arsip tidak valid ditolak dengan `valid === false` dan `type === null`.

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/BackupArchiveServiceTest.php`
Expected: FAIL (`Call to undefined method App\Services\BackupArchiveService::inspectZip()`).

**Step 3: Implement `inspectZip()` in `BackupArchiveService.php`**

- Tambahkan `public function inspectZip(string $zipPath): array` yang mengembalikan:
  `['valid' => bool, 'type' => 'full_sql'|'semester_bundle'|null, 'message' => string, 'sql_entry' => ?string, 'manifest' => ?array]`.
- Pertahankan `validateZip(string $zipPath): array` agar memanggil `inspectZip($zipPath)` sehingga seluruh pemanggil lama tetap kompatibel (menerima baik `full_sql` maupun `semester_bundle` saat upload!).

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/BackupArchiveServiceTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Services/BackupArchiveService.php tests/Unit/BackupArchiveServiceTest.php
git commit -m "feat(backup): support inspecting full_sql and semester_bundle archives"
```

---

### Task 2: `SemesterGraphService` Relational Map, Extractor & Atomic Applier

**Files:**
- Create: `C:\eRaporSMK\dataweb\app\Services\SemesterGraphService.php`
- Test: `C:\eRaporSMK\dataweb\tests\Unit\SemesterGraphServiceTest.php`

**Step 1: Write the failing test**

Buat `tests/Unit/SemesterGraphServiceTest.php` menggunakan SQLite in-memory dengan skema representatif 2 semester (`20252` dan `20261`):
- Tabel akar: `rombongan_belajar`, `pembelajaran`, `anggota_rombel`, `ekstrakurikuler`, `praktik_kerja_lapangan`, `rencana_ukk`, `kasek`, `settings` (campuran `semester_id` spesifik dan `NULL`), `status_penilaian`.
- Tabel turunan: `nilai_akhir`, `deskripsi_mata_pelajaran`, `catatan_wali`, `absensi`, `pd_pkl`, `nilai_pkl`, `nilai_ukk`, `nilai_ekstrakurikuler`.
- Tabel master: `sekolah`, `guru`, `peserta_didik`, `users`, `dudi`, `tujuan_pembelajaran`.
- Verifikasi:
  1. `extractBundleData($conn, ['20252'])` hanya mengambil transaksi `20252` dan master yang direferensikan `20252`.
  2. `applySemesterRestore($conn, ['20252'], $bundle)` menghapus & memulihkan `20252`, mempertahankan `20261`, tidak menimpa `users` & `settings` global (`semester_id IS NULL`), dan menyisipkan master yang hilang.

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/SemesterGraphServiceTest.php`
Expected: FAIL (`Class "App\Services\SemesterGraphService" not found`).

**Step 3: Implement `SemesterGraphService.php`**

- Gunakan `Schema::connection(...)` / `hasTable()` check agar aman terhadap variasi tabel di PostgreSQL vs SQLite test.
- Tangani perbedaan nama schema PostgreSQL (`dapodik.matev_rapor` vs SQLite `matev_rapor` bila tidak memakai schema prefix di test) melalui helper resolusi nama tabel.
- Pastikan urutan penghapusan (*child-first*) dan penyisipan (*parent-first*) mematuhi seluruh FK PostgreSQL yang sudah diaudit.
- Chunk insert/delete (mis. 500 baris per batch) agar aman terhadap batas parameter PDO (65535 di PostgreSQL / 999 di SQLite).

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/SemesterGraphServiceTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Services/SemesterGraphService.php tests/Unit/SemesterGraphServiceTest.php
git commit -m "feat(backup): add SemesterGraphService for relational per-semester extract and restore"
```

---

### Task 3: `SemesterBackupService` (Pure PHP `.zip` Bundle Exporter)

**Files:**
- Create: `C:\eRaporSMK\dataweb\app\Services\SemesterBackupService.php`
- Test: `C:\eRaporSMK\dataweb\tests\Feature\SemesterBackupRestoreTest.php`

**Step 1: Write the failing test**

Buat `tests/Feature/SemesterBackupRestoreTest.php`:
- Test `SemesterBackupService::exportSemestersToZip(['20252'], $outputDir)` menghasilkan `.zip` yang valid menurut `BackupArchiveService::inspectZip()` dengan `type === 'semester_bundle'`, berisi `manifest.json` dan payload JSON tabel terkait.

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/SemesterBackupRestoreTest.php`
Expected: FAIL (`Class "App\Services\SemesterBackupService" not found`).

**Step 3: Implement `SemesterBackupService.php`**

- Gunakan `SemesterGraphService::listAvailableSemesters()` dan `extractBundleData()`.
- Tulis `manifest.json` (memakai `getAppVersion()` untuk `app_version`, `format => 'semester-bundle-v1'`, `semesters`, `summary`, `created_at`) dan `data/master/*.json`, `data/semester/*.json` dengan forward slash `/` ke dalam `ZipArchive`.

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/SemesterBackupRestoreTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Services/SemesterBackupService.php tests/Feature/SemesterBackupRestoreTest.php
git commit -m "feat(backup): add pure-PHP SemesterBackupService for per-semester zip export"
```

---

### Task 4: `TempDatabaseInspector` (Cross-Platform PostgreSQL Temp DB)

**Files:**
- Create: `C:\eRaporSMK\dataweb\app\Services\TempDatabaseInspector.php`
- Modify: `C:\eRaporSMK\dataweb\app\Services\PostgresRestoreService.php:50-73` (perluas deteksi `psql` Linux & Windows)
- Test: `C:\eRaporSMK\dataweb\tests\Unit\TempDatabaseInspectorTest.php`

**Step 1: Write the failing test**

Buat `tests/Unit/TempDatabaseInspectorTest.php`:
- Verifikasi pembentukan nama DB temporary (`erapor_tmp_...` hanya huruf kecil/angka/underscore), SQL `CREATE DATABASE` & `DROP DATABASE IF EXISTS`, serta deteksi binary `psql` untuk Windows dan Linux (`/usr/bin/psql`, `/usr/local/bin/psql`, `psql`).

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/TempDatabaseInspectorTest.php`
Expected: FAIL.

**Step 3: Implement `TempDatabaseInspector.php` & cross-platform `findPsqlBinary()`**

- Ekstrak `.sql` dari `full_sql` `.zip` ke temp dir, buat DB `erapor_tmp_<random>`, jalankan `psql` ke DB tersebut dengan `PGPASSWORD` di env, panggil callback `$callback(ConnectionInterface)`, lalu selalu `DB::purge()` + `DROP DATABASE IF EXISTS` + hapus temp dir di `finally`.

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Unit/TempDatabaseInspectorTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Services/TempDatabaseInspector.php app/Services/PostgresRestoreService.php tests/Unit/TempDatabaseInspectorTest.php
git commit -m "feat(backup): add cross-platform TempDatabaseInspector for full_sql archives"
```

---

### Task 6: `PostgresRestoreService::inspectArchive()` & `restoreSemesters()`

**Files:**
- Modify: `C:\eRaporSMK\dataweb\app\Services\PostgresRestoreService.php`
- Modify: `C:\eRaporSMK\dataweb\tests\Feature\SemesterBackupRestoreTest.php`

**Step 1: Write the failing test**

Tambahkan test di `tests/Feature/SemesterBackupRestoreTest.php`:
1. Export semester `20252` ke `.zip`, hapus/ubah data `20252` dan hapus 1 master `peserta_didik` yang hanya dipakai di `20252`, jalankan `restoreSemesters($zipPath, ['20252'])`:
   - `20252` pulih 100%,
   - `20261` utuh,
   - `settings` global & `users` aktif tidak berubah,
   - master yang hilang otomatis dilengkapi.
2. Simulasi error di tengah restore → verifikasi transaksi rollback atomik.

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/SemesterBackupRestoreTest.php`
Expected: FAIL.

**Step 3: Implement `inspectArchive()` & `restoreSemesters()`**

- `inspectArchive(string $zipPath): array` mendukung `semester_bundle` (baca `manifest.json`) dan `full_sql` (via `TempDatabaseInspector`).
- `restoreSemesters(string $zipPath, array $semesterIds, ?callable $log = null): array` membuat safety backup (jika bukan SQLite unit test), memuat data sumber, dan menjalankan `DB::transaction()` memanggil `SemesterGraphService::applySemesterRestore()`.

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/SemesterBackupRestoreTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add app/Services/PostgresRestoreService.php tests/Feature/SemesterBackupRestoreTest.php
git commit -m "feat(backup): implement atomic selective per-semester restore"
```

---

### Task 7: API Endpoints (`SettingController` & `routes/api.php`)

**Files:**
- Modify: `C:\eRaporSMK\dataweb\routes\api.php:85-92`
- Modify: `C:\eRaporSMK\dataweb\app\Http\Controllers\SettingController.php:48-76,1028-1136`
- Modify: `C:\eRaporSMK\dataweb\tests\Feature\BackupRestoreEndpointTest.php`

**Step 1: Write the failing test**

Tambahkan test di `tests/Feature/BackupRestoreEndpointTest.php`:
- Non-admin ditolak (403) pada `POST /api/setting/inspect-backup`.
- Admin dapat memanggil `GET /api/setting?data=backup` dan menerima `type` per file + daftar `semesters`.
- Admin dapat memanggil `POST /api/setting/proses-backup` dengan `mode=semester` & `semester_ids`.
- Admin dapat memanggil `POST /api/setting/inspect-backup` & `POST /api/setting/proses-restore` dengan `mode=semester`.

**Step 2: Run test to verify it fails**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/BackupRestoreEndpointTest.php`
Expected: FAIL.

**Step 3: Implement endpoints in `SettingController.php` & `routes/api.php`**

- Daftarkan `Route::post('/inspect-backup', [SettingController::class, 'inspect_backup']);`.
- Perbarui `index()` (`data == 'backup'`), `proses_backup()`, dan `proses_restore()`.

**Step 4: Run test to verify it passes**

Run: `Set-Location C:\eRaporSMK\dataweb; C:\eRaporSMK\php\php.exe artisan test tests/Feature/BackupRestoreEndpointTest.php`
Expected: PASS.

**Step 5: Commit**

```bash
git add routes/api.php app/Http/Controllers/SettingController.php tests/Feature/BackupRestoreEndpointTest.php
git commit -m "feat(backup): expose per-semester backup, inspect, and restore endpoints"
```

---

### Task 8: UI `backup-restore.vue`, Vite Build & Full Verification

**Files:**
- Modify: `C:\eRaporSMK\dataweb\resources\js\pages\pengaturan\backup-restore.vue`

**Step 1: Update `backup-restore.vue`**

- Tambahkan tombol & dialog **Backup Per Semester** (checkbox/multi-select `semester_id`).
- Tampilkan chip/badge tipe arsip (`Full DB` vs `Per Semester`) pada tabel daftar backup.
- Perbarui alur tombol **Restore**: panggil `POST /setting/inspect-backup`, tampilkan daftar semester yang tersedia di dalam `.zip`, dan izinkan memilih *Restore Seluruh Database* (bila `full_sql`) atau *Restore Semester Terpilih*.

**Step 2: Build Vite assets & verify PHPUnit + caches**

- `npm --prefix C:\eRaporSMK\dataweb run build`
- `C:\eRaporSMK\php\php.exe artisan config:clear; C:\eRaporSMK\php\php.exe artisan route:clear`
- `C:\eRaporSMK\php\php.exe artisan test`
- `C:\eRaporSMK\php\php.exe artisan config:cache; C:\eRaporSMK\php\php.exe artisan route:cache`

**Step 3: Commit**

```bash
git add resources/js/pages/pengaturan/backup-restore.vue public/build
git commit -m "feat(ui): add per-semester backup and selective restore controls"
```
