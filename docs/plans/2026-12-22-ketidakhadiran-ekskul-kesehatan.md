# Ketidakhadiran Excel, Pusat Nilai Ekskul & Kesehatan Sistem Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Menambahkan tiga fitur operasional modular di e-Rapor SMK: Import/Export Excel Ketidakhadiran (`#1`), Pusat Nilai Ekskul (`#2`), dan Kesehatan & Log Sistem (`#4`).

**Architecture:** Setiap fitur dipisahkan menjadi Service + Controller + Export (bila ada) + Panel Vue reusable, dengan wrapper tipis per role (`Administrator`, `Waka`, `Wali`). Semua endpoint unduh menggunakan `signed:relative` yang terdaftar di `SignedUrlController::ALLOWED_ROUTES` dengan nama role DB asli (`admin`, `waka`, `wali`).

**Tech Stack:** Laravel 12, PostgreSQL (prod) / SQLite in-memory (PHPUnit), PhpSpreadsheet / Maatwebsite Excel, Vue 3 + Vuetify (Vuexy), Vite.

---

### Task 1: Import/Export Excel Ketidakhadiran — Backend + Signed Download + Tests

**Files:**
- Create: `app/Services/KetidakhadiranExcelService.php`
- Create: `app/Exports/KetidakhadiranExport.php`
- Create: `resources/views/laporan/ketidakhadiran_template.blade.php`
- Create: `app/Http/Controllers/KetidakhadiranExcelController.php`
- Modify: `app/Http/Controllers/SignedUrlController.php` (add `'ketidakhadiran-template' => ['admin', 'waka', 'wali']`)
- Modify: `routes/api.php` (add `/api/ketidakhadiran/{rombel,list,import}`)
- Modify: `routes/web.php` (add `/downloads/ketidakhadiran-template/{rombongan_belajar_id}/{semester_id}`)
- Test: `tests/Feature/KetidakhadiranExcelTest.php`

**Steps:**
1. Implement `KetidakhadiranExcelService` (list rombel, list siswa+absensi, validasi ketat UUID + keanggotaan aktif + rentang `0–366`, mode `preview` & commit dalam `DB::transaction`).
2. Implement `KetidakhadiranExport` + Blade view template 1 rombel per semester.
3. Implement `KetidakhadiranExcelController` dengan otorisasi peran ketat (`wali` hanya rombel sendiri).
4. Daftarkan rute API, rute web `signed:relative`, dan `SignedUrlController::ALLOWED_ROUTES`.
5. Tulis `tests/Feature/KetidakhadiranExcelTest.php` (export, preview, import valid, tolak angka invalid tanpa partial write, tolak `wali` lintas rombel `403`).
6. Run: `php artisan config:clear ; php artisan route:clear ; php artisan test --filter=KetidakhadiranExcelTest`
   Expected: PASS.
7. Commit: `feat(ketidakhadiran): tambah service, export template, dan import excel`

---

### Task 2: Import/Export Excel Ketidakhadiran — Frontend (Walas, Admin, Waka)

**Files:**
- Create: `resources/js/components/KetidakhadiranPanel.vue`
- Create: `resources/js/pages/ketidakhadiran.vue` (`Administrator`)
- Create: `resources/js/pages/monitoring/ketidakhadiran.vue` (`Waka`)
- Modify: `resources/js/pages/walas/ketidakhadiran.vue` (tambah tombol Unduh Template & Import Excel)
- Modify: `resources/js/navigation/horizontal/lihat-leger.js`
- Modify: `resources/js/navigation/vertical/lihat-leger.js`
- Modify: `resources/js/navigation/horizontal/wakakur.js`
- Modify: `resources/js/navigation/vertical/wakakur.js`

**Steps:**
1. Buat `KetidakhadiranPanel.vue` (pilih rombel, daftar absensi, edit cepat, **Unduh Template Excel** via `openSignedUrl`, dialog **Import Excel** dengan preview valid/error sebelum simpan).
2. Buat wrapper `pages/ketidakhadiran.vue` & `pages/monitoring/ketidakhadiran.vue`.
3. Tambahkan tombol **Unduh Template Excel** & dialog **Import Excel** di `pages/walas/ketidakhadiran.vue`.
4. Tambahkan menu di horizontal & vertical nav (`lihat-leger.js` & `wakakur.js`).
5. Commit: `feat(ketidakhadiran): tambah UI import/export excel untuk walas, admin, dan waka`

---

### Task 3: Pusat Nilai Ekskul — Backend + Export 2-Sheet + Tests

**Files:**
- Create: `app/Services/PusatEkskulService.php`
- Create: `app/Exports/PusatEkskulExport.php`
- Create: `resources/views/laporan/pusat_ekskul_ringkasan.blade.php`
- Create: `resources/views/laporan/pusat_ekskul_detail.blade.php`
- Create: `app/Http/Controllers/PusatEkskulController.php`
- Modify: `app/Http/Controllers/SignedUrlController.php` (add `'pusat-ekskul-excel' => ['admin', 'waka']`)
- Modify: `routes/api.php` (add `/api/pusat-ekskul` & `POST /api/pusat-ekskul/simpan`)
- Modify: `routes/web.php` (add `/downloads/pusat-ekskul/{sekolah_id}/{semester_id}`)
- Test: `tests/Feature/PusatEkskulTest.php`

**Steps:**
1. Implement `PusatEkskulService` (rekap statistik, filter `ekstrakurikuler_id`, `rombongan_belajar_id`, `status`, `q`, simpan cepat Admin-only via `NilaiEkstrakurikuler::updateOrCreate` / `delete()`).
2. Implement `PusatEkskulExport` (`WithMultipleSheets`: `Ringkasan` + `Detail Siswa`).
3. Implement `PusatEkskulController` (`index`, `simpan` Admin-only `403` untuk non-admin, `export`).
4. Daftarkan rute API, web `signed:relative`, dan `SignedUrlController::ALLOWED_ROUTES`.
5. Tulis `tests/Feature/PusatEkskulTest.php` (rekap + filter, export Excel 2 sheet, edit Admin berhasil, edit Waka ditolak `403`).
6. Run: `php artisan config:clear ; php artisan route:clear ; php artisan test --filter=PusatEkskulTest`
   Expected: PASS.
7. Commit: `feat(pusat-ekskul): tambah service, export excel 2-sheet, dan endpoint admin/waka`

---

### Task 4: Pusat Nilai Ekskul — Frontend (Admin & Waka)

**Files:**
- Create: `resources/js/components/PusatEkskulPanel.vue`
- Create: `resources/js/pages/pusat-ekskul.vue` (`Administrator`)
- Create: `resources/js/pages/monitoring/pusat-ekskul.vue` (`Waka`)
- Modify: `resources/js/navigation/horizontal/lihat-leger.js`
- Modify: `resources/js/navigation/vertical/lihat-leger.js`
- Modify: `resources/js/navigation/horizontal/wakakur.js`
- Modify: `resources/js/navigation/vertical/wakakur.js`

**Steps:**
1. Buat `PusatEkskulPanel.vue` (summary cards, filter bar, tombol **Unduh Excel**, tabel paginasi server, edit predikat/deskripsi inline + tombol **Simpan** hanya jika `isAdmin`).
2. Buat wrapper `pages/pusat-ekskul.vue` & `pages/monitoring/pusat-ekskul.vue`.
3. Tambahkan menu di horizontal & vertical nav (`lihat-leger.js` & `wakakur.js`).
4. Commit: `feat(pusat-ekskul): tambah UI monitoring dan edit cepat admin/waka`

---

### Task 5: Kesehatan & Log Sistem — Backend (Admin-Only) + Tests

**Files:**
- Create: `app/Services/SystemHealthService.php`
- Create: `app/Http/Controllers/SystemHealthController.php`
- Modify: `app/Http/Controllers/SignedUrlController.php` (add `'system-log-download' => ['admin']`)
- Modify: `routes/api.php` (add `/api/system-health` & `/api/system-health/logs`)
- Modify: `routes/web.php` (add `/downloads/system-log`)
- Test: `tests/Feature/SystemHealthTest.php`

**Steps:**
1. Implement `SystemHealthService` (read-only: info PHP/Laravel/PostgreSQL, ekstensi penting, disk free/total, backup terbaru + jadwal, ping Dapodik `SELECT 1` dalam `try/catch`, tail `laravel.log` efisien dari belakang file + parsing timestamp/level/pesan + filter).
2. Implement `SystemHealthController` (semua endpoint Admin-only, `403` untuk non-admin).
3. Daftarkan rute API, web `signed:relative`, dan `SignedUrlController::ALLOWED_ROUTES`.
4. Tulis `tests/Feature/SystemHealthTest.php` (diagnostik JSON, tail log & filter level, akses non-Admin `403`).
5. Run: `php artisan config:clear ; php artisan route:clear ; php artisan test --filter=SystemHealthTest`
   Expected: PASS.
6. Commit: `feat(system-health): tambah diagnostik server, backup, dapodik ping, dan tail log`

---

### Task 6: Kesehatan & Log Sistem — Frontend (Admin) & Verifikasi Akhir

**Files:**
- Create: `resources/js/pages/pengaturan/kesehatan-sistem.vue` (`Administrator`)
- Modify: `resources/js/navigation/horizontal/settings.js`
- Modify: `resources/js/navigation/vertical/settings.js`

**Steps:**
1. Buat `kesehatan-sistem.vue` (kartu runtime/DB/disk/backup/Dapodik, tabel ekstensi, panel log viewer dengan filter level, search box, pilihan baris, **Refresh**, dan **Unduh Log** via `openSignedUrl`).
2. Tambahkan menu di `horizontal/settings.js` & `vertical/settings.js`.
3. Run build & full verification:
   - `npm run build`
   - `php artisan config:clear ; php artisan route:clear ; php artisan test`
   - `php artisan config:cache ; php artisan route:cache`
   Expected: Build clean & seluruh test suite PASS.
4. Commit: `feat(system-health): tambah halaman diagnostik dan log viewer admin`
