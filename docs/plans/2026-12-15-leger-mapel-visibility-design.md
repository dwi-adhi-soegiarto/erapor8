# Desain Perbaikan Visibilitas Mapel di Leger

**Tanggal:** 2026-12-15  
**Status:** Disetujui

## Konteks Masalah
Beberapa sekolah melaporkan mata pelajaran tidak muncul di Leger (preview Wali Kelas, preview Monitoring, maupun Excel). Hasil investigasi pada `c:\eRaporSMK\dataweb` menemukan tiga akar masalah utama pada alur Leger:
1. **Mapel Pilihan (`jenis_rombel = 16`) tidak sinkron antara Preview UI dan Export Excel:**
   - `WalasController::unduh_legger()` memfilter `jenis_rombel = 1` saat `pilihan = 0`, sehingga semua Mapel Pilihan hilang dari tabel preview Wali Kelas.
   - `MonitoringController::get_legger()` memfilter `pembelajaran` lewat `rombongan_belajar.guru_id = $rombel->guru_id`, sehingga Mapel Pilihan dengan wali kelas berbeda ikut hilang dari preview Monitoring.
   - `PesertaDidik::anggota_pilihan()` menggunakan `hasOne`, sehingga siswa yang mengambil lebih dari satu Mapel Pilihan hanya terbaca satu nilai di `LeggerTabel.vue`.
2. **Mapel tanpa `kelompok_id` atau `no_urut` terlewati diam-diam:**
   - Semua query leger mewajibkan `kelompok_id IS NOT NULL` dan `no_urut IS NOT NULL`, namun tidak ada informasi/peringatan di UI ketika ada mapel aktif yang terlewati karena belum di-mapping.

## Desain Solusi

### 1. Backend
- **Relasi baru di `App\Models\PesertaDidik`:**
  - Tambahkan `all_anggota_pilihan()` (`hasMany` ke `AnggotaRombel` untuk `jenis_rombel = 16`) agar `anggota_pilihan()` (`hasOne`) tetap kompatibel untuk pemanggil lama.
- **Service bersama `App\Services\LegerService`:**
  - Dipakai oleh `WalasController::unduh_legger()` dan `MonitoringController::get_legger()` untuk menghindari duplikasi logika.
  - Mengambil siswa pada `rombongan_belajar_id` target beserta `anggota_rombel.absensi` dan `all_anggota_pilihan` (difilter `semester_id` dan `sekolah_id` aktif).
  - Mengumpulkan `rombongan_belajar_id` reguler + seluruh `rombongan_belajar_id` pilihan (`jenis_rombel = 16`) yang diikuti siswa kelas tersebut (selaras dengan `LeggerNilaiKurmerExport`). Bila mode khusus matpil (`pilihan = 1`), hanya mengambil rombel pilihan tersebut.
  - Mengembalikan `pembelajaran` valid (`induk_pembelajaran_id IS NULL`, `kelompok_id IS NOT NULL`, `no_urut IS NOT NULL`) dan `mapel_terlewati` (`induk_pembelajaran_id IS NULL` dengan `kelompok_id IS NULL` atau `no_urut IS NULL`).

### 2. Frontend
- **`LeggerTabel.vue`:**
  - Untuk mapel non-reguler (`jenis_rombel != '1'`), cocokkan `anggota` dari `siswa.all_anggota_pilihan?.find(a => a.rombongan_belajar_id === pembelajaran.rombongan_belajar_id) ?? siswa.anggota_pilihan`.
- **`walas/unduh-legger.vue` & `monitoring/unduh-legger.vue`:**
  - Menampilkan `VAlert` peringatan (`type="warning"`, `variant="tonal"`) di atas tabel leger jika `mapel_terlewati.length > 0`, berisi daftar mapel dan instruksi melengkapi Kelompok & Nomor Urut di **Referensi → Rombongan Belajar → Pembelajaran**.

### 3. Pengujian
- PHPUnit test untuk `LegerService` / endpoint `WalasController` & `MonitoringController`:
  - Mapel Pilihan (`jenis_rombel = 16`) dengan `guru_id` berbeda tetap tampil, dan siswa dengan >1 mapel pilihan terbaca semua nilainya.
  - Mapel dengan `kelompok_id = null` atau `no_urut = null` masuk ke `mapel_terlewati`; sub-mapel (`induk_pembelajaran_id != null`) tidak memicu peringatan palsu.
- `npm run build` untuk memperbarui aset Vite.
