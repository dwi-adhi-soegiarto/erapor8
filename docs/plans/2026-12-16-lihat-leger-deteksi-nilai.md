# Deteksi Nilai Continuous, Nilai Kosong & KKM Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Add automatic semester-over-semester trend detection (up/down/same), missing-score detection, and configurable Global/Per-Mapel KKM threshold detection exclusively in Admin → Lihat Leger.

**Architecture:** `LegerViewController` batch-loads immediately preceding semester `NilaiAkhir` rows per student (respecting `jenis_rombel = 16` Mapel Pilihan separation) and attaches trend metadata to both `semester` and `akhir` payloads. `lihat-leger.vue` persists Global/Per-Mapel KKM settings in `localStorage` (with Per-Mapel falling back to Global), computes live summary counts, filters flagged rows, and renders clear visual badges without modifying Walas/Wakakur components.

**Tech Stack:** Laravel 11 (PHP), Eloquent, Vue 3 `<script setup>`, Vuetify 3, PHPUnit, Vite.

---

### Task 1: Backend Tests & Trend Logic in `LegerViewController`

**Files:**
- Modify: `c:\eRaporSMK\dataweb\tests\Feature\AdminLihatLegerTest.php`
- Modify: `c:\eRaporSMK\dataweb\app\Http\Controllers\LegerViewController.php`

**Step 1:** Add feature tests in `AdminLihatLegerTest.php` covering:
- `semester` breakdown & fork returning `trend = 'down'`, `prev_nilai = 70`, `delta = -10` when semester 2 score drops from 70 to 60, `trend = 'up'` when score rises, `trend = 'same'` when equal, and `nilai = null` preserved for missing scores.
- Mapel Pilihan (`jenis_rombel = 16`) comparing against previous semester's same normalized Mapel Pilihan name rather than colliding with parent `mata_pelajaran_id` (`Informatika`).
- `akhir` breakdown detecting `has_drop = true` and `down_transitions` across sequential semesters.

**Step 2:** Clear Laravel config/route cache (`php artisan config:clear; php artisan route:clear`) and run `php artisan test tests/Feature/AdminLihatLegerTest.php` to verify new tests fail before implementation.

**Step 3:** Implement `buildPreviousSemesterMap()`, `resolveMapelKey()`, and trend enrichment in `LegerViewController.php`.

**Step 4:** Re-run `php artisan test tests/Feature/AdminLihatLegerTest.php` and verify all tests pass.

---

### Task 2: Frontend KKM Settings, Summary, Filters & Badges in `lihat-leger.vue`

**Files:**
- Modify: `c:\eRaporSMK\dataweb\resources\js\pages\admin\lihat-leger.vue`

**Step 1:** Add `localStorage`-backed KKM state (`mode: 'global' | 'per_mapel'`, `globalKkm: 75`, `perMapelKkm: {}`), `getEffectiveKkm(mapelKey)` with fallback to `globalKkm`, and `VBtn` toggle group (no `VBtnToggle` per AGENTS.md Rule 7).

**Step 2:** Add live summary counts (`turun`, `kosong`, `bawahKkm`), quick filter chips/buttons, visual badges in Opsi 2 (`mapel_breakdown`), and a collapsible/clear flagged-findings panel in Opsi 1 (`fork`) so both Opsi 1 and Opsi 2 surface all 3 detections clearly.

**Step 3:** Run `npm run build` in `c:\eRaporSMK\dataweb` and verify exit code 0.

---

### Task 3: Full Verification & Cache Restoration

**Step 1:** Run `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/AdminLihatLegerTest.php tests/Unit/LegerAkhirServiceTest.php`.
**Step 2:** Restore production caches (`php artisan config:cache; php artisan route:cache`).
