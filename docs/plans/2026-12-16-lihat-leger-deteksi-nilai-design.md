# Design: Deteksi Nilai Continuous (Naik/Turun), Nilai Kosong, dan Di Bawah KKM pada Admin → Lihat Leger

**Date:** 2026-12-16
**Scope:** Exclusively **Admin → Lihat Leger** (`LegerViewController`, `resources/js/pages/admin/lihat-leger.vue`), keeping Walas, Wakakur, and Excel exports untouched and strictly read-only.

## 1. Requirements Summary
1. **Deteksi Kenaikan/Penurunan Mapel Continuous (Antar Semester)**
   - Otomatis membandingkan nilai setiap mapel yang muncul pada semester tepat sebelumnya (berdasarkan `mata_pelajaran_id` untuk mapel reguler, atau `pilihan:<normalized_name>` untuk Mapel Pilihan `jenis_rombel = 16`).
   - Aturan status:
     - **Turun** (`nilai < prev_nilai`): penanda merah/peringatan (`↓` + selisih & nilai sebelumnya).
     - **Naik** (`nilai > prev_nilai`): penanda hijau (`↑` + selisih).
     - **Tetap** (`nilai == prev_nilai`): netral (bukan pelanggaran).
2. **Deteksi Nilai Kosong**
   - Menandai sel/entri siswa yang nilainya belum terisi (`null` / `-`) pada mapel di rombel tersebut.
3. **Deteksi Nilai di Bawah KKM**
   - Input KKM langsung di halaman Lihat Leger (tersimpan di `localStorage` tanpa mengubah skema database).
   - Mendukung **2 mode**:
     - **Global**: satu nilai KKM untuk semua mapel (default `75`).
     - **Per Mapel**: override nilai KKM per mapel; jika suatu mapel dikosongkan pada mode Per Mapel, otomatis **fallback ke KKM Global** (jika KKM Global juga kosong, pengecekan KKM untuk mapel tersebut nonaktif).

## 2. Architecture (Pendekatan A)
- **Backend (`LegerViewController`)**:
  - Pada `jenis === 'semester'`: melakukan *batch query* ke `AnggotaRombel` (`semester_id < current_semester_id`, ambil semester terbaru per `peserta_didik_id`) dan `NilaiAkhir` untuk mengambil nilai semester tepat sebelumnya tanpa N+1 query. Menyematkan `prev_nilai`, `delta`, `trend` pada `mapel_breakdown` dan `quality_meta.prev_scores_by_pd` untuk mode `fork`.
  - Pada `jenis === 'akhir'`: memanfaatkan `per_semester` yang sudah dihasilkan `LegerAkhirService` untuk menghitung transisi turun antar semester berurutan (`down_transitions`, `latest_trend`, `has_drop`) di `buildAkhirBreakdown()`.
- **Frontend (`resources/js/pages/admin/lihat-leger.vue`)**:
  - Menyimpan konfigurasi KKM (`lihat_leger_kkm_config_v1`) di `localStorage` dan mengevaluasi KKM + nilai kosong secara *real-time* di browser.
  - Menampilkan panel pengaturan KKM, ringkasan jumlah temuan (**Nilai Turun**, **Nilai Kosong**, **Di Bawah KKM**), filter cepat (`Semua`, `Bermasalah Saja`, `Nilai Turun`, `Nilai Kosong`, `Di Bawah KKM`), serta badge status di Opsi 2 dan daftar temuan di Opsi 1.
