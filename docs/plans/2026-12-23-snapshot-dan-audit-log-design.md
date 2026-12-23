# Desain: Snapshot Perubahan Nilai Pasca-Kirim Dapodik & Audit Log Aktivitas Kritikal

## Tujuan
1. **Detektor Perubahan Nilai Pasca-Kirim Dapodik (#3):** Mencatat nilai yang berhasil dikirim ke Dapodik sebagai snapshot lokal agar Admin/Waka dapat melihat rombel/siswa/mapel yang nilainya berubah (`lama → baru`) atau baru ditambahkan setelah pengiriman terakhir.
2. **Audit Log Aktivitas Kritikal Admin (#5):** Mencatat aksi sensitif/kritikal di tabel lokal `audit_logs` agar mudah ditelusuri saat terjadi insiden (siapa, kapan, aksi, detail ringkas).

## Arsitektur & Kompatibilitas
- **Database:** Kompatibel PostgreSQL 9.2+ (tanpa `jsonb`, `FILTER`, `LATERAL`, atau `ON CONFLICT`) dan SQLite in-memory.
- **Fail-safe logging:** `AuditLogService::record()` dan `DapodikSnapshotService::recordBatch()` tidak pernah membatalkan transaksi/aksi utama jika pencatatan gagal.
- **Akses:** Khusus role `admin` (endpoint mengembalikan `403` untuk non-admin).

## Skema Tabel
1. **`dapodik_kirim_snapshot`**
   - `id` (bigIncrements)
   - `sekolah_id`, `semester_id`, `rombongan_belajar_id`, `pembelajaran_id`, `id_evaluasi`, `anggota_rombel_id`, `nilai_akhir_id`
   - `nilai_terkirim` (`double` / `float`, nullable)
   - `sent_at` (`timestamp`), `sent_by` (`string`, nullable)
   - Index unik/pencarian pada `(id_evaluasi, anggota_rombel_id)` dan `(sekolah_id, semester_id, rombongan_belajar_id)`.

2. **`audit_logs`**
   - `id` (bigIncrements)
   - `sekolah_id` (`string`, nullable, indexed)
   - `user_id` (`string`, nullable)
   - `user_email` (`string`, nullable)
   - `category` (`string`, 40, indexed) — `kirim_nilai`, `pengaturan`, `pengguna`, `pkl`, `anomali`, `restore`
   - `action` (`string`, 80, indexed)
   - `description` (`string`, 500)
   - `context_json` (`text`, nullable)
   - `ip_address` (`string`, 64, nullable)
   - `created_at` (`timestamp`, indexed)

## Komponen
- `App\Services\DapodikSnapshotService`
- `App\Services\AuditLogService`
- `App\Http\Controllers\AuditLogController`
- Halaman Vue: `resources/js/pages/pengaturan/audit-log.vue` (2 tab: *Perubahan Pasca-Kirim* & *Log Aktivitas*)
- Navigasi: `resources/js/navigation/{horizontal,vertical}/settings.js`

## Pengujian
- `tests/Feature/AuditLogAndSnapshotTest.php` menggunakan SQLite in-memory.
