# Design: Bulk Generate Nilai Sub-Mapel (Wali Kelas)

## 1. Tujuan
Menambahkan tombol **Generate Nilai Sub-Mapel** pada Beranda Wali Kelas untuk menggabungkan nilai akhir (`nilai_akhir_kurmer`) dan deskripsi dari seluruh sub-mapel (`induk_pembelajaran_id = pembelajaran_id`) ke mapel induknya secara massal dalam satu klik untuk satu rombongan belajar.

## 2. Ruang Lingkup & Batasan
- **Hanya untuk mapel reguler (`mata_pelajaran_id != '800001000'`) yang memiliki sub-mapel (`induk_pembelajaran_id`)**.
  - Mapel reguler biasa tanpa sub-mapel sudah langsung tersimpan ke `NilaiAkhir` (`kompetensi_id = 4` / `1`) oleh guru mapel saat menyimpan Nilai Akhir dan tidak memerlukan generate dari Wali Kelas.
  - Mapel PKL (`800001000`) tetap ditangani oleh tombol terpisah **Generate Nilai PKL** (`generate_nilai_pkl_bulk`).
- **Tombol terpisah (`Generate Nilai Sub-Mapel`)** hanya tampil di Beranda Wali Kelas (`cardSubTitle` + `rombel`) apabila daftar `pembelajaran` memiliki minimal satu item dengan `has_sub_mapel === true`.
- **Perhitungan & Idempotensi:** Menggunakan ulang logika `generate_nilai()` yang sudah ada (menjaga nilai awal induk di `kompetensi_id = 99` dan deskripsi `asal = 1`, lalu merata-ratakan nilai induk + sub-mapel ke `kompetensi_id = 4` serta menggabungkan deskripsi ke `asal = 0`).

## 3. Arsitektur & Alur Data
1. **Backend (`DashboardController.php` & `routes/api.php`):**
   - `wali()` & `wali_matpil()`: menambahkan `withCount(['tema' => fn ($q) => $q->where('mata_pelajaran_id', '!=', '800001000')])` (hanya untuk item non-PKL, `induk_pembelajaran_id === null`) dan mengembalikan `'has_sub_mapel' => (string) $item->mata_pelajaran_id !== '800001000' && is_null($item->induk_pembelajaran_id) && (int) $item->tema_count > 0`.
   - Ekstrak `generateSingleSubMapelPembelajaran(Pembelajaran $pembelajaran)` dari `generate_nilai()`, serta mengoper `$pembelajaran_id` secara eksplisit ke `save_desk($asal, $anggota, $deskripsi, $pembelajaran_id)`.
   - Jika suatu mapel induk tidak memiliki sub-mapel dengan `all_nilai_akhir_kurmer`, `generateSingleSubMapelPembelajaran` mengembalikan `['generated' => false]` tanpa menulis data.
   - Endpoint `POST /api/dashboard/generate-nilai-sub-mapel-bulk` (`generate_nilai_sub_mapel_bulk`):
     - Validasi `rombongan_belajar_id` (required, string).
     - Query `Pembelajaran` pada `rombongan_belajar_id` dengan `mata_pelajaran_id != '800001000'`, `induk_pembelajaran_id IS NULL`, `kelompok_id IS NOT NULL`, `no_urut IS NOT NULL`, dan `whereHas('tema', fn ($q) => $q->where('mata_pelajaran_id', '!=', '800001000'))`.
     - Memproses tiap mapel melalui `generateSingleSubMapelPembelajaran`, menghitung `generated_count`, `skipped_count`, `skipped_mapel`, dan mengembalikan respons JSON seragam (`color`, `title`, `text`, `generated_count`, `skipped_count`, `skipped_mapel`).
2. **Frontend (`CardPembelajaran.vue`):**
   - Menambahkan computed `hasSubMapelPembelajaran` yang mengecek `item.has_sub_mapel === true`.
   - Menambahkan `<VBtn>` **Generate Nilai Sub-Mapel** (`color="secondary"` atau `"info"`, berdampingan dengan `Generate Nilai PKL`).
   - Menyatukan handler eksekusi bulk (`runBulkGenerate(endpoint, loadingRef, fallbackError)`) agar tidak menduplikasi kode `bulk-pkl` dan `bulk-sub-mapel`.

## 4. Pengujian
- Feature test di `tests/Feature/PklPembimbingFilterTest.php` (atau test file dedicated `tests/Feature/WalasBulkGenerateSubMapelTest.php`):
  - `has_sub_mapel` bernilai `true` hanya untuk mapel induk non-PKL yang memiliki sub-mapel, dan `false` untuk mapel biasa / PKL.
  - `POST /api/dashboard/generate-nilai-sub-mapel-bulk` menggabungkan nilai & deskripsi sub-mapel ke induk, tetap idempoten jika dipanggil ulang, dan men-skip mapel induk yang sub-mapelnya belum memiliki `nilai_akhir_kurmer`.
