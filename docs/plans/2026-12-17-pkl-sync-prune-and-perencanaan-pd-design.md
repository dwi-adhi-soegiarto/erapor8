# Design: Auto-Prune DUDI Sync (Mou & AktPd) & Manajemen Siswa Satuan pada Perencanaan PKL

## Konteks
Sebelumnya telah diterapkan auto-prune untuk `AnggotaAktPd` dan `BimbingPd` di dalam `akt_pd` saat sinkronisasi Dapodik. Namun masih ada dua celah di lapangan:
1. Jika satu `akt_pd` atau `mou` dihapus total di Dapodik dan diganti yang baru, baris `AktPd`/`Mou` lama di eRapor tetap aktif (`deleted_at = NULL`).
2. Jika guru sudah membuat Perencanaan PKL sebelum ada pemindahan/penambahan siswa di Dapodik, `pd_pkl` lama tidak otomatis menyesuaikan, dan di UI Perencanaan PKL guru tidak bisa melihat daftar siswa, menghapus siswa satuan, atau menarik siswa baru tanpa menghapus seluruh perencanaan DUDI.

## Desain

### Bagian A: Auto-Prune `Mou` & `AktPd` saat Sinkronisasi Dapodik
- Pada `simpan_dudi()` di `app/Helpers/functions.php` dan `Dapodik::simpan_dudi()` di `app/Console/Commands/Dapodik.php`, ekstrak helper bersama `sync_dudi_mou_and_akt_pd($dudi_payload, string $sekolah_id)`:
  - Sinkronisasi `Mou` per `dudi_id`, lalu jika properti `mou` dikirim dalam payload, soft-delete `Mou` milik `dudi_id` tersebut yang tidak ada di `$dudi_payload->mou`.
  - Sinkronisasi `AktPd` per `mou_id`, lalu jika properti `akt_pd` dikirim dalam payload, soft-delete `AktPd` milik `mou_id` tersebut yang tidak ada di `$mou->akt_pd`.
  - Tetap memanggil `sync_akt_pd_anggota_and_bimbing($akt_pd, $sekolah_id)` untuk masing-masing `akt_pd`.
- Tidak menghapus `praktik_kerja_lapangan`, `pd_pkl`, maupun `nilai_pkl` yang sudah ada agar data nilai tidak hilang diam-diam saat sinkronisasi.

### Bagian B: Manajemen Siswa Satuan & Tarik Siswa Baru di Modal Detil Perencanaan PKL
- **Backend (`PklController.php`):**
  - `get_detil()` (POST `/api/pkl/get-detil` dengan `pkl_id`):
    - Mengembalikan `pd_pkl` yang memuat `peserta_didik` (`peserta_didik_id`, `nama`, `nisn`), jumlah `nilai_pkl` untuk `pkl_id` tersebut, dan flag `ada_di_dapodik` (berdasarkan apakah `peserta_didik_id` aktif di `anggota_akt_pd` untuk `akt_pd_id` perencanaan terkait).
    - Mengembalikan `siswa_baru_dapodik`: daftar siswa aktif di `anggota_akt_pd` untuk `akt_pd_id` & `rombongan_belajar_id` terkait yang belum ada di `pd_pkl` untuk `pkl_id` tersebut.
  - `save()` (`POST /api/pkl/save`):
    - `aksi == 'hapus-pd'`: memvalidasi `pkl_id` dan `peserta_didik_id`, lalu dalam `DB::transaction` menghapus `NilaiPkl`, `AbsensiPkl`, dan `PdPkl` untuk pasangan `(pkl_id, peserta_didik_id)` tersebut saja.
    - `aksi == 'sync-pd'`: memvalidasi `pkl_id`, mengambil siswa aktif di `anggota_akt_pd` untuk `akt_pd_id` & `rombongan_belajar_id` terkait yang belum ada di `pd_pkl`, lalu memanggil `PdPkl::firstOrCreate(...)` untuk masing-masing siswa baru dan mengembalikan jumlah siswa yang ditambahkan.
- **Frontend (`resources/js/pages/pkl/perencanaan.vue`):**
  - Di modal **Detil** (`form.aksi == 'detil'`):
    - Menampilkan tabel **Daftar Peserta Didik** di bawah Tujuan Pembelajaran (No, Nama, NISN, Status Dapodik, Aksi Hapus).
    - Jika `ada_di_dapodik === false`, tampilkan chip peringatan `Sudah dihapus di Dapodik`.
    - Tombol **Hapus** per siswa memicu konfirmasi (menyebutkan jika siswa sudah memiliki `nilai_pkl_count > 0`) lalu memanggil `POST /api/pkl/save` dengan `aksi: 'hapus-pd'` dan me-refresh detil & tabel utama.
    - Jika `siswa_baru_dapodik.length > 0`, tampilkan banner info + tombol **Tarik X Siswa Baru dari Dapodik** yang memanggil `POST /api/pkl/save` dengan `aksi: 'sync-pd'` dan me-refresh detil & tabel utama.
