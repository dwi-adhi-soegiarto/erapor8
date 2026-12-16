# Bulk Generate Nilai Sub-Mapel Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Menambahkan fitur bulk generate nilai sub-mapel untuk Wali Kelas agar seluruh mapel reguler induk yang memiliki sub-mapel dapat di-generate sekaligus dalam satu klik.

**Architecture:** Mengekstrak logika generate sub-mapel dari `DashboardController::generate_nilai()` ke helper `generateSingleSubMapelPembelajaran(Pembelajaran $pembelajaran)`, mengekspos flag `has_sub_mapel` di `wali()` / `wali_matpil()`, menambah endpoint `POST /api/dashboard/generate-nilai-sub-mapel-bulk`, dan menambah tombol terpisah `Generate Nilai Sub-Mapel` pada `CardPembelajaran.vue` dengan helper bulk bersama.

**Tech Stack:** Laravel 11 (PHPUnit, SQLite in-memory tests), Vue 3 + Vuetify (`CardPembelajaran.vue`), Vite.

---

### Task 1: Feature Tests (TDD RED) untuk `has_sub_mapel` & `generate-nilai-sub-mapel-bulk`

**Files:**
- Create: `tests/Feature/WalasBulkGenerateSubMapelTest.php`

**Step 1: Write the failing tests**
Buat `tests/Feature/WalasBulkGenerateSubMapelTest.php` yang menguji:
1. `test_walas_dashboard_marks_has_sub_mapel_only_for_regular_induk_with_sub_mapel`
2. `test_walas_bulk_generate_sub_mapel_merges_scores_and_skips_empty_sub_mapel`
3. `test_walas_bulk_generate_sub_mapel_is_idempotent_on_repeated_calls`

**Step 2: Run test to verify it fails**
Run: `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/WalasBulkGenerateSubMapelTest.php`
Expected: FAIL (missing `has_sub_mapel` key & 404 on `/api/dashboard/generate-nilai-sub-mapel-bulk`).

### Task 2: Backend Implementation (`DashboardController` & `routes/api.php`)

**Files:**
- Modify: `app/Http/Controllers/DashboardController.php`
- Modify: `routes/api.php`

**Step 1: Add `tema` count and `has_sub_mapel` in `wali_matpil()` and `wali()`**
Tambahkan `withCount(['tema as sub_mapel_count' => fn ($q) => $q->where('mata_pelajaran_id', '!=', '800001000')])` dan field `'has_sub_mapel' => (string) $item->mata_pelajaran_id !== '800001000' && is_null($item->induk_pembelajaran_id) && (int) $item->sub_mapel_count > 0`.

**Step 2: Extract `generateSingleSubMapelPembelajaran(Pembelajaran $pembelajaran)` & update `save_desk(...)`**
Pindahkan logika cabang `else` di `generate_nilai()` ke `generateSingleSubMapelPembelajaran(Pembelajaran $pembelajaran)` tanpa bergantung pada `request()->pembelajaran_id` / `request()->rombongan_belajar_id`, dengan guard aman untuk `$sub_mapel->isEmpty()` dan null-safe pada `nilai_akhir` / `nilai_akhir_induk` / `deskripsi_mapel`.

**Step 3: Add `generate_nilai_sub_mapel_bulk()` & API route**
Tambahkan method `generate_nilai_sub_mapel_bulk()` di `DashboardController.php` dan route `Route::post('/generate-nilai-sub-mapel-bulk', [DashboardController::class, 'generate_nilai_sub_mapel_bulk']);` di `routes/api.php`.

**Step 4: Run tests to verify GREEN**
Run: `php artisan test tests/Feature/WalasBulkGenerateSubMapelTest.php` and `php artisan test tests/Feature/PklPembimbingFilterTest.php`
Expected: PASS.

### Task 3: Frontend UI (`CardPembelajaran.vue`) & Build Verification

**Files:**
- Modify: `resources/js/views/dashboard/CardPembelajaran.vue`

**Step 1: Add `hasSubMapelPembelajaran`, `loadingBulkSubMapel`, shared `runBulkGenerate`, and `Generate Nilai Sub-Mapel` button**
Tambahkan tombol terpisah `<VBtn v-if="rombel && hasSubMapelPembelajaran" ...>Generate Nilai Sub-Mapel</VBtn>` di samping tombol `Generate Nilai PKL`, dengan dialog konfirmasi dan loading state `try ... finally`.

**Step 2: Build frontend & verify caches**
Run: `npm run build`
Run: `php artisan test tests/Feature/WalasBulkGenerateSubMapelTest.php tests/Feature/PklPembimbingFilterTest.php`
Run: `php artisan config:cache; php artisan route:cache`
Expected: All tests pass, Vite build exits 0, caches rebuilt cleanly.
