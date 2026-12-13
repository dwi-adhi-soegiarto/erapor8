# Desain: Preservasi Fitur Custom e-Rapor SMK Saat Install Ulang & Update Upstream

**Tanggal:** 2026-12-13  
**Branch Target:** `lokal/erapor-sekolah` (`fork_pribadi`: `dwi-adhi-soegiarto/erapor8.git`)  
**Pendekatan:** Hybrid Git Fork + Script Otomasi Lokal & Patch Bundle (`.zip`)

---

## 1. Tujuan & Batasan

Menjaga seluruh fitur custom yang dikembangkan di `C:\eRaporSMK\dataweb` agar tidak hilang maupun tertimpa ketika:
1. Melakukan install ulang e-Rapor SMK menggunakan installer `.exe` resmi Windows atau setup di PC/server baru.
2. Melakukan update kode resmi dari upstream (`eraporsmk/erapor8.git` branch `main`).

**Batasan utama:**
- Tidak pernah menimpa `.env`, folder `storage/`, atau database lokal (PostgreSQL/SQLite).
- Mendukung mesin target yang memiliki Node.js + Composer maupun yang tidak memiliki Node.js (melalui paket aset `public/build` di dalam `.zip`).
- Tidak meng-commit `public/build` ke repository Git agar tidak memicu *merge conflict* atau pembengkakan repo.

---

## 2. Arsitektur Komponen

### A. Struktur Remote & Branch Git
- `origin` (`https://github.com/eraporsmk/erapor8.git`): hanya digunakan untuk `git fetch origin` (read-only). Dilarang menjalankan `git pull origin main` langsung atau `git push origin`.
- `fork_pribadi` (`https://github.com/dwi-adhi-soegiarto/erapor8.git`): *source of truth* untuk branch `lokal/erapor-sekolah`.

### B. Lokasi Script
- Master script berada di `dataweb/scripts/` (terlacak di branch `lokal/erapor-sekolah`).
- Salinan operasional juga ditempatkan di luar `dataweb`, yaitu `C:\eRaporSMK\custom-tools\`, agar tetap tersedia meskipun `C:\eRaporSMK\dataweb` ditimpa oleh installer `.exe`.

### C. Tiga Script Utama
1. **`sync-upstream.ps1`** (pengganti `git pull` manual):
   - Verifikasi working tree bersih dan branch aktif = `lokal/erapor-sekolah`.
   - `git fetch origin` lalu `git merge origin/main --no-edit`.
   - Jika conflict: berhenti sebelum build/update dan tampilkan daftar file conflict.
   - **Post-merge guard:** memindai `app/Console/Commands/Version.php` untuk memastikan tidak ada perintah `git pull origin main`, `git stash`, atau `git clean` aktif hasil *auto-merge*.
   - Menjalankan `composer install --no-dev` (jika `composer.lock` berubah), `npm run build` (jika aset frontend berubah), `php artisan app:update`, dan `git push fork_pribadi lokal/erapor-sekolah`.

2. **`export-patch.ps1`** (pembuat paket overlay di mesin dev):
   - Mengambil daftar file custom terhadap `origin/main` (`git diff --name-only --diff-filter=ACMR origin/main...HEAD`).
   - Mengecualikan `.env`, `storage/`, `*.sqlite`, dan `docs/`.
   - Menjalankan `npm run build` dan mengemas file custom + `public/build/` ke `erapor-custom-patch.zip` menggunakan `tar -a -c -f` (menjaga struktur direktori penuh).
   - Menyertakan `custom-patch-info.txt` (commit hash, timestamp, serta daftar file `--diff-filter=D` bila ada).

3. **`restore-custom.ps1`** (pemulihan pasca install ulang `.exe` / setup PC baru):
   - Mem-backup `.env` terlebih dahulu dan tidak menyentuh `.env`, `storage/`, maupun database.
   - **Mode Git (default):** jika `.git` hilang/tertimpa installer, jalankan `git init`, `safe.directory`, pasang remote `origin` & `fork_pribadi`, `git fetch fork_pribadi`, backup file *untracked* yang bentrok ke `C:\eRaporSMK\custom-tools\backup_<timestamp>\`, lalu checkout `lokal/erapor-sekolah`. Lanjut `composer install --no-dev`, `npm run build` (atau ekstrak `public/build` dari `-PatchZip` jika Node.js tidak tersedia), dan `php artisan app:update`.
   - **Mode Offline (`-PatchZip <path>` tanpa Git):** ekstrak `erapor-custom-patch.zip` dengan `tar -xf` ke `dataweb` dan jalankan `php artisan app:update`.
   - Fallback binary PHP: otomatis memakai `C:\eRaporSMK\php\php.exe` jika `php` tidak ada di `PATH`.

### D. Proteksi `app/Console/Commands/Version.php`
- Menambahkan *guard* pada `prosesUpdate()` di `lokal/erapor-sekolah` agar menolak eksekusi `git pull origin main` / `git clean` / `git stash` dan mengarahkan ke `sync-upstream.ps1`.
- Dipulihkan otomatis oleh `restore-custom.ps1` jika installer `.exe` menimpa `Version.php`.

---

## 3. Strategi Verifikasi & Pengujian

1. **Syntax & Lint:** Validasi seluruh script `.ps1` dengan PowerShell AST parser dan `Version.php` dengan `php -l`.
2. **Patch Integrity:** Uji `export-patch.ps1` lalu periksa isi zip via `tar -tf` untuk memastikan struktur folder utuh dan bebas dari `.env` / `storage/` / `*.sqlite`.
3. **Simulasi Restore & Sync:** Uji `restore-custom.ps1` (Mode Git tanpa `.git` dan Mode `-PatchZip`) serta `sync-upstream.ps1` pada folder salinan dummy berisi `.env` untuk memastikan `.env` tetap utuh dan seluruh file custom pulih sesuai `lokal/erapor-sekolah`.
