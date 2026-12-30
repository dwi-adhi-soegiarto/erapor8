# Monitoring Usia Peserta Didik (Admin-Only) Plan

**Goal:** Menambahkan sub-menu Monitoring → Usia Peserta Didik khusus akun Administrator dengan notifikasi otomatis (banner, highlight baris, dan badge sidebar) jika usia siswa > 20 tahun, menampilkan data siswa, usia eksak, dan kelas.

**Architecture:** `UsiaSiswaService` menghitung usia berbasis `tanggal_lahir` vs `ref_date` (default hari ini, strictly `$dob->addYears(20)->lt($refDate)`). `UsiaSiswaController` menjaga akses ketat role `admin` dan scope `sekolah_id`. Frontend memakai halaman Vue file-based `resources/js/pages/monitoring/usia-siswa.vue` dan badge dinamis di `DefaultLayoutWithVerticalNav.vue`.

**Tasks:**
1. `app/Services/UsiaSiswaService.php` — query siswa aktif (`jenis_rombel = 1`, exclude `pd_keluar`), hitung usia & summary, method `countOver20()`.
2. `app/Http/Controllers/UsiaSiswaController.php` + `routes/api.php` — `GET /api/monitoring/usia-siswa` & `GET /api/monitoring/usia-siswa/count`.
3. `tests/Feature/UsiaSiswaTest.php` — uji otorisasi `403`, isolasi sekolah, boundary usia 20 tahun, `pd_keluar`, `missing_dob`, filter & count.
4. `resources/js/navigation/vertical/lihat-leger.js` + `resources/js/layouts/components/DefaultLayoutWithVerticalNav.vue` — menu & badge sidebar khusus Administrator.
5. `resources/js/pages/monitoring/usia-siswa.vue` — alert banner, 3 KPI clickable, toolbar filter, tabel dengan highlight merah & export CSV.
6. Verifikasi: `php artisan test --filter=UsiaSiswaTest`, `npm run build`, rebuild Laravel cache.
