# Desain Fitur: Admin — Lihat Leger (Read-Only)

**Tanggal:** 2026-12-16  
**Status:** Disetujui  
**Scope:** `c:\eRaporSMK\dataweb`

## 1. Tujuan & Batasan
Menambahkan menu baru **Lihat Leger** pada sidebar Admin yang bersifat **strictly read-only** (hanya untuk melihat data leger di layar — tanpa tombol cetak, unduh Excel/PDF, edit, atau aksi lainnya).

Fitur ini mendukung:
1. **Kelas Akhir** (Leger Nilai Akhir) dan **Selain Kelas Akhir** (Kelas 10 & 11 / Leger Semester).
2. **2 Opsi Tampilan**:
   - **Opsi 1 (Format Fork)**: Tampilan tabel leger yang sama dengan format di fork (`LeggerAkhirTable` untuk nilai akhir / `LeggerTabel` untuk semester berjalan, tanpa tombol unduh).
   - **Opsi 2 (Breakdown per Mapel)**: Tampilan nilai yang dikelompokkan/di-breakdown per mata pelajaran untuk rombel yang dipilih (menampilkan daftar siswa dan rincian nilai pada masing-masing mata pelajaran).

## 2. Arsitektur & Komponen

### A. Navigasi & Hak Akses
- **Sidebar Menu Baru**:
  - Tambahkan item menu **Lihat Leger** pada `resources/js/navigation/vertical/` dan `resources/js/navigation/horizontal/` dengan `action: 'read'` dan `subject: 'Administrator'`.
- **Halaman Vue**:
  - `resources/js/pages/admin/lihat-leger.vue` dengan `definePage({ meta: { action: 'read', subject: 'Administrator', title: 'Lihat Leger' } })`.

### B. Backend (`LegerViewController` & Routes)
- **Routes (`routes/api.php`)**:
  - Didaftarkan di grup `auth:sanctum` + middleware `role:admin`:
    - `POST /api/admin/lihat-leger/rombel` — mengambil daftar rombel berdasarkan `tingkat`, `sekolah_id`, `semester_id`.
    - `POST /api/admin/lihat-leger/data` — mengambil data leger berdasarkan `rombongan_belajar_id`, `sekolah_id`, `semester_id`, `jenis` (`semester` | `akhir`), dan `mode` (`fork` | `breakdown`).
- **Controller (`app/Http/Controllers/LegerViewController.php`)**:
  - Menggunakan ulang `LegerService::getLeggerSemester(...)` dan `LegerAkhirService::getLeggerAkhir(...)` agar logika perhitungan nilai tetap konsisten dengan fork.
  - Untuk `mode = breakdown`, memformat/mengelompokkan data nilai per mata pelajaran (menggunakan data mapel & siswa dari service terkait) secara read-only.
  - **Fail-Safe & Safeguard Backend**:
    - Validasi request ketat (`sekolah_id`, `semester_id`, `tingkat` / `rombongan_belajar_id`, `jenis`, `mode`) sebelum query dijalankan.
    - Verifikasi bahwa `rombongan_belajar_id` benar-benar milik `sekolah_id` dan `semester_id` yang diminta (return `404`/`422` dengan pesan jelas jika tidak ditemukan).
    - Jika `jenis = akhir` diminta untuk semester selain genap atau tingkat yang tidak memiliki riwayat nilai akhir, tetap aman atau kembalikan pesan informatif yang jelas (tidak crash `500`).
    - Bungkus eksekusi service dengan `try { ... } catch (\Throwable $e)` yang mencatat log (`Log::error(...)`) dan mengembalikan JSON terstruktur `{ status: 'error', message: '...' }` dengan HTTP status yang sesuai agar frontend selalu bisa menampilkan pesan error yang jelas.

### C. Frontend (`resources/js/pages/admin/lihat-leger.vue`)
- **Filter & Kontrol**:
  - Pilihan **Tingkat Kelas** (10, 11, 12, dst.) — mendukung kelas akhir maupun selain kelas akhir.
  - Pilihan **Rombongan Belajar**.
  - Pilihan **Jenis Leger** (Semester Berjalan / Nilai Akhir).
  - Pilihan **Opsi Tampilan** (1: Format Fork, 2: Breakdown per Mapel) menggunakan `<VBtn>` di dalam `<div class="d-flex flex-wrap gap-2">` (bukan `VBtnToggle`).
  - Tidak ada tombol Unduh, Cetak, atau aksi mutasi apa pun.
- **Fail-Safe, Safeguard & Catch-Error UI**:
  - State `errorMessage` terpusat yang ditampilkan menggunakan `<VAlert type="error" variant="tonal" closable>` di bagian atas hasil/filter agar setiap kegagalan API (401/403/404/422/500/network error) langsung memunculkan notifikasi yang jelas ke pengguna.
  - Setiap pemanggilan `$api` dibungkus `try { ... } catch (error) { ... } finally { loading... = false }` sehingga spinner loading tidak pernah macet dan pesan error dari `error?.data?.message` atau fallback informatif selalu tampil.
  - Guard sebelum request: jika parameter wajib (`tingkat`, `rombongan_belajar_id`) kosong/tidak valid, bersihkan state tabel dengan aman tanpa mengirim request kosong.
  - Empty state informatif jika rombel belum memiliki siswa atau data nilai masih kosong.

## 3. Strategi Pengujian
1. **PHPUnit Feature Test**:
   - Akses ditolak (`403`) untuk non-admin, diizinkan (`200`) untuk role `admin`.
   - Validasi input gagal mengembalikan `422` dengan pesan error terstruktur.
   - Rombel tidak ditemukan / mismatch mengembalikan error yang jelas (bukan `500`).
   - Pengambilan data untuk kelas akhir dan selain kelas akhir pada mode `fork` dan `breakdown`.
2. **Frontend Build**:
   - `npm run build` berjalan sukses tanpa error.
