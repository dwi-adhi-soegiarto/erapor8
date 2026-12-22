<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Dashboard Kesiapan Rapor & Checklist Pra-Cetak per rombel reguler.
 * Mengecek:
 * - Nilai Akhir Mapel (pembelajaran induk)
 * - Deskripsi / Capaian Kompetensi (`deskripsi_mata_pelajaran`)
 * - PKL belum di-generate ke Nilai Akhir (`nilai_pkl` ada, `nilai_akhir` 800001000 belum ada)
 * - Catatan Wali Kelas (`catatan_wali`)
 * - Ketidakhadiran / Absensi (`absensi`)
 */
class KesiapanRaporService
{
    private const MAPEL_PKL_ID = 800001000;

    public function ringkasanSekolah(string $sekolahId, string $semesterId, ?int $tingkat = null, ?string $status = null): array
    {
        return $this->hitung($sekolahId, $semesterId, $tingkat, $status, null);
    }

    public function untukWalas(string $sekolahId, string $semesterId, string $guruId): array
    {
        return $this->hitung($sekolahId, $semesterId, null, null, $guruId);
    }

    public function detailRombel(string $sekolahId, string $rombonganBelajarId): ?array
    {
        $rombel = DB::table('rombongan_belajar as r')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'r.guru_id')
            ->leftJoin('jurusan_sp as j', 'j.jurusan_sp_id', '=', 'r.jurusan_sp_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.rombongan_belajar_id', $rombonganBelajarId)
            ->whereNull('r.deleted_at')
            ->first([
                'r.rombongan_belajar_id',
                'r.nama',
                'r.tingkat',
                'r.semester_id',
                'g.nama as nama_walas',
                'j.nama_jurusan_sp as nama_jurusan',
            ]);

        if (! $rombel) {
            return null;
        }

        $jumlahSiswa = DB::table('anggota_rombel')
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->whereNull('deleted_at')
            ->count();

        $pembelajaran = DB::table('pembelajaran as p')
            ->leftJoin('guru as g1', 'g1.guru_id', '=', 'p.guru_id')
            ->leftJoin('guru as g2', 'g2.guru_id', '=', 'p.guru_pengajar_id')
            ->where('p.rombongan_belajar_id', $rombonganBelajarId)
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('p.deleted_at')
            ->orderBy('p.kelompok_id')
            ->orderBy('p.no_urut')
            ->get([
                'p.pembelajaran_id',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'g1.nama as guru_dapodik',
                'g2.nama as guru_pengajar',
            ]);

        $pIds = $pembelajaran->pluck('pembelajaran_id')->all();
        $nilaiCountByP = $pIds
            ? DB::table('nilai_akhir as n')
                ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
                ->whereIn('n.pembelajaran_id', $pIds)
                ->where('a.rombongan_belajar_id', $rombonganBelajarId)
                ->whereIn('n.kompetensi_id', [1, 2, 4])
                ->whereNull('n.deleted_at')
                ->whereNull('a.deleted_at')
                ->select('n.pembelajaran_id', DB::raw('COUNT(DISTINCT n.anggota_rombel_id) as cnt'))
                ->groupBy('n.pembelajaran_id')
                ->pluck('cnt', 'pembelajaran_id')
                ->all()
            : [];

        $deskCountByP = $pIds
            ? DB::table('deskripsi_mata_pelajaran as d')
                ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'd.anggota_rombel_id')
                ->whereIn('d.pembelajaran_id', $pIds)
                ->where('a.rombongan_belajar_id', $rombonganBelajarId)
                ->whereNull('d.deleted_at')
                ->whereNull('a.deleted_at')
                ->select('d.pembelajaran_id', DB::raw('COUNT(DISTINCT d.anggota_rombel_id) as cnt'))
                ->groupBy('d.pembelajaran_id')
                ->pluck('cnt', 'pembelajaran_id')
                ->all()
            : [];

        $mapel = $pembelajaran->map(function ($p) use ($jumlahSiswa, $nilaiCountByP, $deskCountByP) {
            $nilai = (int) ($nilaiCountByP[$p->pembelajaran_id] ?? 0);
            $desk = (int) ($deskCountByP[$p->pembelajaran_id] ?? 0);

            return [
                'pembelajaran_id' => $p->pembelajaran_id,
                'mata_pelajaran_id' => (int) $p->mata_pelajaran_id,
                'nama_mata_pelajaran' => $p->nama_mata_pelajaran,
                'guru' => $p->guru_pengajar ?: ($p->guru_dapodik ?: '-'),
                'target_siswa' => $jumlahSiswa,
                'nilai_terisi' => $nilai,
                'deskripsi_terisi' => $desk,
                'selesai' => $jumlahSiswa > 0 && $nilai >= $jumlahSiswa && $desk >= $jumlahSiswa,
            ];
        })->values()->all();

        return [
            'rombel' => $rombel,
            'jumlah_siswa' => $jumlahSiswa,
            'mapel' => $mapel,
        ];
    }

    private function hitung(string $sekolahId, string $semesterId, ?int $tingkat, ?string $status, ?string $guruId): array
    {
        $query = DB::table('rombongan_belajar as r')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'r.guru_id')
            ->leftJoin('jurusan_sp as j', 'j.jurusan_sp_id', '=', 'r.jurusan_sp_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('r.deleted_at');

        if ($tingkat) {
            $query->where('r.tingkat', $tingkat);
        }
        if ($guruId) {
            $query->where('r.guru_id', $guruId);
        }

        $rombels = $query
            ->orderBy('r.tingkat')
            ->orderBy('r.nama')
            ->get([
                'r.rombongan_belajar_id',
                'r.nama',
                'r.tingkat',
                'r.guru_id',
                'g.nama as nama_walas',
                'j.nama_jurusan_sp as nama_jurusan',
            ]);

        $rombelIds = $rombels->pluck('rombongan_belajar_id')->all();
        if (empty($rombelIds)) {
            return [
                'semester_id' => $semesterId,
                'ringkasan' => [
                    'total_rombel' => 0,
                    'siap_cetak' => 0,
                    'belum_siap' => 0,
                    'rombel_pkl_belum_generate' => 0,
                    'total_pkl_belum_generate' => 0,
                ],
                'rombel' => [],
            ];
        }

        $siswaByRombel = DB::table('anggota_rombel')
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->whereNull('deleted_at')
            ->select('rombongan_belajar_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        $mapelByRombel = DB::table('pembelajaran')
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->whereNull('induk_pembelajaran_id')
            ->whereNotNull('kelompok_id')
            ->whereNotNull('no_urut')
            ->whereNull('deleted_at')
            ->select('rombongan_belajar_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        $nilaiTerisiByRombel = DB::table('nilai_akhir as n')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
            ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereColumn('p.rombongan_belajar_id', 'a.rombongan_belajar_id')
            ->whereIn('n.kompetensi_id', [1, 2, 4])
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('n.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->select('a.rombongan_belajar_id', DB::raw('COUNT(DISTINCT n.anggota_rombel_id || \'|\' || n.pembelajaran_id) as cnt'))
            ->groupBy('a.rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        $deskTerisiByRombel = DB::table('deskripsi_mata_pelajaran as d')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'd.anggota_rombel_id')
            ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'd.pembelajaran_id')
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereColumn('p.rombongan_belajar_id', 'a.rombongan_belajar_id')
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('d.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->select('a.rombongan_belajar_id', DB::raw('COUNT(DISTINCT d.anggota_rombel_id || \'|\' || d.pembelajaran_id) as cnt'))
            ->groupBy('a.rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        $catatanByRombel = DB::table('catatan_wali as c')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'c.anggota_rombel_id')
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereNull('c.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNotNull('c.uraian_deskripsi')
            ->select('a.rombongan_belajar_id', DB::raw('COUNT(DISTINCT c.anggota_rombel_id) as cnt'))
            ->groupBy('a.rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        $absensiByRombel = DB::table('absensi as ab')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'ab.anggota_rombel_id')
            ->whereIn('a.rombongan_belajar_id', $rombelIds)
            ->whereNull('ab.deleted_at')
            ->whereNull('a.deleted_at')
            ->select('a.rombongan_belajar_id', DB::raw('COUNT(DISTINCT ab.anggota_rombel_id) as cnt'))
            ->groupBy('a.rombongan_belajar_id')
            ->pluck('cnt', 'rombongan_belajar_id')
            ->all();

        // Hitung siswa aktif rombel yang punya nilai_pkl di semester ini namun belum punya nilai_akhir 800001000
        $pklSiswaRows = DB::table('nilai_pkl as np')
            ->join('praktik_kerja_lapangan as pkl', 'pkl.pkl_id', '=', 'np.pkl_id')
            ->join('anggota_rombel as a', function ($join) {
                $join->on('a.peserta_didik_id', '=', 'np.peserta_didik_id')
                    ->on('a.rombongan_belajar_id', '=', 'pkl.rombongan_belajar_id');
            })
            ->whereIn('pkl.rombongan_belajar_id', $rombelIds)
            ->where('pkl.semester_id', $semesterId)
            ->whereNotNull('np.nilai')
            ->whereNull('a.deleted_at')
            ->select('pkl.rombongan_belajar_id', 'np.peserta_didik_id')
            ->distinct()
            ->get();

        $pklGeneratedKeys = [];
        if ($pklSiswaRows->isNotEmpty()) {
            $genRows = DB::table('nilai_akhir as n')
                ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
                ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
                ->whereIn('a.rombongan_belajar_id', $rombelIds)
                ->where('p.mata_pelajaran_id', self::MAPEL_PKL_ID)
                ->whereNull('n.deleted_at')
                ->whereNull('a.deleted_at')
                ->whereNull('p.deleted_at')
                ->select('a.rombongan_belajar_id', 'a.peserta_didik_id')
                ->distinct()
                ->get();
            foreach ($genRows as $gr) {
                $pklGeneratedKeys[$gr->rombongan_belajar_id . '|' . $gr->peserta_didik_id] = true;
            }
        }

        $pklBelumGenByRombel = [];
        $pklTotalByRombel = [];
        foreach ($pklSiswaRows as $pr) {
            $rId = $pr->rombongan_belajar_id;
            $pklTotalByRombel[$rId] = ($pklTotalByRombel[$rId] ?? 0) + 1;
            if (! isset($pklGeneratedKeys[$rId . '|' . $pr->peserta_didik_id])) {
                $pklBelumGenByRombel[$rId] = ($pklBelumGenByRombel[$rId] ?? 0) + 1;
            }
        }

        $hasilRombel = [];
        $siapCetak = 0;
        $belumSiap = 0;
        $rombelPklBelumGen = 0;
        $totalPklBelumGen = 0;

        foreach ($rombels as $r) {
            $rId = $r->rombongan_belajar_id;
            $jumlahSiswa = (int) ($siswaByRombel[$rId] ?? 0);
            $jumlahMapel = (int) ($mapelByRombel[$rId] ?? 0);
            $targetNilai = $jumlahSiswa * $jumlahMapel;

            $nilaiTerisi = (int) ($nilaiTerisiByRombel[$rId] ?? 0);
            $deskTerisi = (int) ($deskTerisiByRombel[$rId] ?? 0);
            $catatanTerisi = (int) ($catatanByRombel[$rId] ?? 0);
            $absensiTerisi = (int) ($absensiByRombel[$rId] ?? 0);
            $pklTotal = (int) ($pklTotalByRombel[$rId] ?? 0);
            $pklBelumGen = (int) ($pklBelumGenByRombel[$rId] ?? 0);

            $kurang = [];
            if ($targetNilai > 0 && $nilaiTerisi < $targetNilai) {
                $kurang[] = 'Nilai Akhir Mapel';
            }
            if ($nilaiTerisi > 0 && $deskTerisi < $nilaiTerisi) {
                $kurang[] = 'Deskripsi / Capaian';
            }
            if ($pklBelumGen > 0) {
                $kurang[] = "PKL Belum Generate ({$pklBelumGen} siswa)";
            }
            if ($jumlahSiswa > 0 && $catatanTerisi < $jumlahSiswa) {
                $kurang[] = 'Catatan Wali Kelas';
            }
            if ($jumlahSiswa > 0 && $absensiTerisi < $jumlahSiswa) {
                $kurang[] = 'Absensi';
            }

            $isSiap = $jumlahSiswa > 0 && empty($kurang);
            if ($isSiap) {
                $siapCetak++;
            } else {
                $belumSiap++;
            }
            if ($pklBelumGen > 0) {
                $rombelPklBelumGen++;
                $totalPklBelumGen += $pklBelumGen;
            }

            $hasilRombel[] = [
                'rombongan_belajar_id' => $rId,
                'nama' => $r->nama,
                'tingkat' => (int) $r->tingkat,
                'nama_walas' => $r->nama_walas ?? '-',
                'nama_jurusan' => $r->nama_jurusan ?? '-',
                'jumlah_siswa' => $jumlahSiswa,
                'jumlah_mapel' => $jumlahMapel,
                'nilai_akhir' => ['terisi' => $nilaiTerisi, 'target' => $targetNilai],
                'deskripsi' => ['terisi' => $deskTerisi, 'target' => $nilaiTerisi],
                'catatan_wali' => ['terisi' => $catatanTerisi, 'target' => $jumlahSiswa],
                'absensi' => ['terisi' => $absensiTerisi, 'target' => $jumlahSiswa],
                'pkl_total' => $pklTotal,
                'pkl_belum_generate' => $pklBelumGen,
                'kurang' => $kurang,
                'siap_cetak' => $isSiap,
            ];
        }

        if ($status === 'siap') {
            $hasilRombel = array_values(array_filter($hasilRombel, fn ($x) => $x['siap_cetak']));
        } elseif ($status === 'belum_siap') {
            $hasilRombel = array_values(array_filter($hasilRombel, fn ($x) => ! $x['siap_cetak']));
        } elseif ($status === 'pkl_belum_generate') {
            $hasilRombel = array_values(array_filter($hasilRombel, fn ($x) => $x['pkl_belum_generate'] > 0));
        }

        return [
            'semester_id' => $semesterId,
            'ringkasan' => [
                'total_rombel' => count($rombels),
                'siap_cetak' => $siapCetak,
                'belum_siap' => $belumSiap,
                'rombel_pkl_belum_generate' => $rombelPklBelumGen,
                'total_pkl_belum_generate' => $totalPklBelumGen,
            ],
            'rombel' => $hasilRombel,
        ];
    }
}
