# Desain Fitur Batch: Import/Export Ketidakhadiran, Pusat Nilai Ekskul, dan Kesehatan & Log Sistem

Tanggal: 2026-12-22  
Branch: `lokal/erapor-sekolah`  
Pendekatan Arsitektur: **Modular per fitur** (Service + Controller + Panel Vue reusable, mengikuti pola `KesiapanRapor`, `AuditAnomali`, dan `SimulasiEligible`).

## Tujuan
Menambahkan tiga fitur operasional untuk mempermudah pekerjaan Wali Kelas, Waka Kurikulum, dan Administrator tanpa memperbesar controller lama:
1. **Import/Export Excel Ketidakhadiran** (Wali Kelas untuk rombel sendiri + Admin/Waka untuk semua rombel).
2. **Pusat Nilai Ekskul** (Monitoring & Export Excel untuk Admin/Waka, serta Edit/Isi Cepat khusus Admin).
3. **Kesehatan & Log Sistem** (Diagnostik server, backup, ping Dapodik read-only, dan penampil tail `laravel.log` khusus Admin).

---

## 1. Import/Export Excel Ketidakhadiran

### Backend
- `app/Services/KetidakhadiranExcelService.php`
  - Menyediakan daftar rombel reguler (`jenis_rombel = 1`) dan daftar siswa + absensi untuk satu rombel & semester.
  - Memparsing file Excel (`.xlsx`/`.xls`) via `PhpOffice\PhpSpreadsheet\IOFactory`.
  - Validasi ketat **sebelum** menulis ke DB:
    - `anggota_rombel_id` harus UUID valid dan merupakan anggota aktif rombel terkait pada semester tersebut.
    - Nilai `sakit`, `izin`, `alpa` kosong dianggap `0`; selain itu harus numerik dalam rentang `0–366` (dibulatkan ke integer).
    - Jika ada satu pun baris invalid, return error lengkap per baris tanpa mengubah DB.
  - Mode `dry_run` (preview) dan mode commit dalam `DB::transaction` menggunakan `Absensi::updateOrCreate`.
- `app/Exports/KetidakhadiranExport.php` + `resources/views/laporan/ketidakhadiran_template.blade.php`
  - Format 1 file = 1 rombel per semester.
  - Kolom: `NO`, `NISN`, `NAMA PESERTA DIDIK`, `SAKIT`, `IZIN`, `ALPA`, `ANGGOTA_ROMBEL_ID`.
- `app/Http/Controllers/KetidakhadiranExcelController.php`
  - `GET /api/ketidakhadiran/rombel` — daftar rombel reguler (Admin/Waka semua, Wali hanya rombel sendiri).
  - `GET /api/ketidakhadiran/list` — daftar siswa + absensi untuk rombel terpilih.
  - `POST /api/ketidakhadiran/import` — validasi file (`.xlsx`/`.xls`, maks 2 MB), dukung `preview=1` dan simpan.
  - `GET /downloads/ketidakhadiran-template/{rombongan_belajar_id}/{semester_id}` (`signed:relative`, role `admin|waka|wali` + cek kepemilikan rombel untuk `wali`).

### Frontend
- `resources/js/components/KetidakhadiranPanel.vue` — UI kelola/preview, pilih rombel, edit cepat, **Unduh Template Excel**, **Import Excel** (dialog upload + preview sebelum simpan).
- `resources/js/pages/walas/ketidakhadiran.vue` — tambahkan tombol **Unduh Template Excel** & **Import Excel** untuk rombel milik Wali Kelas aktif.
- Thin wrapper `resources/js/pages/ketidakhadiran.vue` (`Administrator`) & `resources/js/pages/monitoring/ketidakhadiran.vue` (`Waka`).
- Menu ditambahkan di `navigation/{horizontal,vertical}/{lihat-leger,wakakur}.js`.

---

## 2. Pusat Nilai Ekskul

### Backend
- `app/Services/PusatEkskulService.php`
  - Mengambil rekap lintas ekskul dan lintas rombel berdasarkan `sekolah_id` dan `semester_id`.
  - Filter: `ekstrakurikuler_id`, `rombongan_belajar_id`, `status` (`semua` / `sudah` / `belum`), pencarian nama/NISN.
  - Statistik ringkas: total ekskul, total keanggotaan siswa, sudah dinilai, belum dinilai, persentase selesai.
  - Simpan cepat (Admin-only): `NilaiEkstrakurikuler::updateOrCreate` jika nilai diisi; `delete()` jika dikosongkan.
- `app/Exports/PusatEkskulExport.php` + `resources/views/laporan/pusat_ekskul.blade.php`
  - Workbook 2 sheet: `Ringkasan` (per ekskul) dan `Detail Siswa`.
- `app/Http/Controllers/PusatEkskulController.php`
  - `GET /api/pusat-ekskul` — Admin & Waka.
  - `POST /api/pusat-ekskul/simpan` — **Admin-only** (`403` untuk role selain `admin`).
  - `GET /downloads/pusat-ekskul/{sekolah_id}/{semester_id}` (`signed:relative`, role `admin|waka`).

### Frontend
- `resources/js/components/PusatEkskulPanel.vue` — summary cards, filter bar, tombol **Unduh Excel**, tabel paginasi server. Mode edit predikat/deskripsi + tombol **Simpan** hanya aktif untuk Administrator.
- Thin wrapper `resources/js/pages/pusat-ekskul.vue` (`Administrator`) & `resources/js/pages/monitoring/pusat-ekskul.vue` (`Waka`).
- Menu ditambahkan di `navigation/{horizontal,vertical}/{lihat-leger,wakakur}.js`.

---

## 3. Kesehatan & Log Sistem

### Backend (Khusus Administrator)
- `app/Services/SystemHealthService.php` (100% read-only)
  - Runtime: versi PHP, Laravel, PostgreSQL (`SELECT version()`), `memory_limit`, `max_execution_time`, `upload_max_filesize`, `post_max_size`, status ekstensi (`pdo_pgsql`, `mbstring`, `gd`, `zip`, `intl`, `openssl`, `curl`).
  - Disk: total/terpakai/tersisa untuk path aplikasi & `storage_path()`.
  - Backup: berkas backup terbaru di `storage_path('app/private/'.$folder)`, ukuran, waktu modifikasi, serta status jadwal backup dari `BackupScheduleService` (bila tersedia).
  - Koneksi Dapodik: ping read-only `DB::connection('dapodik')->select('SELECT 1')` dalam `try/catch`.
  - Log tail: pembacaan `storage/logs/laravel.log` dari belakang file secara efisien (tanpa load seluruh file ke memori), parsing entri timestamp/level/pesan, filter `level` (`ERROR`/`WARNING`/`INFO`/`DEBUG`), pencarian teks `q`, dan batas baris (`200`/`500`/`1000`, maks `2000`).
- `app/Http/Controllers/SystemHealthController.php`
  - `GET /api/system-health` — Admin-only (`403` non-admin).
  - `GET /api/system-health/logs` — Admin-only (`403` non-admin).
  - `GET /downloads/system-log` (`signed:relative`, role `admin`) — unduh berkas `laravel.log`.

### Frontend
- `resources/js/pages/pengaturan/kesehatan-sistem.vue` (`subject: 'Administrator'`) — kartu status runtime/DB/disk/backup/Dapodik, tabel ekstensi, panel tail log dengan filter level, search box, pilihan jumlah baris, tombol **Refresh**, dan **Unduh Log**.
- Menu ditambahkan di `navigation/{horizontal,vertical}/settings.js`.

---

## Keamanan & Pengujian
- Seluruh endpoint write/admin divalidasi di backend (`403` jika role tidak sesuai).
- Seluruh rute download memakai `signed:relative` dan terdaftar di `SignedUrlController::ALLOWED_ROUTES` dengan nama role DB asli (`admin`, `waka`, `wali`).
- Seluruh `loading` state Vue dibungkus `try { ... } finally { loading = false }`.
- Feature tests:
  - `tests/Feature/KetidakhadiranExcelTest.php`
  - `tests/Feature/PusatEkskulTest.php`
  - `tests/Feature/SystemHealthTest.php`
