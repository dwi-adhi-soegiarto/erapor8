# Design: Ringkasan Kesehatan Nilai per Mata Pelajaran & Pencarian Siswa Detail Leger

**Date:** 2026-12-16
**Scope:** `c:\eRaporSMK\dataweb` (Admin → Lihat Leger, strictly view-only)

## Goal
1. Menambahkan tab **Ringkasan per Mapel** di **Admin → Lihat Leger** untuk memantau kesehatan nilai lintas rombel yang dikelompokkan per mata pelajaran (reguler digabung lintas rombel, Mapel Pilihan dipisahkan), dapat di-expand untuk melihat rincian per rombel dan guru pengampu, serta mendukung deep-link langsung ke **Detail per Rombel → Opsi 2: Breakdown** pada mapel terkait.
2. Menambahkan **kolom Cari Siswa (Nama / NISN)** pada bar filter cepat di **Detail per Rombel** untuk menyaring baris siswa di *Opsi 2: Breakdown* dan *Daftar Temuan Anomali Opsi 1* tanpa mengubah komponen tabel bersama Walas/Wakakur.

## Architecture & Approach
- **Shared Backend Collector + Lazy-Loaded Endpoint (`POST /api/admin/lihat-leger/mapel-summary`)**:
  - Mengekstrak logika pengambilan data rombel, anggota rombel (reguler & pilihan `jenis_rombel = 16`), pembelajaran (beserta relasi `guru` & `guru_pengajar`), nilai akhir (`Kurmer` / `K13` / `PPA`), tren semester sebelumnya (`buildPreviousSemesterMap()` dengan fallback semester PKL), dan `resolveEffectiveKkm()` ke satu helper privat bersama di `LegerViewController`.
  - `summary()` menghasilkan agregasi per rombel untuk tab `Ringkasan per Rombel`.
  - `mapelSummary()` menghasilkan agregasi per mapel + daftar rombel & guru pengampu di dalamnya untuk tab `Ringkasan per Mapel`.

## Backend Contract (`POST /api/admin/lihat-leger/mapel-summary`)
- **Middleware:** `auth:sanctum`, `role:admin`.
- **Request:** `sekolah_id` (required), `semester_id` (required), `tingkat` (nullable: 10, 11, 12), `kkm_global` (nullable numeric 0–100), `kkm_per_mapel` (nullable array).
- **Grouping:**
  - Reguler (`jenis_rombel = 1`): group key `reguler:<mata_pelajaran_id>`.
  - Mapel Pilihan (`jenis_rombel = 16`): group key `pilihan:<normalized_nama_mata_pelajaran>` via `resolveMapelTrendKey()`.
- **Guru Pengampu:** Mengambil `$pb->guru_pengajar?->nama ?? $pb->guru?->nama ?? '-'` (dan menampilkan info guru Dapodik bila berbeda).
- **Response `data`:**
  - `totals`: `{ total_mapel, mapel_bermasalah, total_missing, total_drop, total_below_kkm }`
  - `items`: array per mapel terurut dari `issue_total` terbesar, berisi `mapel_key`, `mata_pelajaran_id`, `nama_mata_pelajaran`, `is_pilihan`, `total_rombel`, `total_siswa`, `missing_count`, `drop_count`, `below_kkm_count`, `issue_total`, dan `rombels` (`rombongan_belajar_id`, `nama_rombel`, `tingkat`, `guru_nama`, `total_siswa`, `missing_count`, `drop_count`, `below_kkm_count`, `issue_total`).

## Frontend (`resources/js/pages/admin/lihat-leger.vue`)
- **3-Tab Switcher (`<VBtn>` group):** `Detail per Rombel` | `Ringkasan per Rombel` | `Ringkasan per Mapel`.
- **Tab `Ringkasan per Mapel`:**
  - Filter: `Tingkat`, `Status` (`all`, `issues`, `missing`, `down`, `below_kkm`), `Cari Mapel / Guru / Rombel`.
  - Chip totals + tabel per mapel dengan tombol expand/collapse untuk melihat rincian rombel & guru pengampu.
  - Tombol `Buka Detail` pada baris rombel di dalam expand memindahkan tab ke `detail`, mengisi `tingkat` & `rombongan_belajar_id`, mengatur `jenis = 'semester'` & `mode = 'breakdown'`, lalu otomatis membuka panel mapel (`expandedBreakdown`) sesuai `mapel_key`.
- **Pencarian Siswa di `Detail per Rombel`:**
  - Input `Cari Siswa (Nama / NISN)` di bar filter cepat untuk menyaring `enrichedBreakdown` dan `filteredForkFindings` tanpa menyentuh `LeggerKurmerTable`, `LeggerK13Table`, maupun `LeggerAkhirTable`.

## Verification
- Feature tests in `tests/Feature/AdminLihatLegerTest.php` (authorization + aggregation + Mapel Pilihan separation + tingkat filter).
- `php -l`, `php artisan test`, `npm run build`, and rebuild Laravel caches (`config:cache`, `route:cache`).
