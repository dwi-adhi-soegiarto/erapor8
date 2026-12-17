# Ringkasan Kesehatan Nilai per Mata Pelajaran & Pencarian Siswa Implementation Plan

> **For Antigravity:** Implement task-by-task following TDD and verification-before-completion.

**Goal:** Add a third view-only tab **Ringkasan per Mapel** (aggregated across classes with expandable rombel + teacher breakdown and deep-link to Detail Breakdown) and add a **Cari Siswa (Nama / NISN)** search filter in **Detail per Rombel** inside `admin/lihat-leger`.

**Architecture:** Extract a shared private batch-collection helper `collectSummaryMetrics()` in `LegerViewController` so `summary()` (per rombel) and `mapelSummary()` (per mapel) share identical Kurmer/K13/PPA scoring, Mapel Pilihan (`jenis_rombel = 16`) separation, PKL-semester fallback, and KKM logic. Add `POST /api/admin/lihat-leger/mapel-summary` in `routes/api.php`, update `resources/js/pages/admin/lihat-leger.vue` with the 3-tab switcher, expandable mapel table, deep-link into Breakdown, and student search input.

**Tech Stack:** Laravel 11 (PHP 8.2), PostgreSQL, PHPUnit, Vue 3 + Vuetify 3 (`<VBtn>`, `<VTable>`, `<AppTextField>`), Vite.

---

### Task 1: Add Feature Tests for `POST /api/admin/lihat-leger/mapel-summary`

**Files:**
- Modify: `c:\eRaporSMK\dataweb\tests\Feature\AdminLihatLegerTest.php`

**Step 1: Write failing feature tests**
Add:
1. `test_non_admin_cannot_access_lihat_leger_mapel_summary`: asserts 403 for non-admin user on `POST /api/admin/lihat-leger/mapel-summary`.
2. `test_mapel_summary_aggregates_across_rombels_separates_pilihan_and_includes_teacher_breakdown`:
   - Seeds 2 reguler rombels (Tingkat 10 & 11) sharing the same regular `mata_pelajaran_id` with different `guru` / `guru_pengajar`, plus 1 Mapel Pilihan (`jenis_rombel = 16`) sharing the same `mata_pelajaran_id` under a distinct `nama_mata_pelajaran`.
   - Verifies:
     - Regular mapel aggregates `total_rombel = 2`, `total_siswa`, `missing_count`, `drop_count`, `below_kkm_count` across both rombels and lists 2 entries in `rombels` with `guru_nama`.
     - Mapel Pilihan stays separated as its own `mapel_key` (`pilihan:...`) and `is_pilihan = true`.
     - Filtering by `tingkat = 10` restricts aggregation to Tingkat 10 only.

**Step 2: Run test to verify it fails**
Run: `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/AdminLihatLegerTest.php --filter=mapel_summary`
Expected: FAIL (404 Not Found on `/api/admin/lihat-leger/mapel-summary`).

---

### Task 2: Implement Backend Shared Helper, `mapelSummary()`, & Route

**Files:**
- Modify: `c:\eRaporSMK\dataweb\routes\api.php:211-216`
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\LegerViewController.php`

**Step 1: Add route**
In `routes/api.php` inside `Route::prefix('admin/lihat-leger')`:
```php
Route::post('/mapel-summary', [\App\Http\Controllers\LegerViewController::class, 'mapelSummary']);
```

**Step 2: Extract shared helper & implement `mapelSummary()` in `LegerViewController.php`**
- Validate inputs with a shared helper `validateSummaryRequest(Request $request): array`.
- Extract `collectSummaryDataset(array $validated): array` to load `rombels`, `anggotaByRombel`, `pilihanByPd`, `pembelajaranByRombel` (including `guru:guru_id,nama` and `guru_pengajar:guru_id,nama` on `Pembelajaran`), `nilaiByPbAr`, and `prevScoresByPd`, plus a score-evaluation helper `evaluateStudentScore(...)`.
- Keep `summary()` returning the exact same `{ totals, items }` per-rombel contract.
- Implement `mapelSummary()` grouping regular mapels by `reguler:<mata_pelajaran_id>` and elective mapels (`jenis_rombel = 16`) by `pilihan:<normalized_nama_mata_pelajaran>`, accumulating per-mapel & per-rombel-in-mapel counts, sorting by `issue_total` desc then `nama_mata_pelajaran` asc.

**Step 3: Lint & run tests**
Run:
- `php -l app/Http/Controllers/LegerViewController.php`
- `php artisan test tests/Feature/AdminLihatLegerTest.php tests/Unit/LegerAkhirServiceTest.php`
Expected: No syntax errors; all tests PASS.

---

### Task 3: Update Frontend `admin/lihat-leger.vue`

**Files:**
- Modify: `c:\eRaporSMK\dataweb\resources\js\pages\admin\lihat-leger.vue`

**Step 1: Add state & API integration for `Ringkasan per Mapel`**
- Extend `viewTab` (`'detail' | 'summary' | 'mapel_summary'`), `loading.mapelSummary`, `mapelSummaryFilter` (`tingkat`, `status`, `search`), `mapelSummaryData` (`totals`, `items`), and `expandedMapelKeys` (to toggle expandable rombel + teacher breakdown rows).
- Implement `fetchMapelSummary()`, `filteredMapelSummaryItems`, `toggleMapelExpand(mapelKey)`, and `openMapelRombelDetail(mapelItem, rombelItem)` which switches to `viewTab = 'detail'`, sets `tingkat`, `jenis = 'semester'`, `mode = 'breakdown'`, loads `fetchRombel()` + `fetchLeger()`, and opens `expandedBreakdown` on the matching `mapel_key`.
- Bind `expandedBreakdown` (`v-model="expandedBreakdown"`) on Breakdown `<VExpansionPanels>` so deep-linking opens the exact mapel panel automatically.
- Update the debounced `kkmConfig` watch so changing KKM on `mapel_summary` also refreshes `fetchMapelSummary()`.

**Step 2: Add `Cari Siswa (Nama / NISN)` in `Detail per Rombel`**
- Add `studentSearch` ref (`''`) and helper `matchesStudentSearch(siswa)`.
- Apply `matchesStudentSearch` inside `enrichedBreakdown` and `filteredForkFindings` without modifying `LeggerKurmerTable`, `LeggerK13Table`, or `LeggerAkhirTable`.
- Add `<AppTextField v-model="studentSearch" ... />` in the *Detail per Rombel* quick-filter bar.

**Step 3: Build Vite assets & verify**
Run: `npm run build`
Expected: Exit code 0, clean Vite build.

---

### Task 4: Final Full Verification & Cache Restore

**Step 1: Run full relevant test suite**
Run: `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/AdminLihatLegerTest.php tests/Unit/LegerAkhirServiceTest.php`
Expected: All tests PASS, 0 failures.

**Step 2: Restore Laravel caches**
Run: `php artisan config:cache; php artisan route:cache`
Expected: Both cached cleanly.
