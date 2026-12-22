# Desain: Simulasi / Prediksi Eligible per Angkatan (What-If)

**Tanggal:** 2026-12-22  
**Branch:** `lokal/erapor-sekolah`

## 1. Tujuan
Menyediakan halaman simulasi *what-if* 100% *read-only* bagi Administrator dan Waka Kurikulum untuk membandingkan kondisi **Sebelum vs Sesudah** secara berdampingan ketika:
- Persentase kuota akreditasi / pembulatan / bonus `+5% e-Rapor` diubah.
- Rata-rata nilai semester berikutnya diprediksi naik/turun secara global atau per siswa (*override*).

## 2. Arsitektur (Pendekatan A — Client-Side Engine)
Memanfaatkan endpoint read-only yang sudah ada (`GET /api/rekap-eligible`, `/opsi`, `/data`) tanpa endpoint backend baru dan tanpa menulis ke database.

- `resources/js/utils/simulasiEligible.js` — fungsi murni `hitungSimulasi(...)`
- `resources/js/components/SimulasiEligiblePanel.vue` — UI simulasi bersama Admin & Waka
- `resources/js/pages/simulasi-eligible.vue` (`subject: 'Administrator'`)
- `resources/js/pages/monitoring/simulasi-eligible.vue` (`subject: 'Waka'`)
- Menu **Simulasi Eligible** pada `lihat-leger.js` dan `wakakur.js` (vertikal & horizontal).

## 3. Verifikasi
- Smoke test Node.js pada `resources/js/utils/simulasiEligible.js` (kuota, delta peringkat, naik/turun status, override per siswa).
- `npm run build` sukses tanpa error.
- Full `php artisan test` lolos (clear cache sebelum test, rebuild cache sesudah).
