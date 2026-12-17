# Desain: Ringkasan Kesehatan Nilai Lintas Rombel (Admin → Lihat Leger)

**Tanggal:** 2026-12-16
**Status:** Disetujui

## 1. Tujuan
Menambahkan tampilan ringkasan 1-level lintas rombel (**Ringkasan Semua Rombel**) di dalam halaman **Admin → Lihat Leger** agar administrator/wakakur dapat memantau kesiapan rapor seluruh rombel dalam satu tampilan (nilai kosong, nilai turun antar semester, dan nilai di bawah KKM) lalu mengklik rombel tertentu untuk membuka detail legernya. Tetap 100% *view-only*.

## 2. Arsitektur Backend
- **Route baru**: `POST /api/admin/lihat-leger/summary` pada `routes/api.php` (dalam group `admin/lihat-leger`).
- **Controller**: `LegerViewController::summary(Request $request)` dengan proteksi `denyIfNotAdmin()`.
- **Payload Request**:
  - `sekolah_id` (required string)
  - `semester_id` (required string)
  - `tingkat` (nullable integer `10|11|12|13`)
  - `kkm_global` (nullable numeric `0..100`)
  - `kkm_per_mapel` (nullable array map `mata_pelajaran_id => numeric 0..100`)
- **Strategi Batch Query**:
  1. Query seluruh rombel reguler (`jenis_rombel = 1`, `sekolah_id`, `semester_id`, opsional `tingkat`) beserta `kurikulum` dan `wali_kelas`.
  2. Query seluruh `anggota_rombel` untuk rombel reguler tersebut, kumpulkan `peserta_didik_id` valid (`Str::isUuid()`), dan query `anggota_rombel` pada rombel pilihan (`jenis_rombel = 16`, `semester_id`, `sekolah_id`) untuk siswa-siswa tersebut.
  3. Query seluruh `pembelajaran` yang sudah terpetakan (`whereNull('induk_pembelajaran_id')->whereNotNull('kelompok_id')->whereNotNull('no_urut')`) untuk semua `rombongan_belajar_id` (reguler + pilihan) beserta `rombongan_belajar:rombongan_belajar_id,jenis_rombel` dan `nilai_akhir` (`kompetensi_id IN (1, 2, 4)`).
  4. Panggil `buildPreviousSemesterMap()` satu kali untuk seluruh siswa lintas rombel sehingga aturan pemisahan Mapel Pilihan dan *fallback* semester PKL identik dengan tab detail.
  5. Hitung metrik per rombel: `total_siswa`, `total_mapel`, `missing_count`, `drop_count`, `below_kkm_count`, `issue_total`.
  6. Kembalikan `totals` agregat sekolah dan array `items` per rombel.

## 3. Arsitektur Frontend (`resources/js/pages/admin/lihat-leger.vue`)
- **Mode Switcher** (memakai grup `<VBtn>` di dalam `<div class="d-flex flex-wrap gap-2">`, bukan `VBtnToggle`):
  - `Detail per Rombel` (default)
  - `Ringkasan Semua Rombel`
- **Isi Mode Ringkasan Semua Rombel**:
  - Kartu agregat sekolah (`Total Rombel`, `Rombel Perlu Cek`, `Total Nilai Kosong`, `Total Nilai Turun`, `Total Di Bawah KKM`).
  - Filter Tingkat (`Semua`, `Kelas 10`, `Kelas 11`, `Kelas 12`), Filter Status (`Semua`, `Bermasalah Saja`, `Nilai Kosong`, `Nilai Turun`, `Di Bawah KKM`), pencarian nama rombel/wali kelas, dan tombol **Muat Ulang**.
  - Tabel 1-level per rombel dengan kolom: `No`, `Rombel`, `Tingkat`, `Wali Kelas`, `Siswa`, `Mapel`, `Nilai Kosong`, `Nilai Turun`, `Di Bawah KKM`, `Status`, dan tombol **`Buka Detail`**.
  - Klik baris / **`Buka Detail`** otomatis berpindah ke mode `Detail per Rombel`, menyetel `tingkat` & `rombongan_belajar_id`, dan memuat leger rombel tersebut.
  - Perubahan pengaturan KKM (Global / Per-Mapel) memicu pembaruan hitungan `Di Bawah KKM` di ringkasan.
