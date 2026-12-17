# Desain Safeguard: Pemisahan Mapel Pilihan & Mapel Induk di Leger Nilai Akhir

**Tanggal:** 2026-12-16  
**Status:** Disetujui (Opsi A)  
**Scope:** `app/Services/LegerAkhirService.php`, `resources/js/components/LeggerAkhirTable.vue`, `tests/Unit/LegerAkhirServiceTest.php`

## Ringkasan Desain
1. **Key Mapel Dinamis di `LegerAkhirService::getLeggerAkhir()`**:
   - Eager-load `pembelajaran.rombongan_belajar:rombongan_belajar_id,jenis_rombel` pada query `NilaiAkhir`.
   - Mapel reguler (`jenis_rombel == 1`): dikelompokkan menggunakan `(string) $pembelajaran->mata_pelajaran_id`.
   - Mapel pilihan (`jenis_rombel == 16`): dikelompokkan menggunakan `'pilihan:' . $normalizedName` (huruf kecil, spasi tunggal), sehingga mapel pilihan bernama *Aplikasi Pengolah Angka* tidak tergabung dengan mapel reguler *Informatika* meski memakai `mata_pelajaran_id` induk yang sama, dan tetap tergabung antar semester bila nama mapelnya sama meski `mata_pelajaran_id` berubah.
   - `mata_pelajaran_id` pada `mapel_list` menggunakan key pengelompokan tersebut agar kompatibel penuh dengan `LeggerAkhirTable.vue`, `LegerAkhirRekapSheet.php`, `LeggerAkhirRincianSheet.php`, dan `LegerViewController::buildAkhirBreakdown`.
2. **Deteksi & Peringatan (`shared_mapel_warnings`)**:
   - Jika `mata_pelajaran_id` yang sama dipakai oleh lebih dari satu kombinasi nama/jenis (mis. reguler *Informatika* dan pilihan *Aplikasi Pengolah Angka*), catat ke `shared_mapel_warnings` dan tampilkan `<VAlert type="warning">` pada `LeggerAkhirTable.vue`.
