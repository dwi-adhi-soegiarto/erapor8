# Admin Lihat Leger (Read-Only) Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Add a strictly read-only "Lihat Leger" menu and page for Admin supporting both final-grade (Kelas Akhir) and non-final-grade (Kelas 10–11) classes, with two view modes (1: existing fork format, 2: breakdown per mapel) and clear fail-safe/catch-error notifications.

**Architecture:** A dedicated `LegerViewController` under `auth:sanctum` (enforcing `admin` role) reuses `LegerService::getLeggerSemester()` and `LegerAkhirService::getLeggerAkhir()`, validates inputs strictly, and wraps execution in `try/catch` returning structured JSON errors. On the frontend, `pages/admin/lihat-leger.vue` renders a view-only UI (zero print/download/mutation actions) with `try/catch/finally` around every `$api` call and a central `VAlert` error banner.

**Tech Stack:** Laravel 11, PHPUnit, Vue 3 (`<script setup>`), Vuetify/Vuexy (`VCard`, `VAlert`, `VBtn`, `VTable`, `AppSelect`).

---

### Task 1: Backend `LegerViewController` & Routes (TDD)

**Files:**
- Create: `app/Http/Controllers/LegerViewController.php`
- Modify: `routes/api.php:205-208`
- Test: `tests/Feature/AdminLihatLegerTest.php`

**Step 1: Write the failing test**
Create `tests/Feature/AdminLihatLegerTest.php` covering:
- Non-admin user receives `403` with clear JSON error message on `/api/admin/lihat-leger/rombel` and `/api/admin/lihat-leger/data`.
- Missing/invalid required fields return `422` with clear validation message.
- Non-existent or mismatched `rombongan_belajar_id` returns `404` with clear error message (not `500`).
- Admin user can fetch `rombel` list and `data` for both `jenis = semester` (kelas 10/11/12) and `jenis = akhir`, across `mode = fork` and `mode = breakdown`.

**Step 2: Run test to verify it fails**
Run: `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/AdminLihatLegerTest.php`
Expected: FAIL (route not defined / controller not found).

**Step 3: Implement `LegerViewController` and register routes**
1. In `routes/api.php` (inside `auth:sanctum` group):
   ```php
   Route::group(['prefix' => 'admin/lihat-leger'], function () {
       Route::post('/rombel', [LegerViewController::class, 'rombel']);
       Route::post('/data', [LegerViewController::class, 'data']);
   });
   ```
2. In `app/Http/Controllers/LegerViewController.php`:
   - Enforce admin check (`$user->hasRole('admin')`, returning `403` JSON `{ status: 'error', message: 'Akses ditolak. Fitur ini khusus Administrator.' }` if false).
   - `rombel(Request $request)`: validate `tingkat`, `sekolah_id`, `semester_id`; query `RombonganBelajar` (`jenis_rombel = 1`, matching `tingkat`, `sekolah_id`, `semester_id`), ordered by `nama`. Wrap in `try/catch (\Throwable $e)` logging error and returning `500` JSON with clear message.
   - `data(Request $request)`: validate `rombongan_belajar_id`, `sekolah_id`, `semester_id`, `jenis` (`in:semester,akhir`), `mode` (`in:fork,breakdown`).
   - Verify `RombonganBelajar` exists for `rombongan_belajar_id`, `sekolah_id`, `semester_id` (return `404` JSON if missing).
   - Call `LegerAkhirService::getLeggerAkhir(...)` when `jenis === 'akhir'`, or `LegerService::getLeggerSemester($rombel, $sekolahId, $semesterId, false)` when `jenis === 'semester'`.
   - For `mode === 'breakdown'`, transform the service output into a per-mapel breakdown array (`mapel_breakdown`: list of `{ mata_pelajaran_id, nama_mata_pelajaran, siswa: [{ nama, nisn, nilai, ... }] }`) without mutating any data.
   - Wrap service calls in `try/catch (\Throwable $e)` so any unexpected error returns `{ status: 'error', message: 'Gagal memuat data leger: ...' }` instead of an unhandled HTML 500.

**Step 4: Run test to verify it passes**
Run: `php artisan test tests/Feature/AdminLihatLegerTest.php`
Expected: PASS.

---

### Task 2: Admin Sidebar Navigation (Vertical & Horizontal)

**Files:**
- Create: `resources/js/navigation/vertical/lihat-leger.js`
- Create: `resources/js/navigation/horizontal/lihat-leger.js`
- Modify: `resources/js/navigation/vertical/index.js`
- Modify: `resources/js/navigation/horizontal/index.js`

**Step 1: Create navigation entries**
Both `vertical/lihat-leger.js` and `horizontal/lihat-leger.js`:
```js
export default [
  {
    title: 'Lihat Leger',
    icon: { icon: 'tabler-table-alias' },
    to: 'admin-lihat-leger',
    action: 'read',
    subject: 'Administrator',
  },
]
```

**Step 2: Register in `vertical/index.js` and `horizontal/index.js`**
Import `lihatLeger` and spread `...lihatLeger` in the Admin section of both files.

---

### Task 3: Frontend Read-Only Page (`resources/js/pages/admin/lihat-leger.vue`)

**Files:**
- Create: `resources/js/pages/admin/lihat-leger.vue`

**Step 1: Build the page with strict read-only & fail-safe guards**
- `definePage({ meta: { action: 'read', subject: 'Administrator', title: 'Lihat Leger' } })`.
- Filters:
  - **Tingkat Kelas** (`10`, `11`, `12` — supports both Kelas Akhir and Selain Kelas Akhir).
  - **Rombongan Belajar** (loaded from `POST /api/admin/lihat-leger/rombel`).
  - **Jenis Leger** (`Semester Berjalan` vs `Nilai Akhir`, using `<VBtn>` inside `<div class="d-flex flex-wrap gap-2">`).
  - **Opsi Tampilan** (`Format Fork` vs `Breakdown per Mapel`, using `<VBtn>` inside `<div class="d-flex flex-wrap gap-2">`).
- **No** print, export, download, or edit buttons anywhere on the page.
- **Error Handling & Safeguards**:
  - Central `errorMessage` ref rendered via `<VAlert v-if="errorMessage" type="error" variant="tonal" closable class="mb-4" @click:close="errorMessage = ''">`.
  - Helper `extractErrorMessage(err, fallback)` checking `err?.data?.message || err?.response?._data?.message || err?.message || fallback`.
  - Every `$api` call wrapped in `try { ... } catch (error) { errorMessage.value = extractErrorMessage(error, '...') } finally { loading... = false }`.
  - Input guards before calling `/data` (clear previous results and return early if `rombongan_belajar_id` is empty).
  - Mode 1 renders `<LeggerAkhirTable>` (for `akhir`) or `<LeggerTabel>` (for `semester`).
  - Mode 2 renders a clean per-mapel breakdown table/accordion (`VTable` per mapel showing No, Nama Siswa, NISN, and Nilai).

---

### Task 4: Full Verification

**Step 1: Clear caches & run full PHPUnit suite**
Run: `php artisan config:clear; php artisan route:clear; php artisan test`
Expected: All tests PASS.

**Step 2: Build frontend assets**
Run: `npm run build`
Expected: Build completes with zero errors.

**Step 3: Restore production caches**
Run: `php artisan config:cache; php artisan route:cache`
Expected: Caches rebuilt cleanly.
