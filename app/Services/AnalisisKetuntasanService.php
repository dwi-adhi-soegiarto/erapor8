<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class AnalisisKetuntasanService
{
    public function hitung(
        string $sekolahId,
        string $semesterId,
        float $batas = 75.0,
        ?int $tingkat = null,
        ?string $search = null,
        array $batasMapel = [],
    ): array {
        $batas = max(0.0, min(100.0, $batas));
        $normalizedBatasMapel = [];
        foreach ($batasMapel as $mapelName => $val) {
            $key = mb_strtolower(trim((string) $mapelName));
            if ($key !== '' && is_numeric($val)) {
                $normalizedBatasMapel[$key] = max(0.0, min(100.0, (float) $val));
            }
        }

        $query = DB::table('pembelajaran as p')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'p.guru_id')
            ->leftJoin('guru as gp', 'gp.guru_id', '=', 'p.guru_pengajar_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut');

        if ($tingkat !== null && $tingkat > 0) {
            $query->where('r.tingkat', $tingkat);
        }

        if ($search !== null && trim($search) !== '') {
            $needle = '%'.mb_strtolower(trim($search)).'%';
            $query->where(function ($q) use ($needle) {
                $q->whereRaw('LOWER(p.nama_mata_pelajaran) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(r.nama) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(g.nama, \'\')) LIKE ?', [$needle])
                    ->orWhereRaw('LOWER(COALESCE(gp.nama, \'\')) LIKE ?', [$needle]);
            });
        }

        $pembelajaranRows = $query
            ->orderBy('r.tingkat')
            ->orderBy('r.nama')
            ->orderBy('p.kelompok_id')
            ->orderBy('p.no_urut')
            ->get([
                'p.pembelajaran_id',
                'p.nama_mata_pelajaran',
                'r.rombongan_belajar_id',
                'r.nama as nama_rombel',
                'r.tingkat',
                'r.jenis_rombel',
                'g.nama as nama_guru',
                'gp.nama as nama_pengajar',
            ]);

        if ($pembelajaranRows->isEmpty()) {
            return [
                'semester_id' => $semesterId,
                'batas' => $batas,
                'summary' => [
                    'total_pembelajaran' => 0,
                    'total_nilai' => 0,
                    'rata_rata_sekolah' => 0,
                    'total_tuntas' => 0,
                    'total_belum_tuntas' => 0,
                    'persen_tuntas' => 0,
                ],
                'data' => [],
            ];
        }

        $pembIds = $pembelajaranRows->pluck('pembelajaran_id')->all();

        $nilaiRows = DB::table('nilai_akhir')
            ->whereIn('pembelajaran_id', $pembIds)
            ->whereIn('kompetensi_id', [1, 4])
            ->whereNull('deleted_at')
            ->get(['pembelajaran_id', 'anggota_rombel_id', 'nilai']);

        $nilaiByPemb = [];
        foreach ($nilaiRows as $n) {
            if (!is_numeric($n->nilai)) {
                continue;
            }
            $nilaiByPemb[$n->pembelajaran_id][$n->anggota_rombel_id] = (float) $n->nilai;
        }

        $rows = [];
        $sumAll = 0.0;
        $countAll = 0;
        $tuntasAll = 0;
        $belumAll = 0;

        foreach ($pembelajaranRows as $p) {
            $scores = array_values($nilaiByPemb[$p->pembelajaran_id] ?? []);
            $jumlah = count($scores);
            if ($jumlah === 0) {
                continue;
            }

            $sum = array_sum($scores);
            $avg = round($sum / $jumlah, 2);
            $min = round(min($scores), 2);
            $max = round(max($scores), 2);

            $mapelKey = mb_strtolower(trim((string) $p->nama_mata_pelajaran));
            $isOverride = array_key_exists($mapelKey, $normalizedBatasMapel);
            $rowBatas = $isOverride ? $normalizedBatasMapel[$mapelKey] : $batas;

            $tuntas = 0;
            $bLt70 = 0;
            $b7079 = 0;
            $b8089 = 0;
            $b90100 = 0;

            foreach ($scores as $s) {
                if ($s >= $rowBatas) {
                    $tuntas++;
                }
                if ($s < 70) {
                    $bLt70++;
                } elseif ($s < 80) {
                    $b7079++;
                } elseif ($s < 90) {
                    $b8089++;
                } else {
                    $b90100++;
                }
            }

            $belum = $jumlah - $tuntas;
            $persen = round(($tuntas / $jumlah) * 100, 1);

            $sumAll += $sum;
            $countAll += $jumlah;
            $tuntasAll += $tuntas;
            $belumAll += $belum;

            $rows[] = [
                'pembelajaran_id' => $p->pembelajaran_id,
                'nama_mapel' => $p->nama_mata_pelajaran,
                'nama_guru' => $p->nama_pengajar ?: ($p->nama_guru ?: '-'),
                'nama_rombel' => $p->nama_rombel,
                'tingkat' => $p->tingkat,
                'is_pilihan' => ((int) $p->jenis_rombel) === 16,
                'jumlah_siswa' => $jumlah,
                'rata_rata' => $avg,
                'tertinggi' => $max,
                'terendah' => $min,
                'tuntas' => $tuntas,
                'belum_tuntas' => $belum,
                'persen_tuntas' => $persen,
                'batas' => $rowBatas,
                'is_batas_override' => $isOverride,
                'bucket_lt_70' => $bLt70,
                'bucket_70_79' => $b7079,
                'bucket_80_89' => $b8089,
                'bucket_90_100' => $b90100,
            ];
        }

        usort($rows, function ($a, $b) {
            if ($a['persen_tuntas'] !== $b['persen_tuntas']) {
                return $a['persen_tuntas'] <=> $b['persen_tuntas'];
            }

            return strcmp((string) $a['nama_mapel'], (string) $b['nama_mapel']);
        });

        return [
            'semester_id' => $semesterId,
            'batas' => $batas,
            'summary' => [
                'total_pembelajaran' => count($rows),
                'total_nilai' => $countAll,
                'rata_rata_sekolah' => $countAll > 0 ? round($sumAll / $countAll, 2) : 0,
                'total_tuntas' => $tuntasAll,
                'total_belum_tuntas' => $belumAll,
                'persen_tuntas' => $countAll > 0 ? round(($tuntasAll / $countAll) * 100, 1) : 0,
            ],
            'data' => $rows,
        ];
    }
}
