<?php

namespace App\Services;

use App\Models\AnggotaRombel;
use App\Models\NilaiAkhir;
use App\Models\NilaiPkl;
use App\Models\NilaiUkk;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use App\Models\Semester;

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
        $rawScores = [];
        $namesByRawMapelId = [];
        $pilihanStats = [];

        foreach ($entries as $entry) {
            $rawMapelId = (string) ($entry['mata_pelajaran_id'] ?? '');
            $namaMapel = trim((string) ($entry['nama_mata_pelajaran'] ?? ''));
            $normalizedName = mb_strtolower(preg_replace('/\s+/', ' ', $namaMapel) ?? $namaMapel);
            $jenisRombel = (int) ($entry['jenis_rombel'] ?? 1);

            $mapelKey = $jenisRombel === 16 && $normalizedName !== ''
                ? 'pilihan:' . $normalizedName
                : $rawMapelId;

            if ($rawMapelId !== '' && $namaMapel !== '') {
                $namesByRawMapelId[$rawMapelId][$normalizedName] = $namaMapel;
            }

            if (! isset($mapelCatalog[$mapelKey])) {
                $mapelCatalog[$mapelKey] = [
                    'mata_pelajaran_id' => $mapelKey,
                    'raw_mata_pelajaran_id' => $rawMapelId,
                    'nama_mata_pelajaran' => preg_replace('/\s+/', ' ', $namaMapel) ?? $namaMapel,
                    'kelompok_id' => (int) ($entry['kelompok_id'] ?? 0),
                    'no_urut' => (int) ($entry['no_urut'] ?? 0),
                    'is_pilihan' => $jenisRombel === 16,
                ];
            }

            $pdId = $entry['peserta_didik_id'] ?? null;
            $semId = (string) ($entry['semester_id'] ?? '');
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
}
