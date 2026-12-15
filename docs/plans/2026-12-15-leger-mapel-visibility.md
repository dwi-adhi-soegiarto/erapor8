# Leger Mapel Visibility Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Ensure all valid subjects (including multiple Mapel Pilihan with different `guru_id`) appear consistently in Walas & Monitoring Leger previews and surface a clear UI warning when active subjects are skipped due to missing `kelompok_id` or `no_urut`.

**Architecture:** Extract a shared `App\Services\LegerService` used by both `WalasController::unduh_legger()` and `MonitoringController::get_legger()`, add `PesertaDidik::all_anggota_pilihan()` (`hasMany`) for multi-elective matching in `LeggerTabel.vue`, and return `mapel_terlewati` so both Leger pages display a `VAlert` warning when subjects are unmapped.

**Tech Stack:** Laravel (PHP 8), Eloquent, PHPUnit (SQLite in-memory), Vue 3 + Vuetify 3, Vite.

---

### Task 1: Add `all_anggota_pilihan` relation & `LegerService` (TDD)

**Files:**
- Create: `dataweb/app/Services/LegerService.php`
- Create: `dataweb/tests/Feature/LegerServicePreviewTest.php`
- Modify: `dataweb/app/Models/PesertaDidik.php:178-184`

**Step 1: Write the failing test**

Create `dataweb/tests/Feature/LegerServicePreviewTest.php` testing:
1. A regular rombel (`Utama`, `jenis_rombel=1`, `guru_id='wali'`) and two elective rombels (`PilihanA` with `guru_id='wali'`, `PilihanB` with `guru_id='lain'`) plus an unrelated elective rombel (`Lain`) — `LegerService::getLeggerSemester()` returns `Utama`, `PilihanA`, `PilihanB` in `pembelajaran`, excludes `Lain`, and populates `all_anggota_pilihan` with both `PilihanA` and `PilihanB` on the student.
2. An active `Pembelajaran` with `kelompok_id=null` or `no_urut=null` (and `induk_pembelajaran_id=null`) is excluded from `pembelajaran` and listed in `mapel_terlewati` with its reason, whereas a sub-mapel (`induk_pembelajaran_id='Utama'`) with `kelompok_id=null` is NOT listed in `mapel_terlewati`.

**Step 2: Run test to verify it fails**

Run: `php dataweb/artisan test dataweb/tests/Feature/LegerServicePreviewTest.php`
Expected: FAIL (`Class "App\Services\LegerService" not found`).

**Step 3: Implement `all_anggota_pilihan` and `LegerService`**

- In `dataweb/app/Models/PesertaDidik.php` right after `anggota_pilihan()`, add `all_anggota_pilihan()` returning `$this->hasMany(AnggotaRombel::class, 'peserta_didik_id', 'peserta_didik_id')->whereHas('rombongan_belajar', fn($q) => $q->where('jenis_rombel', 16))`.
- Create `dataweb/app/Services/LegerService.php` with `getLeggerSemester(?RombonganBelajar $rombel, string $sekolahId, string $semesterId, bool $pilihanOnly = false): array` returning `merdeka`, `rombel`, `data_siswa`, `pembelajaran`, `mapel_terlewati`, `is_ppa`, `is_new_ppa`.

**Step 4: Run test to verify it passes**

Run: `php dataweb/artisan test dataweb/tests/Feature/LegerServicePreviewTest.php`
Expected: PASS.

---

### Task 2: Wire `WalasController` & `MonitoringController` to `LegerService`

**Files:**
- Modify: `dataweb/app/Http/Controllers/WalasController.php:486-534`
- Modify: `dataweb/app/Http/Controllers/MonitoringController.php:255-288`
- Modify: `dataweb/tests/Feature/LegerServicePreviewTest.php`

**Step 1: Add controller-level test assertions**

Extend `LegerServicePreviewTest.php` to also verify `WalasController::unduh_legger()` and `MonitoringController::get_legger()` return `pembelajaran` including `PilihanB` (`guru_id='lain'`) and `mapel_terlewati`.

**Step 2: Update `WalasController::unduh_legger()` and `MonitoringController::get_legger()`**

Delegate both methods to `app(LegerService::class)->getLeggerSemester(...)`.

**Step 3: Run tests**

Run: `php dataweb/artisan test dataweb/tests/Feature/LegerServicePreviewTest.php dataweb/tests/Feature/LegerPilihanTest.php`
Expected: PASS.

---

### Task 3: Update `LeggerTabel.vue` and Leger Pages (`walas/unduh-legger.vue`, `monitoring/unduh-legger.vue`)

**Files:**
- Modify: `dataweb/resources/js/components/LeggerTabel.vue:36-69`
- Modify: `dataweb/resources/js/pages/walas/unduh-legger.vue`
- Modify: `dataweb/resources/js/pages/monitoring/unduh-legger.vue`

**Step 1: Update `LeggerTabel.vue`**

Add helper `cariAnggota(siswa, pembelajaran)` that returns `siswa.anggota_rombel` for `jenis_rombel == '1'`, and for non-reguler returns `siswa.all_anggota_pilihan?.find(a => a.rombongan_belajar_id === pembelajaran.rombongan_belajar_id) ?? siswa.anggota_pilihan`. Use it in `kolomNilai()` and `totalNilai()`.

**Step 2: Display `mapel_terlewati` alert in `walas/unduh-legger.vue` and `monitoring/unduh-legger.vue`**

Store `arrayData.value.mapel_terlewati = getData.mapel_terlewati ?? []` (and reset when changing filters/tabs), and render a `VAlert` (`type="warning"`, `variant="tonal"`) above `<LeggerTabel>` when `arrayData.mapel_terlewati.length > 0`.

**Step 3: Build Vite assets and run full verification**

Run:
- `npm --prefix dataweb run build`
- `php dataweb/artisan config:clear`
- `php dataweb/artisan route:clear`
- `php dataweb/artisan test`
- `php dataweb/artisan config:cache`
- `php dataweb/artisan route:cache`
Expected: Vite build succeeds cleanly and PHPUnit suite passes.
