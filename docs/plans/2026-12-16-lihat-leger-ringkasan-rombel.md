# Ringkasan Kesehatan Nilai Lintas Rombel Implementation Plan

> **For Antigravity:** REQUIRED SUB-SKILL: Load executing-plans to implement this plan task-by-task.

**Goal:** Menambahkan endpoint batch dan UI 1-level "Ringkasan Semua Rombel" di halaman Admin → Lihat Leger untuk memantau nilai kosong, nilai turun antar semester, dan nilai di bawah KKM lintas rombel.

**Architecture:** Satu endpoint batch `POST /api/admin/lihat-leger/summary` di `LegerViewController` yang memuat seluruh rombel reguler, anggota, pembelajaran, nilai akhir, dan riwayat semester sebelumnya dalam beberapa batch query konstan, lalu dirender sebagai mode tab kedua di `resources/js/pages/admin/lihat-leger.vue` dengan navigasi klik-langsung ke detail rombel.

**Tech Stack:** Laravel (PHP 8), PostgreSQL, Laravel Pint/PHPUnit, Vue 3 + Vuetify 3, Vite.

---

### Task 1: Failing Feature Tests untuk `POST /api/admin/lihat-leger/summary` (TDD RED)
- **Modify:** `tests/Feature/AdminLihatLegerTest.php`
- Tambahkan test:
  1. Non-admin ditolak `403` pada `/api/admin/lihat-leger/summary`.
  2. Summary lintas rombel menghitung `total_siswa`, `total_mapel`, `missing_count`, `drop_count` (termasuk *fallback* semester PKL & pemisahan Mapel Pilihan), dan `below_kkm_count` (Global & Per-Mapel *fallback* ke Global) dengan tepat, serta mendukung filter `tingkat`.
- Run: `php artisan config:clear; php artisan route:clear; php artisan test --filter=test_summary` -> Expected: FAIL (404 Not Found).

### Task 2: Route & Implementasi `LegerViewController::summary()` (TDD GREEN)
- **Modify:** `routes/api.php` (tambah `Route::post('/summary', [LegerViewController::class, 'summary']);`)
- **Modify:** `app/Http/Controllers/LegerViewController.php` (tambah `summary(Request $request)` dengan batch query dan helper `resolveEffectiveKkm()`)
- Run: `php -l app/Http/Controllers/LegerViewController.php` dan `php artisan test tests/Feature/AdminLihatLegerTest.php tests/Unit/LegerAkhirServiceTest.php` -> Expected: ALL PASS.

### Task 3: UI Mode "Ringkasan Semua Rombel" di `lihat-leger.vue`
- **Modify:** `resources/js/pages/admin/lihat-leger.vue`
- Tambah mode switcher (`Detail per Rombel` | `Ringkasan Semua Rombel`), state & fetcher `fetchSummary()`, kartu agregat sekolah, filter tingkat/status/pencarian, tabel 1-level rombel, dan handler `openRombelDetail(item)` untuk berpindah ke detail rombel.
- Run: `npm run build` -> Expected: exit code 0.

### Task 4: Verifikasi Akhir & Rebuild Cache Produksi
- Run: `php artisan config:clear; php artisan route:clear; php artisan test tests/Feature/AdminLihatLegerTest.php tests/Unit/LegerAkhirServiceTest.php`
- Run: `php artisan config:cache; php artisan route:cache`
