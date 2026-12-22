# Desain: Audit Anomali Nilai & Mapel Lintas Semester + Export Excel PDSS 3-in-1

**Tanggal:** 2026-12-22  
**Branch:** `lokal/erapor-sekolah`

## 1. Tujuan
1. **Audit Anomali Nilai & Mapel Lintas Semester (`#1`)** — Mendeteksi anomali data nilai dan mapel sebelum pengisian PDSS/SNBP, dilengkapi tombol **Auto-Fix Aman** khusus Administrator.
2. **Export Excel PDSS 3-in-1 (`#5`)** — Menyediakan unduhan Excel siap salin untuk operator PDSS dari halaman `Rekap Eligible SNBP` (Berita Acara PDF ditunda).

## 2. Hak Akses
- **Audit Anomali (Lihat & Export Excel):** `admin`, `waka`
- **Audit Anomali (Auto-Fix):** `admin` saja (`waka` ditolak `403`)
- **Export Excel PDSS 3-in-1:** `admin`, `waka` (`signed:relative` via `SignedUrlController`)

## 3. Arsitektur Modular
### A. Audit Anomali
- `app/Services/AuditAnomaliService.php`
  - `scan(string $sekolahId, string $semesterId): array`
    - `mapel_kode_aneh` *(tinggi, read-only)*: Mapel non-PKL dengan `mata_pelajaran_id = 800001000`.
    - `mapel_rename_lintas_semester` *(sedang/info, read-only)*: Perubahan nama / `kelompok_id` mapel lintas semester pada jurusan/tingkat yang sama.
    - `nilai_pkl_nyasar` *(tinggi, auto-fix aman)*: Baris `nilai_pkl` yang `peserta_didik_id`-nya bukan anggota aktif rombel tersebut.
    - `nilai_ekstrem_atau_kosong` *(sedang, read-only)*: Nilai akhir `null`, `0`, `< 0`, atau `> 100` pada rombel aktif.
    - `pkl_belum_generate` *(tinggi, read-only)*: Siswa aktif sudah punya `nilai_pkl` tetapi belum punya `nilai_akhir` mapel `800001000`.
    - `duplikat_pembelajaran_rombel` *(tinggi, read-only)*: Duplikat `pembelajaran` induk aktif (`mata_pelajaran_id` & `nama_mata_pelajaran` sama dalam satu rombel).
  - `fix(string $sekolahId, string $semesterId, string $kategori, array $ids = []): array`
    - Mendukung `nilai_pkl_nyasar`: memverifikasi ulang kondisi nyasar di dalam `DB::transaction`, mencatat `Log::info`, dan melakukan `soft-delete` (`deleted_at`) atau penghapusan aman jika tabel tidak memakai soft delete (diverifikasi terhadap skema DB asli).
- `app/Http/Controllers/AuditAnomaliController.php`
- `app/Exports/AuditAnomaliExport.php`
- `resources/js/components/AuditAnomaliPanel.vue`
- `resources/js/pages/audit-anomali.vue` (`Administrator`) & `resources/js/pages/monitoring/audit-anomali.vue` (`Waka`)
- Navigasi: `lihat-leger.js` (Admin) & `wakakur.js` (Waka), vertikal & horizontal.

### B. Export Excel PDSS 3-in-1
- `app/Exports/RekapPdssExport.php` (multi-sheet `WithMultipleSheets`):
  1. `Ringkasan Eligible`
  2. `Smt 1` .. `Smt N` (dinamis sesuai kolom semester terpilih)
  3. `Matriks Siswa x Mapel` (*long format*)
- `RekapEligibleController::exportPdss()`
- Tombol **Unduh Excel PDSS (3-in-1)** di `resources/js/pages/rekap-eligible.vue`.

## 4. Keamanan & Pengujian
- Semua route unduhan menggunakan middleware `signed:relative` dan allowlist `SignedUrlController`.
- `POST /api/audit-anomali/fix` hanya `admin`, re-verify target row di backend, `DB::transaction`, `Log::info`.
- Tests: `tests/Feature/AuditAnomaliTest.php`, perluasan `tests/Feature/RekapEligibleTest.php`, dan `tests/Feature/SignedDownloadUrlTest.php`.
