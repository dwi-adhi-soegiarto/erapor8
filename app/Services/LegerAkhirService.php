<?php

namespace App\Services;

use App\Models\AnggotaRombel;
use App\Models\NilaiAkhir;
use App\Models\NilaiPkl;
use App\Models\NilaiUkk;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Models\TranskripNilaiManual;
use Illuminate\Support\Facades\DB;

class LegerAkhirService
{
    /**
     * Mata pelajaran ID khusus PKL di eRapor SMK yang disajikan pada kolom PKL terpisah.
     */
    private const MAPEL_PKL_ID = '800001000';

    /**
     * Mengambil dan mengagregasi Leger Nilai Akhir (Kelas 10-12) untuk satu rombel kelas 12.
     */
    public function getLeggerAkhir(string $rombonganBelajarId, string $sekolahId, string $semesterId): array
    {
        $rombel = RombonganBelajar::with(['sekolah', 'kurikulum', 'wali_kelas'])
            ->findOrFail($rombonganBelajarId);
        $semester = Semester::find($semesterId);

        $siswaRecords = PesertaDidik::whereHas('anggota_rombel', function ($query) use ($rombonganBelajarId) {
            $query->where('rombongan_belajar_id', $rombonganBelajarId);
        })->orderByRaw('LOWER(nama) ASC')->get();

        $pdIds = $siswaRecords->pluck('peserta_didik_id')->all();
        if (empty($pdIds)) {
            return [
                'rombel' => $rombel,
                'tahun_ajaran' => $semester?->nama ?? '-',
                'semesters' => [],
                'max_semester_count' => 0,
                'mapel_list' => [],
                'shared_mapel_warnings' => [],
                'siswa_list' => [],
            ];
        }

        // Ambil riwayat anggota_rombel reguler (1) & pilihan (16) lintas tingkat 10-12
        $anggotaHistory = AnggotaRombel::query()
            ->whereIn('peserta_didik_id', $pdIds)
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', '<=', $semesterId)
            ->whereHas('rombongan_belajar', function ($query) {
                $query->whereIn('jenis_rombel', [1, 16])
                    ->whereIn('tingkat', [10, 11, 12]);
            })
            ->get(['anggota_rombel_id', 'peserta_didik_id', 'semester_id']);

        $allSemesterIds = $anggotaHistory->pluck('semester_id')->unique()->sort()->values()->all();
        $semesterModels = Semester::whereIn('semester_id', $allSemesterIds)->get()->keyBy('semester_id');

        $semesters = [];
        foreach ($allSemesterIds as $idx => $semId) {
            $semesters[] = [
                'semester_id' => (string) $semId,
                'label' => 'Sem ' . ($idx + 1),
                'nama' => $semesterModels->get($semId)?->nama ?? (string) $semId,
            ];
        }

        $anggotaIds = $anggotaHistory->pluck('anggota_rombel_id')->all();
        $anggotaToPd = $anggotaHistory->pluck('peserta_didik_id', 'anggota_rombel_id')->all();
        $anggotaToSem = $anggotaHistory->pluck('semester_id', 'anggota_rombel_id')->all();

        $nilaiAkhirRows = NilaiAkhir::query()
            ->whereIn('anggota_rombel_id', $anggotaIds)
            ->whereIn('kompetensi_id', [1, 2, 4])
            ->whereHas('pembelajaran', function ($query) {
                $query->whereNotNull('kelompok_id')
                    ->whereNotNull('no_urut')
                    ->whereNull('induk_pembelajaran_id')
                    ->where('mata_pelajaran_id', '!=', self::MAPEL_PKL_ID);
            })
            ->with([
                'pembelajaran:pembelajaran_id,rombongan_belajar_id,mata_pelajaran_id,nama_mata_pelajaran,kelompok_id,no_urut',
                'pembelajaran.rombongan_belajar:rombongan_belajar_id,jenis_rombel',
            ])
            ->get();

        $entries = [];
        foreach ($nilaiAkhirRows as $row) {
            $pembelajaran = $row->pembelajaran;
            $pdId = $anggotaToPd[$row->anggota_rombel_id] ?? null;
            $semId = $anggotaToSem[$row->anggota_rombel_id] ?? null;
            if (! $pembelajaran || ! $pdId || ! $semId) {
                continue;
            }

            $entries[] = [
                'peserta_didik_id' => $pdId,
                'semester_id' => (string) $semId,
                'mata_pelajaran_id' => (string) $pembelajaran->mata_pelajaran_id,
                'nama_mata_pelajaran' => (string) $pembelajaran->nama_mata_pelajaran,
                'kelompok_id' => (int) $pembelajaran->kelompok_id,
                'no_urut' => (int) $pembelajaran->no_urut,
                'jenis_rombel' => (int) ($pembelajaran->rombongan_belajar?->jenis_rombel ?? 1),
                'kompetensi_id' => (int) $row->kompetensi_id,
                'nilai' => (float) $row->nilai,
            ];
        }

        $collected = $this->collectMapelAndScores($entries);
        $mapelList = $collected['mapel_list'];
        $rawScores = $collected['raw_scores'];
        $sharedMapelWarnings = $collected['shared_mapel_warnings'];

        // Ambil nilai PKL dan UKK secara batch
        $pklByPd = NilaiPkl::whereIn('peserta_didik_id', $pdIds)
            ->get(['peserta_didik_id', 'nilai'])
            ->groupBy('peserta_didik_id');

        $ukkByPd = NilaiUkk::whereIn('peserta_didik_id', $pdIds)
            ->get(['peserta_didik_id', 'nilai'])
            ->groupBy('peserta_didik_id');

        $semesterIdsByPd = [];
        foreach ($anggotaHistory as $ar) {
            $semesterIdsByPd[$ar->peserta_didik_id][(string) $ar->semester_id] = true;
        }

        $students = [];
        foreach ($siswaRecords as $siswa) {
            $pdId = $siswa->peserta_didik_id;
            $scores = $this->resolveRawScores($rawScores[$pdId] ?? []);

            $pklRows = $pklByPd->get($pdId);
            $nilaiPkl = ($pklRows && $pklRows->isNotEmpty())
                ? round((float) $pklRows->avg('nilai'), 2)
                : null;

            $ukkRows = $ukkByPd->get($pdId);
            $nilaiUkk = ($ukkRows && $ukkRows->isNotEmpty())
                ? round((float) $ukkRows->avg('nilai'), 2)
                : null;

            $students[] = [
                'peserta_didik_id' => $pdId,
                'nama' => $siswa->nama,
                'nisn' => $siswa->nisn,
                'semester_ids' => array_keys($semesterIdsByPd[$pdId] ?? []),
                'scores' => $scores,
                'nilai_pkl' => $nilaiPkl,
                'nilai_ukk' => $nilaiUkk,
            ];
        }

        $aggregated = $this->aggregateLeggerData($students, $semesters, $mapelList);

        return [
            'rombel' => $rombel,
            'tahun_ajaran' => $semester?->nama ?? '-',
            'semesters' => $semesters,
            'max_semester_count' => $aggregated['max_semester_count'],
            'mapel_list' => $mapelList,
            'shared_mapel_warnings' => $sharedMapelWarnings,
            'siswa_list' => $aggregated['siswa_list'],
        ];
    }

    /**
     * Mengelompokkan nilai mentah dengan pengaman pemisahan mapel pilihan (jenis_rombel 16)
     * agar tidak tertimpa oleh mata_pelajaran_id induk (mis. Informatika) dan tetap menggabungkan
     * mapel pilihan bernama sama lintas semester.
     */
    public function collectMapelAndScores(iterable $entries): array
    {
        $mapelCatalog = [];
        $catalogLatestSemester = [];
        $rawScores = [];
        $namesByRawMapelId = [];
        $pilihanStats = [];

        foreach ($entries as $entry) {
            $rawMapelId = (string) ($entry['mata_pelajaran_id'] ?? '');
            $namaMapel = trim((string) ($entry['nama_mata_pelajaran'] ?? ''));
            $normalizedName = mb_strtolower(preg_replace('/\s+/', ' ', $namaMapel) ?? $namaMapel);
            $jenisRombel = (int) ($entry['jenis_rombel'] ?? 1);
            $semId = (string) ($entry['semester_id'] ?? '');

            $mapelKey = $jenisRombel === 16 && $normalizedName !== ''
                ? 'pilihan:' . $normalizedName
                : $rawMapelId;

            if ($rawMapelId !== '' && $namaMapel !== '') {
                $namesByRawMapelId[$rawMapelId][$normalizedName] = $namaMapel;
            }

            if (! isset($mapelCatalog[$mapelKey]) || ($semId !== '' && $semId > ($catalogLatestSemester[$mapelKey] ?? ''))) {
                $mapelCatalog[$mapelKey] = [
                    'mata_pelajaran_id' => $mapelKey,
                    'raw_mata_pelajaran_id' => $rawMapelId,
                    'nama_mata_pelajaran' => preg_replace('/\s+/', ' ', $namaMapel) ?? $namaMapel,
                    'kelompok_id' => (int) ($entry['kelompok_id'] ?? 0),
                    'no_urut' => (int) ($entry['no_urut'] ?? 0),
                    'is_pilihan' => $jenisRombel === 16,
                ];
                if ($semId !== '') {
                    $catalogLatestSemester[$mapelKey] = $semId;
                }
            }

            $pdId = $entry['peserta_didik_id'] ?? null;
            if ($jenisRombel === 16 && $normalizedName !== '') {
                $semesters = $pilihanStats[$mapelKey]['semesters'] ?? [];
                if ($semId !== '') {
                    $semesters[$semId] = true;
                }
                $pilihanStats[$mapelKey] = [
                    'normalized' => $normalizedName,
                    'count' => ($pilihanStats[$mapelKey]['count'] ?? 0) + 1,
                    'latest_semester' => max($pilihanStats[$mapelKey]['latest_semester'] ?? '', $semId),
                    'semesters' => $semesters,
                ];
            }

            if (! $pdId || $semId === '') {
                continue;
            }

            $rawScores[$pdId][$mapelKey][$semId][(int) $entry['kompetensi_id']] = (float) $entry['nilai'];
        }

        $keyRemap = $this->buildPilihanTypoRemap($pilihanStats);
        if (! empty($keyRemap)) {
            foreach ($keyRemap as $fromKey => $toKey) {
                unset($mapelCatalog[$fromKey]);
            }
            foreach ($rawScores as $pdId => $mapelEntries) {
                $merged = [];
                foreach ($mapelEntries as $key => $semEntries) {
                    $targetKey = $keyRemap[$key] ?? $key;
                    foreach ($semEntries as $semId => $kompetensiScores) {
                        foreach ($kompetensiScores as $kompId => $nilai) {
                            $merged[$targetKey][$semId][$kompId] = $nilai;
                        }
                    }
                }
                $rawScores[$pdId] = $merged;
            }
        }

        $mapelList = array_values($mapelCatalog);
        usort($mapelList, function (array $a, array $b): int {
            return [$a['kelompok_id'], $a['no_urut'], $a['nama_mata_pelajaran']]
                <=> [$b['kelompok_id'], $b['no_urut'], $b['nama_mata_pelajaran']];
        });

        $sharedMapelWarnings = [];
        foreach ($namesByRawMapelId as $rawId => $names) {
            if (count($names) > 1) {
                $sharedMapelWarnings[] = [
                    'mata_pelajaran_id' => $rawId,
                    'nama_mapel' => array_values($names),
                ];
            }
        }

        return [
            'mapel_list' => $mapelList,
            'raw_scores' => $rawScores,
            'shared_mapel_warnings' => $sharedMapelWarnings,
        ];
    }

    public function resolveRawScores(array $mapelEntries): array
    {
        $scores = [];
        foreach ($mapelEntries as $mapelKey => $semEntries) {
            foreach ($semEntries as $semId => $kompetensiScores) {
                $resolved = $this->resolveSemesterScore($kompetensiScores);
                if ($resolved !== null) {
                    $scores[$mapelKey][$semId] = $resolved;
                }
            }
        }

        return $scores;
    }

    private function buildPilihanTypoRemap(array $pilihanStats): array
    {
        if (count($pilihanStats) < 2) {
            return [];
        }

        uasort($pilihanStats, function (array $a, array $b): int {
            return [$b['count'], $b['latest_semester'], $a['normalized']]
                <=> [$a['count'], $a['latest_semester'], $b['normalized']];
        });

        $canonical = [];
        $remap = [];

        foreach ($pilihanStats as $key => $stat) {
            $name = $stat['normalized'];
            $matchedKey = null;

            foreach ($canonical as $canonKey => $canonStat) {
                if (
                    $this->isPilihanTypoVariant($canonStat['normalized'], $name)
                    || $this->isPilihanPrefixRenameVariant(
                        $canonStat['normalized'],
                        $name,
                        $canonStat['semesters'] ?? [],
                        $stat['semesters'] ?? []
                    )
                ) {
                    $matchedKey = $canonKey;
                    break;
                }
            }

            if ($matchedKey !== null) {
                $remap[$key] = $matchedKey;
                $canonical[$matchedKey]['semesters'] = ($canonical[$matchedKey]['semesters'] ?? []) + ($stat['semesters'] ?? []);
            } else {
                $canonical[$key] = $stat;
            }
        }

        return $remap;
    }

    private function isPilihanTypoVariant(string $a, string $b): bool
    {
        if ($a === $b || mb_strlen($a) < 10 || mb_strlen($b) < 10) {
            return false;
        }

        if ($this->hasConflictingNumberedSuffix($a, $b)) {
            return false;
        }

        $distance = levenshtein($a, $b);
        if ($distance > 2) {
            return false;
        }

        similar_text($a, $b, $percent);

        return $percent >= 88.0;
    }

    /**
     * Deteksi perubahan awalan nama mapel pilihan lintas semester (mis. "Program Pengolah Angka" -> "Aplikasi Pengolah Angka")
     * dengan syarat semester tidak tumpang tindih dan minimal 2 kata inti di akhir identik.
     */
    private function isPilihanPrefixRenameVariant(string $a, string $b, array $semestersA, array $semestersB): bool
    {
        if ($a === $b || empty($semestersA) || empty($semestersB)) {
            return false;
        }

        if (! empty(array_intersect_key($semestersA, $semestersB))) {
            return false;
        }

        if ($this->hasConflictingNumberedSuffix($a, $b)) {
            return false;
        }

        $tokensA = preg_split('/\s+/', trim($a), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $tokensB = preg_split('/\s+/', trim($b), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lenA = count($tokensA);
        $lenB = count($tokensB);

        if ($lenA < 2 || $lenB < 2) {
            return false;
        }

        $sharedSuffixLen = 0;
        while (
            $sharedSuffixLen < $lenA
            && $sharedSuffixLen < $lenB
            && $tokensA[$lenA - 1 - $sharedSuffixLen] === $tokensB[$lenB - 1 - $sharedSuffixLen]
        ) {
            $sharedSuffixLen++;
        }

        if ($sharedSuffixLen < 2) {
            return false;
        }

        $prefixLenA = $lenA - $sharedSuffixLen;
        $prefixLenB = $lenB - $sharedSuffixLen;
        if ($prefixLenA > 1 || $prefixLenB > 1) {
            return false;
        }

        return ($sharedSuffixLen / max($lenA, $lenB)) >= 0.6;
    }

    private function hasConflictingNumberedSuffix(string $a, string $b): bool
    {
        $hasSuffixA = preg_match('/\b(\d+|[ivx]+)$/i', $a, $matchA) === 1;
        $hasSuffixB = preg_match('/\b(\d+|[ivx]+)$/i', $b, $matchB) === 1;
        if ($hasSuffixA || $hasSuffixB) {
            return ! $hasSuffixA || ! $hasSuffixB || strtolower($matchA[1]) !== strtolower($matchB[1]);
        }

        return false;
    }

    /**
     * Mengagregasi data nilai siswa lintas semester, menandai siswa pindahan, dan menghitung rata-rata 2 desimal.
     */
    public function aggregateLeggerData(array $students, array $semesters, array $mapelList): array
    {
        $maxSemesterCount = 0;
        foreach ($students as $student) {
            $count = count(array_unique($student['semester_ids'] ?? []));
            if ($count > $maxSemesterCount) {
                $maxSemesterCount = $count;
            }
        }

        $siswaList = [];
        foreach ($students as $student) {
            $semesterCount = count(array_unique($student['semester_ids'] ?? []));
            $nilaiPerMapel = [];
            $mapelAverages = [];

            foreach ($mapelList as $mapel) {
                $mapelId = (string) $mapel['mata_pelajaran_id'];
                $perSemester = [];
                $validScores = [];

                foreach ($semesters as $sem) {
                    $semId = (string) $sem['semester_id'];
                    $val = $student['scores'][$mapelId][$semId] ?? null;
                    $perSemester[$semId] = $val !== null ? round((float) $val, 2) : null;
                    if ($val !== null) {
                        $validScores[] = (float) $val;
                    }
                }

                $avg = ! empty($validScores)
                    ? round(array_sum($validScores) / count($validScores), 2)
                    : null;

                $nilaiPerMapel[$mapelId] = [
                    'per_semester' => $perSemester,
                    'rata_rata' => $avg,
                ];

                if ($avg !== null) {
                    $mapelAverages[] = $avg;
                }
            }

            $rataRataTotal = ! empty($mapelAverages)
                ? round(array_sum($mapelAverages) / count($mapelAverages), 2)
                : null;

            $siswaList[] = [
                'peserta_didik_id' => $student['peserta_didik_id'],
                'nama' => $student['nama'],
                'nisn' => $student['nisn'],
                'semester_count' => $semesterCount,
                'is_incomplete' => $semesterCount < $maxSemesterCount,
                'nilai_per_mapel' => $nilaiPerMapel,
                'nilai_pkl' => $student['nilai_pkl'] !== null ? round((float) $student['nilai_pkl'], 2) : null,
                'nilai_ukk' => $student['nilai_ukk'] !== null ? round((float) $student['nilai_ukk'], 2) : null,
                'rata_rata_total' => $rataRataTotal,
            ];
        }

        return [
            'max_semester_count' => $maxSemesterCount,
            'siswa_list' => $siswaList,
        ];
    }

    /**
     * Mengecek apakah semester_id merupakan semester Genap (berakhiran '2').
     */
    public function isSemesterGenap(string $semesterId): bool
    {
        return $semesterId !== '' && str_ends_with($semesterId, '2');
    }

    /**
     * Memilih nilai akhir Kurmer (kompetensi 4) atau rata-rata K13 (kompetensi 1 & 2).
     */
    private function resolveSemesterScore(array $kompetensiScores): ?float
    {
        if (isset($kompetensiScores[4])) {
            return (float) $kompetensiScores[4];
        }

        $k13 = array_filter([
            $kompetensiScores[1] ?? null,
            $kompetensiScores[2] ?? null,
        ], fn ($v) => $v !== null);

        if (empty($k13)) {
            return null;
        }

        return array_sum($k13) / count($k13);
    }

    /**
     * Mengambil nilai lintas semester per daftar peserta_didik_id (lintas rombel) dengan kunci kolom
     * `tingkat-semester` (mis. `10-1`, `11-2`) untuk Rekap Nilai & Eligible SNBP.
     *
     * Otomatis mewarisi pengaman mapel pilihan (`jenis_rombel = 16`) & deteksi rename dari
     * `collectMapelAndScores()`, serta menggabungkan isian manual (`transkrip_nilai_manual`)
     * untuk siswa pindahan/mutasi tanpa mengubah `nilai_akhir` rapor.
     *
     * @param  string[]  $pesertaDidikIds
     * @return array<string, array>
     */
    public function untukSiswa(array $pesertaDidikIds, string $sekolahId): array
    {
        if (empty($pesertaDidikIds)) {
            return [];
        }

        $baris = DB::table('nilai_akhir as n')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
            ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'r.semester_id')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'p.kelompok_id')
            ->whereIn('a.peserta_didik_id', $pesertaDidikIds)
            ->where('a.sekolah_id', $sekolahId)
            ->whereIn('n.kompetensi_id', [1, 2, 4])
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('n.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('r.deleted_at')
            ->select([
                'a.peserta_didik_id',
                'r.semester_id',
                'r.tingkat',
                'r.jenis_rombel',
                's.semester as semester_ke',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'p.kelompok_id',
                'p.no_urut',
                'g.nama_kelompok',
                'n.kompetensi_id',
                'n.nilai',
            ])
            ->orderBy('r.semester_id')
            ->get();

        $diharapkan = DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('pembelajaran as p', 'p.rombongan_belajar_id', '=', 'r.rombongan_belajar_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'r.semester_id')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'p.kelompok_id')
            ->whereIn('a.peserta_didik_id', $pesertaDidikIds)
            ->where('a.sekolah_id', $sekolahId)
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.no_urut')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('r.deleted_at')
            ->select([
                'a.peserta_didik_id',
                'r.semester_id',
                'r.tingkat',
                'r.jenis_rombel',
                's.semester as semester_ke',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'p.kelompok_id',
                'p.no_urut',
                'g.nama_kelompok',
            ])
            ->orderBy('r.semester_id')
            ->get();

        $manualRows = DB::table('transkrip_nilai_manual as m')
            ->leftJoin('ref.kelompok as g', 'g.kelompok_id', '=', 'm.kelompok_id')
            ->whereIn('m.peserta_didik_id', $pesertaDidikIds)
            ->where('m.sekolah_id', $sekolahId)
            ->select([
                'm.peserta_didik_id',
                'm.tingkat',
                'm.semester as semester_ke',
                'm.mata_pelajaran_id',
                'm.nama_mata_pelajaran',
                'm.kelompok_id',
                'm.no_urut',
                'g.nama_kelompok',
                'm.nilai',
            ])
            ->get();

        // Fallback nilai PKL (nilai_pkl) untuk semester yang belum digenerate ke nilai_akhir (800001000)
        $pklFallbackRows = DB::table('nilai_pkl as np')
            ->join('praktik_kerja_lapangan as pkl', 'pkl.pkl_id', '=', 'np.pkl_id')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'pkl.rombongan_belajar_id')
            ->join('ref.semester as s', 's.semester_id', '=', 'pkl.semester_id')
            ->whereIn('np.peserta_didik_id', $pesertaDidikIds)
            ->where('pkl.sekolah_id', $sekolahId)
            ->whereNotNull('np.nilai')
            ->whereNull('r.deleted_at')
            ->select([
                'np.peserta_didik_id',
                'r.tingkat',
                's.semester as semester_ke',
                'np.nilai',
            ])
            ->get();

        $pklFallbackByPd = [];
        foreach ($pklFallbackRows as $row) {
            $kunci = "{$row->tingkat}-{$row->semester_ke}";
            $pklFallbackByPd[$row->peserta_didik_id][$kunci][] = (float) $row->nilai;
        }

        $siswaMap = PesertaDidik::whereIn('peserta_didik_id', $pesertaDidikIds)
            ->select(['peserta_didik_id', 'sekolah_id', 'nama', 'no_induk', 'nisn', 'agama_id'])
            ->get()
            ->keyBy('peserta_didik_id');

        $agamaMapel = $this->agamaMapel(
            $diharapkan->pluck('mata_pelajaran_id')
                ->merge($baris->pluck('mata_pelajaran_id'))
                ->unique()
                ->all()
        );

        $diharapkan = $diharapkan->reject(function ($b) use ($agamaMapel, $siswaMap) {
            if (! isset($agamaMapel[(int) $b->mata_pelajaran_id])) {
                return false;
            }
            $agamaSiswa = $siswaMap[$b->peserta_didik_id]->agama_id ?? null;

            return $agamaSiswa && (int) $agamaMapel[(int) $b->mata_pelajaran_id] !== (int) $agamaSiswa;
        });

        // Bangun entri untuk collectMapelAndScores() dengan pengaman mapel pilihan & rename
        $entries = [];
        $kunciBySemesterId = [];
        $kelompokNamaById = [];
        foreach ($baris as $b) {
            $semId = (string) $b->semester_id;
            $kunciBySemesterId[$semId] = "{$b->tingkat}-{$b->semester_ke}";
            if ($b->nama_kelompok) {
                $kelompokNamaById[(int) $b->kelompok_id] = $b->nama_kelompok;
            }
            $entries[] = [
                'peserta_didik_id' => $b->peserta_didik_id,
                'semester_id' => $semId,
                'mata_pelajaran_id' => (string) $b->mata_pelajaran_id,
                'nama_mata_pelajaran' => (string) $b->nama_mata_pelajaran,
                'kelompok_id' => (int) $b->kelompok_id,
                'no_urut' => (int) $b->no_urut,
                'jenis_rombel' => (int) $b->jenis_rombel,
                'kompetensi_id' => (int) $b->kompetensi_id,
                'nilai' => (float) $b->nilai,
            ];
        }

        // Sertakan mapel terjadwal (tanpa nilai) agar tetap muncul di daftar edit nilai manual
        foreach ($diharapkan as $d) {
            $semId = (string) $d->semester_id;
            $kunciBySemesterId[$semId] = "{$d->tingkat}-{$d->semester_ke}";
            if ($d->nama_kelompok) {
                $kelompokNamaById[(int) $d->kelompok_id] = $d->nama_kelompok;
            }
            $entries[] = [
                'peserta_didik_id' => null,
                'semester_id' => $semId,
                'mata_pelajaran_id' => (string) $d->mata_pelajaran_id,
                'nama_mata_pelajaran' => (string) $d->nama_mata_pelajaran,
                'kelompok_id' => (int) $d->kelompok_id,
                'no_urut' => (int) $d->no_urut,
                'jenis_rombel' => (int) $d->jenis_rombel,
                'kompetensi_id' => 4,
                'nilai' => 0,
            ];
        }

        $collected = $this->collectMapelAndScores($entries);
        $catalogByKey = [];
        foreach ($collected['mapel_list'] as $item) {
            $catalogByKey[$item['mata_pelajaran_id']] = $item;
        }
        $rawScores = $collected['raw_scores'];
        $manualByPd = $manualRows->groupBy('peserta_didik_id');

        $hasil = [];
        foreach ($pesertaDidikIds as $pdId) {
            $pd = $siswaMap->get($pdId);
            if (! $pd) {
                continue;
            }

            $scoresByKey = $this->resolveRawScores($rawScores[$pdId] ?? []);
            $mapelMap = [];
            $kolomSet = [];

            foreach ($scoresByKey as $mapelKey => $semScores) {
                $meta = $catalogByKey[$mapelKey] ?? null;
                if (! $meta) {
                    continue;
                }
                $kelompokId = (int) $meta['kelompok_id'];
                $mapelMap[$mapelKey] = [
                    'mapel_key' => $mapelKey,
                    'mata_pelajaran_id' => (int) $meta['raw_mata_pelajaran_id'],
                    'nama' => $meta['nama_mata_pelajaran'],
                    'kelompok_id' => $kelompokId,
                    'no_urut' => (int) $meta['no_urut'],
                    'kelompok' => $kelompokNamaById[$kelompokId] ?? 'Lainnya',
                    'nilai' => [],
                    'rapor' => [],
                    'manual' => [],
                    'pkl_belum_generate' => [],
                ];

                foreach ($semScores as $semId => $val) {
                    $kunci = $kunciBySemesterId[$semId] ?? null;
                    if (! $kunci) {
                        continue;
                    }
                    $kolomSet[$kunci] = true;
                    $rounded = round((float) $val, 2);
                    $mapelMap[$mapelKey]['rapor'][$kunci] = $rounded;
                    $mapelMap[$mapelKey]['nilai'][$kunci] = $rounded;
                }
            }

            // Pastikan mapel dari katalog terjadwal siswa juga ada (walau nilainya belum masuk)
            foreach ($diharapkan->where('peserta_didik_id', $pdId) as $d) {
                $norm = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $d->nama_mata_pelajaran)) ?? trim((string) $d->nama_mata_pelajaran));
                $mapelKey = ((int) $d->jenis_rombel === 16 && $norm !== '') ? 'pilihan:' . $norm : (string) $d->mata_pelajaran_id;
                if (! isset($catalogByKey[$mapelKey])) {
                    continue;
                }
                if (! isset($mapelMap[$mapelKey])) {
                    $meta = $catalogByKey[$mapelKey];
                    $kelompokId = (int) $meta['kelompok_id'];
                    $mapelMap[$mapelKey] = [
                        'mapel_key' => $mapelKey,
                        'mata_pelajaran_id' => (int) $meta['raw_mata_pelajaran_id'],
                        'nama' => $meta['nama_mata_pelajaran'],
                        'kelompok_id' => $kelompokId,
                        'no_urut' => (int) $meta['no_urut'],
                        'kelompok' => $kelompokNamaById[$kelompokId] ?? 'Lainnya',
                        'nilai' => [],
                        'rapor' => [],
                        'manual' => [],
                        'pkl_belum_generate' => [],
                    ];
                }
                $kunci = "{$d->tingkat}-{$d->semester_ke}";
                $kolomSet[$kunci] = true;
            }

            // Fallback nilai PKL dari nilai_pkl bila belum digenerate ke nilai_akhir (800001000)
            foreach ($pklFallbackByPd[$pdId] ?? [] as $kunci => $vals) {
                if (empty($vals)) {
                    continue;
                }
                $pklKey = (string) self::MAPEL_PKL_ID;
                if (isset($mapelMap[$pklKey]['rapor'][$kunci])) {
                    continue;
                }
                if (! isset($mapelMap[$pklKey])) {
                    $mapelMap[$pklKey] = [
                        'mapel_key' => $pklKey,
                        'mata_pelajaran_id' => (int) self::MAPEL_PKL_ID,
                        'nama' => 'Praktik Kerja Lapangan',
                        'kelompok_id' => 2,
                        'no_urut' => 99,
                        'kelompok' => $kelompokNamaById[2] ?? 'Kejuruan',
                        'nilai' => [],
                        'rapor' => [],
                        'manual' => [],
                        'pkl_belum_generate' => [],
                    ];
                }
                $kolomSet[$kunci] = true;
                $avgPkl = round(array_sum($vals) / count($vals), 2);
                $mapelMap[$pklKey]['nilai'][$kunci] = $avgPkl;
                $mapelMap[$pklKey]['pkl_belum_generate'][$kunci] = true;
            }

            // Timpa / lengkapi dengan isian manual siswa pindahan (transkrip_nilai_manual)
            foreach ($manualByPd->get($pdId, collect()) as $m) {
                $rawId = (int) $m->mata_pelajaran_id;
                $kunci = "{$m->tingkat}-{$m->semester_ke}";
                $kolomSet[$kunci] = true;
                $nilaiManual = round((float) $m->nilai, 2);

                // Cari mapel reguler dulu (hindari menimpa mapel pilihan yg berbagi ID induk)
                $targetKey = (string) $rawId;
                if (! isset($mapelMap[$targetKey])) {
                    $matchedKey = null;
                    foreach ($mapelMap as $k => $row) {
                        if ($row['mata_pelajaran_id'] === $rawId && (! $m->nama_mata_pelajaran || strcasecmp($row['nama'], $m->nama_mata_pelajaran) === 0)) {
                            $matchedKey = $k;
                            break;
                        }
                    }
                    $targetKey = $matchedKey ?? (string) $rawId;
                }

                if (! isset($mapelMap[$targetKey])) {
                    $kelompokId = (int) ($m->kelompok_id ?? 0);
                    $mapelMap[$targetKey] = [
                        'mapel_key' => $targetKey,
                        'mata_pelajaran_id' => $rawId,
                        'nama' => $m->nama_mata_pelajaran ?? "Mapel {$rawId}",
                        'kelompok_id' => $kelompokId,
                        'no_urut' => (int) ($m->no_urut ?? 999),
                        'kelompok' => $m->nama_kelompok ?? ($kelompokNamaById[$kelompokId] ?? 'Lainnya'),
                        'nilai' => [],
                        'rapor' => [],
                        'manual' => [],
                        'pkl_belum_generate' => [],
                    ];
                }

                $mapelMap[$targetKey]['manual'][$kunci] = $nilaiManual;
                $mapelMap[$targetKey]['nilai'][$kunci] = $nilaiManual;
            }

            $mapelList = array_values($mapelMap);
            usort($mapelList, function (array $a, array $b): int {
                return [$a['kelompok_id'], $a['no_urut'], $a['nama']]
                    <=> [$b['kelompok_id'], $b['no_urut'], $b['nama']];
            });

            $kolomKeys = array_keys($kolomSet);
            usort($kolomKeys, function (string $a, string $b): int {
                [$ta, $sa] = array_map('intval', explode('-', $a));
                [$tb, $sb] = array_map('intval', explode('-', $b));

                return [$ta, $sa] <=> [$tb, $sb];
            });

            $hasil[$pdId] = [
                'siswa' => $pd,
                'kolom' => array_map(fn ($k) => ['kunci' => $k], $kolomKeys),
                'mapel' => $mapelList,
            ];
        }

        return $hasil;
    }

    /**
     * Simpan isian nilai manual satu siswa (melengkapi nilai pindahan/mutasi) ke `transkrip_nilai_manual`
     * tanpa mengubah `nilai_akhir` rapor.
     *
     * @param  array<int, array{mata_pelajaran_id:int, kunci:string, nilai:?float}>  $isian
     * @return array{disimpan:int, dihapus:int, dilewati:int}|null
     */
    public function simpanIsian(string $sekolahId, string $pesertaDidikId, array $isian): ?array
    {
        $t = $this->untukSiswa([$pesertaDidikId], $sekolahId)[$pesertaDidikId] ?? null;

        return $t ? $this->terapkanIsian($sekolahId, $pesertaDidikId, $t, $isian) : null;
    }

    private function terapkanIsian(string $sekolahId, string $pesertaDidikId, array $t, array $isian): array
    {
        $mapelById = collect($t['mapel'])->keyBy('mata_pelajaran_id');
        $hasil = ['disimpan' => 0, 'dihapus' => 0, 'dilewati' => 0];

        foreach ($isian as $i) {
            $rawId = (int) ($i['mata_pelajaran_id'] ?? 0);
            $kunci = (string) ($i['kunci'] ?? '');
            $m = $mapelById->get($rawId);
            if (! $m || ! preg_match('/^\d{1,2}-[12]$/', $kunci)) {
                if (($i['nilai'] ?? null) !== null) {
                    $hasil['dilewati']++;
                }
                continue;
            }

            [$tingkat, $semester] = array_map('intval', explode('-', $kunci));
            $kunciBaris = [
                'peserta_didik_id' => $pesertaDidikId,
                'mata_pelajaran_id' => $m['mata_pelajaran_id'],
                'tingkat' => $tingkat,
                'semester' => $semester,
            ];
            $rapor = $m['rapor'][$kunci] ?? null;
            $nilai = ($i['nilai'] ?? null) === null ? null : round((float) $i['nilai'], 2);

            if ($nilai === null || ($rapor !== null && abs($nilai - $rapor) < 0.005)) {
                $hasil['dihapus'] += TranskripNilaiManual::where($kunciBaris)->delete();
                continue;
            }
            if (($m['manual'][$kunci] ?? null) !== null && abs($m['manual'][$kunci] - $nilai) < 0.005) {
                continue;
            }

            TranskripNilaiManual::updateOrCreate($kunciBaris, [
                'sekolah_id' => $sekolahId,
                'nilai' => $nilai,
                'nama_mata_pelajaran' => $m['nama'],
                'kelompok_id' => $m['kelompok_id'],
                'no_urut' => $m['no_urut'],
            ]);
            $hasil['disimpan']++;
        }

        return $hasil;
    }

    /**
     * Peta mata_pelajaran_id agama → agama_id berdasarkan nama mapel (tahan beda ejaan Budha/Buddha, dsb.).
     *
     * @return array<int, int>
     */
    private function agamaMapel(array $mataPelajaranIds): array
    {
        if (empty($mataPelajaranIds)) {
            return [];
        }

        $huruf = fn (string $s) => strtolower(preg_replace('/[^a-z]/i', '', $s) ?? '');
        $agama = [];
        foreach (DB::table('ref.agama')->get(['agama_id', 'nama']) as $a) {
            $agama[$huruf(str_replace('Kepercayaan kpd ', '', $a->nama))] = (int) $a->agama_id;
        }

        $peta = [];
        $driver = DB::connection()->getDriverName();
        $likeOp = $driver === 'pgsql' ? 'ilike' : 'like';
        $mapel = DB::table('ref.mata_pelajaran')
            ->whereIn('mata_pelajaran_id', $mataPelajaranIds)
            ->where(fn ($q) => $q->where('nama', $likeOp, '%Agama%')->orWhere('nama', $likeOp, '%Kepercayaan%'))
            ->get(['mata_pelajaran_id', 'nama']);

        foreach ($mapel as $m) {
            $nama = $huruf(str_ireplace(['Pendidikan Agama', 'dan Budi Pekerti', 'Pendidikan Kepercayaan terhadap'], '', $m->nama));
            $cocok = null;
            $jarak = 3;
            foreach ($agama as $namaAgama => $id) {
                $d = levenshtein($nama, $namaAgama);
                if ($d < $jarak) {
                    [$cocok, $jarak] = [$id, $d];
                }
            }
            if ($cocok !== null) {
                $peta[(int) $m->mata_pelajaran_id] = $cocok;
            }
        }

        return $peta;
    }
}
