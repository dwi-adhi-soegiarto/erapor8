# Desain Backup & Restore Per-Semester (Cross-Platform Windows & Linux)

**Tanggal:** 2026-12-17  
**Status:** Disetujui untuk Perencanaan & Implementasi  
**Branch:** `lokal/erapor-sekolah`

---

## 1. Latar Belakang & Tujuan

Saat ini fitur Backup & Restore e-Rapor SMK bersifat **all-or-nothing**: backup mencadangkan seluruh skema PostgreSQL (`public`, `dapodik`, `ref`), dan restore menimpa seluruh database. Ketika sekolah hanya kehilangan data 1 atau beberapa semester tertentu sementara semester berjalan sudah terisi, restore penuh berisiko menimpa data semester aktif.

**Tujuan:**
1. Mendukung **Restore Selektif per-semester** dari file full backup `.zip` yang sudah ada (baik hasil `pg_dump` maupun `DumpPostgres` PHP).
2. Mendukung **Backup & Restore Paket Khusus Per-Semester** (`.zip` ringan berbasis JSON terstruktur, berjalan 100% di PHP tanpa memerlukan `pg_dump` / `psql`).
3. Kompatibel penuh di **Windows** dan **Linux** (VPS/shared server maupun installer lokal).

---

## 2. Aturan Data & Cakupan Relasional

Dari inspeksi skema PostgreSQL e-Rapor SMK, hanya 12 tabel di `public` yang memiliki kolom `semester_id` langsung, sedangkan ~40 tabel transaksi lain terhubung lewat *Foreign Key* bertingkat.

### 2.1 Kategori Tabel
1. **Akar Semester (`semester_id` langsung):**
   - `public.rombongan_belajar`, `public.pembelajaran`, `public.anggota_rombel`, `public.ekstrakurikuler`, `public.praktik_kerja_lapangan`, `public.rencana_ukk`, `public.kasek`, `public.pd_keluar`, `public.ptk_keluar`, `public.rombel_4_tahun`, `public.status_penilaian`.
   - `public.settings`: **hanya** baris dengan `semester_id = <target>` (baris global `semester_id IS NULL` seperti konfigurasi Belajar.id dan `semester_id` aktif **tidak** disentuh).
2. **Transaksi Turunan Semester (dihapus & diisi ulang untuk semester target):**
   - Berbasis `rombongan_belajar_id`: `rapor_pts`, `nilai_us`, `nilai_un`.
   - Berbasis `pembelajaran_id`: `bobot_keterampilan`, `rencana_penilaian`, `tp_mapel`, `rencana_budaya_kerja`, `nilai_akhir`, `nilai_sumatif`, `nilai_tp`, `nilai_pts`, `nilai_rapor`, `nilai_remedial`, `nilai_sikap`, `nilai_karakter`, `deskripsi_mata_pelajaran`, `kd_nilai`, `dapodik.matev_rapor`.
   - Berbasis `anggota_rombel_id`: `absensi`, `catatan_wali`, `catatan_ppk`, `kenaikan_kelas`, `deskripsi_sikap`, `prestasi`, `prakerin`, `anggota_kewirausahaan`, `catatan_budaya_kerja`, `nilai_budaya_kerja`, `tp_nilai`, `nilai`, `nilai_ekstrakurikuler` *(juga lewat `ekstrakurikuler_id`)*.
   - Berbasis `rencana_budaya_kerja_id`: `aspek_budaya_kerja`.
   - Berbasis `pkl_id`: `pd_pkl`, `nilai_pkl`, `absensi_pkl`, `tp_pkl`.
   - Berbasis `rencana_ukk_id`: `nilai_ukk`.
3. **Master Lintas Semester (`Insert-if-Missing` / `ON CONFLICT DO NOTHING`):**
   - `public.sekolah`, `public.guru`, `public.gelar_ptk`, `public.peserta_didik`, `public.users`, `public.jurusan_sp`, `public.dudi`, `public.mou`, `public.akt_pd`, `public.anggota_akt_pd`, `public.bimbing_pd`, `public.asesor`, `public.unit_ukk`, `public.tujuan_pembelajaran`, `public.teknik_penilaian`, `public.kewirausahaan`.
   - Baris master yang sudah ada di DB aktif **tidak ditimpa** (password/role `users` & data semester berjalan tetap aman); hanya baris master yang hilang dan direferensikan oleh data semester target yang disisipkan.
4. **Global / Sistem (Tidak Disentuh saat Restore Per-Semester):**
   - `migrations`, `roles`, `permissions`, `role_user`, `permission_role`, `permission_user`, `teams`, `sessions`, `jobs`, `password_resets`, `personal_access_tokens`, `sync_log`, `ttd_guru`, `transkrip_nilai_manual`, dan `settings` global (`semester_id IS NULL`).

---

## 3. Arsitektur Komponen

1. **`App\Services\SemesterGraphService`**
   - Menyimpan definisi topologis tabel akar semester, transaksi turunan (termasuk urutan penghapusan *child-first* dan urutan penyisipan *parent-first*), serta extractor query untuk mengambil tepat baris yang berelasi dengan daftar `semester_id` dari suatu koneksi DB (`pgsql` atau `sqlite` di test).
2. **`App\Services\SemesterBackupService`**
   - Mengekspor 1 atau beberapa `semester_id` dari DB aktif menjadi paket `.zip` (`erapor-semester-<semesters>-<timestamp>.zip`) berisi `manifest.json` (`format: semester-bundle-v1`, `app_version`, `semesters`, `summary`, `created_at`) dan file JSON per tabel (`master/*.json`, `semester/*.json`).
   - 100% pure PHP (`ZipArchive` + PDO/DB), tanpa ketergantungan `pg_dump`.
3. **`App\Services\TempDatabaseInspector`**
   - Cross-platform Windows & Linux: memuat dump `.sql` dari `full_sql` `.zip` ke database temporary PostgreSQL (`erapor_tmp_<random>`), menginspeksi daftar semester yang tersedia beserta ringkasannya, menyediakan callback baca dari koneksi temporary tersebut, lalu selalu menjalankan `DROP DATABASE IF EXISTS` di blok `finally`.
   - Mengirim `PGPASSWORD` lewat environment `Process`, bukan argumen CLI.
4. **Perluasan `BackupArchiveService` & `PostgresRestoreService`**
   - `BackupArchiveService::inspectZip(string $zipPath)` mendeteksi tipe arsip: `full_sql` vs `semester_bundle` (dan validasinya).
   - `PostgresRestoreService::restoreSemesters(string $zipPath, array $semesterIds, ?callable $log = null)` melakukan:
     1. Safety backup full DB aktif terlebih dahulu (jika folder backup dapat ditulis).
     2. Membuka **1 `DB::transaction()` atomik**:
        - Menghapus data transaksi semester target (*child-first*),
        - Menyisipkan master yang hilang (`insertOrIgnore` / `ON CONFLICT DO NOTHING`),
        - Menyisipkan data transaksi + `kasek` + `settings` semester target.
     3. Refresh cache ringan (`optimize:clear` bila diperlukan).
5. **API & UI (`SettingController`, `routes/api.php`, `backup-restore.vue`)**
   - `GET /api/setting?data=backup`: menambahkan metadata tipe arsip (`full_sql` / `semester_bundle`), daftar `semesters` yang ada di DB aktif untuk pilihan Backup Per-Semester.
   - `POST /api/setting/proses-backup`: mendukung parameter opsional `mode` (`full` default, atau `semester` + `semester_ids[]`).
   - `POST /api/setting/inspect-backup`: menginspeksi file backup (dari daftar atau yang baru diupload) dan mengembalikan tipe arsip + daftar semester + jumlah rombel/nilai di dalamnya.
   - `POST /api/setting/proses-restore`: mendukung `mode` (`full` default, atau `semester` + `semester_ids[]`).
   - UI `backup-restore.vue`: tombol Backup Per Semester (pilih 1/banyak semester), badge tipe pada daftar backup, dan modal/dialog Restore yang menampilkan opsi *Restore Penuh* vs *Restore Semester Terpilih*.

---

## 4. Penanganan Error & Pengujian

- **Atomik:** Seluruh mutasi restore semester berada dalam 1 transaksi DB; kegagalan apa pun memicu rollback otomatis tanpa merusak semester lain.
- **Cross-Platform:** Jalur file arsip selalu memakai `/`, deteksi `psql` mendukung Linux (`psql` di `PATH` / `/usr/bin/psql`) dan Windows (`psql.exe`), dan paket `semester_bundle` berjalan murni PHP.
- **Pengujian:** Unit & Feature test (SQLite in-memory / PostgreSQL-compatible query) mencakup:
  - Deteksi `inspectZip` (`full_sql` vs `semester_bundle`).
  - Export + Restore selektif 1 semester tanpa menyentuh semester lain, `users`, atau `settings` global.
  - Auto-insert master yang hilang (`ON CONFLICT DO NOTHING`).
  - Rollback atomik saat terjadi kegagalan di tengah restore.
  - Otorisasi Admin pada endpoint baru (`inspect-backup`, `proses-backup` semester, `proses-restore` semester).
