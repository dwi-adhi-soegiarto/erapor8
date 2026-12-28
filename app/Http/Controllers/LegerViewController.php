<?php

namespace App\Http\Controllers;

use App\Models\AnggotaRombel;
use App\Models\NilaiAkhir;
use App\Models\Pembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Services\LegerAkhirService;
use App\Services\LegerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class LegerViewController extends Controller
{
    private function denyIfNotAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        $semester = Semester::where('periode_aktif', 1)->first();
        $isAdmin = $user
            && !empty($user->sekolah_id)
            && $semester
            && $user->hasRole('admin', $semester->nama);

        if (! $isAdmin) {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak. Fitur Lihat Leger hanya tersedia untuk Administrator.',
            ], 403);
        }

        return null;
    }

    private function serverErrorResponse(string $logMessage, string $clientPrefix, \Throwable $e, array $context = []): JsonResponse
    {
        Log::error($logMessage, array_merge(['error' => $e->getMessage()], $context));

        $message = config('app.debug')
            ? $clientPrefix . ': ' . $e->getMessage()
            : $clientPrefix . '. Silakan periksa log server atau coba lagi.';

        return response()->json([
            'status' => 'error',
            'message' => $message,
        ], 500);
    }

    public function rombel(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfNotAdmin($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'tingkat' => ['required', 'integer', 'in:10,11,12,13'],
            'sekolah_id' => ['required', 'string'],
            'semester_id' => ['required', 'string'],
        ], [
            'tingkat.required' => 'Tingkat kelas wajib dipilih.',
            'tingkat.in' => 'Tingkat kelas tidak valid.',
            'sekolah_id.required' => 'Identitas sekolah wajib diisi.',
            'semester_id.required' => 'Identitas semester wajib diisi.',
        ]);
        $validated['sekolah_id'] = (string) $request->user()->sekolah_id;

        try {
            $rombels = RombonganBelajar::query()
                ->where('jenis_rombel', 1)
                ->where('tingkat', (int) $validated['tingkat'])
                ->where('sekolah_id', (string) $validated['sekolah_id'])
                ->where('semester_id', (string) $validated['semester_id'])
                ->orderBy('nama')
                ->get(['rombongan_belajar_id', 'nama', 'tingkat']);

            return response()->json([
                'status' => 'success',
                'data' => $rombels,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse(
                'LegerViewController::rombel failed',
                'Gagal memuat daftar rombongan belajar',
                $e,
                ['tingkat' => $validated['tingkat']]
            );
        }
    }

    public function data(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfNotAdmin($request)) {
            return $denied;
        }

        $validated = $request->validate([
            'rombongan_belajar_id' => ['required', 'string'],
            'sekolah_id' => ['required', 'string'],
            'semester_id' => ['required', 'string'],
            'jenis' => ['required', 'string', 'in:semester,akhir'],
            'mode' => ['required', 'string', 'in:fork,breakdown'],
        ], [
            'rombongan_belajar_id.required' => 'Rombongan belajar wajib dipilih.',
            'sekolah_id.required' => 'Identitas sekolah wajib diisi.',
            'semester_id.required' => 'Identitas semester wajib diisi.',
            'jenis.in' => 'Jenis leger harus semester atau akhir.',
            'mode.in' => 'Mode tampilan harus fork atau breakdown.',
        ]);
        $validated['sekolah_id'] = (string) $request->user()->sekolah_id;

        $rombel = RombonganBelajar::query()
            ->where('rombongan_belajar_id', $validated['rombongan_belajar_id'])
            ->where('sekolah_id', $validated['sekolah_id'])
            ->where('semester_id', $validated['semester_id'])
            ->first();

        if (! $rombel) {
            return response()->json([
                'status' => 'error',
                'message' => 'Rombongan belajar tidak ditemukan untuk sekolah dan semester yang dipilih.',
            ], 404);
        }

        try {
            $jenis = $validated['jenis'];
            $mode = $validated['mode'];

            if ($jenis === 'akhir') {
                $raw = app(LegerAkhirService::class)->getLeggerAkhir(
                    $rombel->rombongan_belajar_id,
                    (string) $validated['sekolah_id'],
                    (string) $validated['semester_id']
                );
                $payload = $mode === 'breakdown'
                    ? $this->buildAkhirBreakdown($raw)
                    : $raw;
            } else {
                $raw = app(LegerService::class)->getLeggerSemester(
                    $rombel,
                    (string) $validated['sekolah_id'],
                    (string) $validated['semester_id'],
                    false
                );
                $prevData = $this->buildPreviousSemesterMap(
                    collect($raw['data_siswa'] ?? [])->toArray(),
                    (string) $validated['semester_id'],
                    (bool) ($raw['is_ppa'] ?? false)
                );

                if ($mode === 'breakdown') {
                    $payload = $this->buildSemesterBreakdown($raw, $prevData['scores'], $prevData['meta']);
                } else {
                    $mapped = $this->mapPrevScoresToPembelajaran(
                        collect($raw['pembelajaran'] ?? [])->toArray(),
                        $prevData['scores'],
                        $prevData['meta']
                    );
                    $payload = $raw;
                    $payload['quality_meta'] = [
                        'prev_scores_by_pd' => $mapped['scores'],
                        'prev_meta_by_pd' => $mapped['meta'],
                    ];
                }
            }

            return response()->json([
                'status' => 'success',
                'jenis' => $jenis,
                'mode' => $mode,
                'rombel' => [
                    'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
                    'nama' => $rombel->nama,
                    'tingkat' => $rombel->tingkat,
                ],
                'data' => $payload,
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse(
                'LegerViewController::data failed',
                'Gagal memuat data leger',
                $e,
                [
                    'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
                    'jenis' => $validated['jenis'],
                    'mode' => $validated['mode'],
                ]
            );
        }
    }

    private function buildSemesterBreakdown(array $raw, array $prevScoresByPd = [], array $prevMetaByPd = []): array
    {
        $merdeka = (bool) ($raw['merdeka'] ?? false);
        $isPpa = (bool) ($raw['is_ppa'] ?? false);
        $pembelajaranList = collect($raw['pembelajaran'] ?? [])->toArray();
        $siswaList = collect($raw['data_siswa'] ?? [])->toArray();
        $breakdown = [];

        foreach ($pembelajaranList as $mapel) {
            $jenisRombel = (int) ($mapel['rombongan_belajar']['jenis_rombel'] ?? 1);
            $reguler = $jenisRombel === 1;
            $mapelKey = $this->resolveMapelTrendKey(
                (string) ($mapel['mata_pelajaran_id'] ?? ''),
                (string) ($mapel['nama_mata_pelajaran'] ?? ''),
                $jenisRombel
            );
            $kurmerMap = $this->indexNilaiByAnggota($mapel['all_nilai_akhir_kurmer'] ?? ($mapel['nilai_akhir_kurmer'] ?? []));
            $pengetahuanMap = $this->indexNilaiByAnggota($mapel['all_nilai_akhir_pengetahuan'] ?? []);
            $keterampilanMap = $this->indexNilaiByAnggota($mapel['all_nilai_akhir_keterampilan'] ?? []);
            $rasioP = (float) ($mapel['rasio_p'] ?? 50);
            $rasioK = (float) ($mapel['rasio_k'] ?? 50);

            $rows = [];
            foreach ($siswaList as $siswa) {
                $anggota = $this->resolveAnggotaForMapel($siswa, $mapel, $reguler);
                $arId = $anggota['anggota_rombel_id'] ?? null;

                $nilai = null;
                if ($arId !== null) {
                    if ($merdeka || ! $reguler) {
                        $nilai = $kurmerMap[$arId] ?? null;
                    } elseif ($isPpa) {
                        $nilai = $pengetahuanMap[$arId] ?? null;
                    } else {
                        $p = $pengetahuanMap[$arId] ?? null;
                        $k = $keterampilanMap[$arId] ?? null;
                        if (is_numeric($p) && is_numeric($k)) {
                            $nilai = (int) ceil((($p * $rasioP) + ($k * $rasioK)) / 100);
                        }
                    }
                }

                $pdId = $siswa['peserta_didik_id'] ?? null;
                $prevNilai = ($pdId !== null && isset($prevScoresByPd[$pdId][$mapelKey]))
                    ? $prevScoresByPd[$pdId][$mapelKey]
                    : null;
                $prevMeta = ($pdId !== null && isset($prevMetaByPd[$pdId][$mapelKey]))
                    ? $prevMetaByPd[$pdId][$mapelKey]
                    : null;
                [$trend, $delta] = $this->computeTrend($nilai, $prevNilai);

                $rows[] = [
                    'peserta_didik_id' => $pdId,
                    'nama' => $siswa['nama'] ?? '-',
                    'nisn' => $siswa['nisn'] ?? '-',
                    'nilai' => $nilai,
                    'prev_nilai' => $prevNilai,
                    'prev_semester_id' => $prevMeta['semester_id'] ?? null,
                    'prev_semester_nama' => $prevMeta['semester_nama'] ?? null,
                    'skipped_semesters' => (bool) ($prevMeta['skipped_semesters'] ?? false),
                    'delta' => $delta,
                    'trend' => $trend,
                ];
            }

            $breakdown[] = [
                'pembelajaran_id' => $mapel['pembelajaran_id'] ?? null,
                'mata_pelajaran_id' => $mapel['mata_pelajaran_id'] ?? null,
                'mapel_key' => $mapelKey,
                'nama_mata_pelajaran' => $mapel['nama_mata_pelajaran'] ?? '-',
                'siswa' => $rows,
            ];
        }

        return [
            'mapel_breakdown' => $breakdown,
            'merdeka' => $merdeka,
            'is_ppa' => $isPpa,
        ];
    }

    private function resolveMapelTrendKey(string $mataPelajaranId, string $namaMapel, int $jenisRombel): string
    {
        if ($jenisRombel === 16) {
            $normalized = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $namaMapel)));
            return 'pilihan:' . $normalized;
        }

        return 'reguler:' . $mataPelajaranId;
    }

    /**
     * @return array{0: string, 1: float|int|null}
     */
    private function computeTrend($nilai, $prevNilai): array
    {
        if (! is_numeric($nilai) || ! is_numeric($prevNilai)) {
            return ['none', null];
        }

        $curr = (float) $nilai;
        $prev = (float) $prevNilai;
        $delta = round($curr - $prev, 2);
        if (fmod($delta, 1.0) === 0.0) {
            $delta = (int) $delta;
        }

        if ($curr < $prev) {
            return ['down', $delta];
        }
        if ($curr > $prev) {
            return ['up', $delta];
        }

        return ['same', 0];
    }

    private function buildPreviousSemesterMap(array $siswaList, string $currentSemesterId, bool $isPpa): array
    {
        $pdIds = collect($siswaList)
            ->pluck('peserta_didik_id')
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))
            ->unique()
            ->values()
            ->all();

        if ($pdIds === []) {
            return ['scores' => [], 'meta' => [], 'prev_semester_ids' => []];
        }

        $anggotaRows = AnggotaRombel::query()
            ->whereIn('peserta_didik_id', $pdIds)
            ->where('semester_id', '<', $currentSemesterId)
            ->orderByDesc('semester_id')
            ->get(['anggota_rombel_id', 'peserta_didik_id', 'semester_id']);

        $immediatePrevSemByPd = [];
        $allPrevAnggotaIds = [];
        $anggotaToPd = [];
        $anggotaToSem = [];

        foreach ($anggotaRows as $row) {
            $pdId = $row->peserta_didik_id;
            $semId = (string) $row->semester_id;

            if (! isset($immediatePrevSemByPd[$pdId])) {
                $immediatePrevSemByPd[$pdId] = $semId;
            }

            $allPrevAnggotaIds[] = $row->anggota_rombel_id;
            $anggotaToPd[$row->anggota_rombel_id] = $pdId;
            $anggotaToSem[$row->anggota_rombel_id] = $semId;
        }

        if ($allPrevAnggotaIds === []) {
            return ['scores' => [], 'meta' => [], 'prev_semester_ids' => $immediatePrevSemByPd];
        }

        $nilaiRows = NilaiAkhir::query()
            ->whereIn('anggota_rombel_id', $allPrevAnggotaIds)
            ->whereIn('kompetensi_id', [1, 2, 4])
            ->with([
                'pembelajaran:pembelajaran_id,rombongan_belajar_id,mata_pelajaran_id,nama_mata_pelajaran,rasio_p,rasio_k',
                'pembelajaran.rombongan_belajar:rombongan_belajar_id,jenis_rombel',
            ])
            ->get();

        $grouped = [];
        foreach ($nilaiRows as $row) {
            $pb = $row->pembelajaran;
            $pdId = $anggotaToPd[$row->anggota_rombel_id] ?? null;
            $semId = $anggotaToSem[$row->anggota_rombel_id] ?? null;
            if (! $pb || ! $pdId || ! $semId) {
                continue;
            }

            $jenisRombel = (int) ($pb->rombongan_belajar?->jenis_rombel ?? 1);
            $mapelKey = $this->resolveMapelTrendKey(
                (string) $pb->mata_pelajaran_id,
                (string) $pb->nama_mata_pelajaran,
                $jenisRombel
            );

            $grouped[$pdId][$semId][$mapelKey]['rasio_p'] = (float) ($pb->rasio_p ?? 50);
            $grouped[$pdId][$semId][$mapelKey]['rasio_k'] = (float) ($pb->rasio_k ?? 50);
            $grouped[$pdId][$semId][$mapelKey]['kompetensi'][(int) $row->kompetensi_id] = (float) $row->nilai;
        }

        $scoresByPd = [];
        $metaByPd = [];
        $usedSemIds = [];

        foreach ($grouped as $pdId => $semesters) {
            // Sort newest semester first so we pick the most recent available score per mapel
            krsort($semesters, SORT_STRING);
            foreach ($semesters as $semId => $mapels) {
                foreach ($mapels as $mapelKey => $info) {
                    if (isset($scoresByPd[$pdId][$mapelKey])) {
                        continue;
                    }

                    $komp = $info['kompetensi'] ?? [];
                    $val = null;

                    if (isset($komp[4])) {
                        $val = $komp[4];
                    } elseif ($isPpa && isset($komp[1])) {
                        $val = $komp[1];
                    } elseif (isset($komp[1], $komp[2])) {
                        $val = (int) ceil((($komp[1] * $info['rasio_p']) + ($komp[2] * $info['rasio_k'])) / 100);
                    } elseif (isset($komp[1])) {
                        $val = $komp[1];
                    } elseif (isset($komp[2])) {
                        $val = $komp[2];
                    }

                    if ($val !== null) {
                        $scoresByPd[$pdId][$mapelKey] = fmod((float) $val, 1.0) === 0.0 ? (int) $val : round((float) $val, 2);
                        $metaByPd[$pdId][$mapelKey] = [
                            'semester_id' => (string) $semId,
                            'skipped_semesters' => ($immediatePrevSemByPd[$pdId] ?? null) !== (string) $semId,
                        ];
                        $usedSemIds[(string) $semId] = true;
                    }
                }
            }
        }

        $semNames = $usedSemIds !== []
            ? Semester::whereIn('semester_id', array_keys($usedSemIds))->pluck('nama', 'semester_id')->all()
            : [];

        foreach ($metaByPd as $pdId => $mapels) {
            foreach ($mapels as $mapelKey => $meta) {
                $semId = $meta['semester_id'];
                $metaByPd[$pdId][$mapelKey]['semester_nama'] = $semNames[$semId] ?? $semId;
            }
        }

        return ['scores' => $scoresByPd, 'meta' => $metaByPd, 'prev_semester_ids' => $immediatePrevSemByPd];
    }

    /**
     * @return array{scores: array, meta: array}
     */
    private function mapPrevScoresToPembelajaran(array $pembelajaranList, array $prevScoresByPd, array $prevMetaByPd = []): array
    {
        $scoresResult = [];
        $metaResult = [];
        foreach ($pembelajaranList as $mapel) {
            $pbId = $mapel['pembelajaran_id'] ?? null;
            if (! $pbId) {
                continue;
            }
            $jenisRombel = (int) ($mapel['rombongan_belajar']['jenis_rombel'] ?? 1);
            $mapelKey = $this->resolveMapelTrendKey(
                (string) ($mapel['mata_pelajaran_id'] ?? ''),
                (string) ($mapel['nama_mata_pelajaran'] ?? ''),
                $jenisRombel
            );

            foreach ($prevScoresByPd as $pdId => $scores) {
                if (array_key_exists($mapelKey, $scores)) {
                    $scoresResult[$pdId][$pbId] = $scores[$mapelKey];
                    if (isset($prevMetaByPd[$pdId][$mapelKey])) {
                        $metaResult[$pdId][$pbId] = $prevMetaByPd[$pdId][$mapelKey];
                    }
                }
            }
        }

        return ['scores' => $scoresResult, 'meta' => $metaResult];
    }

    private function indexNilaiByAnggota(array $entries): array
    {
        $map = [];
        foreach ($entries as $entry) {
            $arId = $entry['anggota_rombel_id'] ?? null;
            if ($arId !== null) {
                $map[$arId] = $entry['nilai'] ?? null;
            }
        }

        return $map;
    }

    private function resolveAnggotaForMapel(array $siswa, array $mapel, bool $reguler): ?array
    {
        if ($reguler) {
            return $siswa['anggota_rombel'] ?? null;
        }

        $targetRombelId = $mapel['rombongan_belajar_id'] ?? null;
        foreach ($siswa['all_anggota_pilihan'] ?? [] as $pilihan) {
            if (($pilihan['rombongan_belajar_id'] ?? null) === $targetRombelId) {
                return $pilihan;
            }
        }

        return $siswa['anggota_pilihan'] ?? null;
    }

    private function buildAkhirBreakdown(array $raw): array
    {
        $semesters = $raw['semesters'] ?? [];
        $mapelList = $raw['mapel_list'] ?? [];
        $siswaList = $raw['siswa_list'] ?? [];
        $breakdown = [];

        foreach ($mapelList as $mapel) {
            $mapelId = $mapel['mata_pelajaran_id'] ?? null;
            $rows = [];

            foreach ($siswaList as $siswa) {
                $mapelEntry = $mapelId !== null ? ($siswa['nilai_per_mapel'][$mapelId] ?? []) : [];
                $nilai = $mapelEntry['rata_rata'] ?? null;
                $perSemester = $mapelEntry['per_semester'] ?? [];

                $seqScores = [];
                foreach ($semesters as $sem) {
                    $semId = (string) ($sem['semester_id'] ?? '');
                    $val = $perSemester[$semId] ?? null;
                    if (is_numeric($val)) {
                        $seqScores[] = [
                            'semester_id' => $semId,
                            'label' => $sem['label'] ?? $semId,
                            'nilai' => (float) $val,
                        ];
                    }
                }

                $downTransitions = [];
                for ($i = 1; $i < count($seqScores); $i++) {
                    $prev = $seqScores[$i - 1];
                    $curr = $seqScores[$i];
                    if ($curr['nilai'] < $prev['nilai']) {
                        $delta = round($curr['nilai'] - $prev['nilai'], 2);
                        $downTransitions[] = [
                            'from_sem' => $prev['label'],
                            'to_sem' => $curr['label'],
                            'from_nilai' => fmod($prev['nilai'], 1.0) === 0.0 ? (int) $prev['nilai'] : $prev['nilai'],
                            'to_nilai' => fmod($curr['nilai'], 1.0) === 0.0 ? (int) $curr['nilai'] : $curr['nilai'],
                            'delta' => fmod($delta, 1.0) === 0.0 ? (int) $delta : $delta,
                        ];
                    }
                }

                $latestTrend = 'none';
                $latestPrev = null;
                $latestDelta = null;
                if (count($seqScores) >= 2) {
                    $prevLast = $seqScores[count($seqScores) - 2]['nilai'];
                    $last = $seqScores[count($seqScores) - 1]['nilai'];
                    $latestPrev = fmod($prevLast, 1.0) === 0.0 ? (int) $prevLast : $prevLast;
                    [$latestTrend, $latestDelta] = $this->computeTrend($last, $prevLast);
                }

                $rows[] = [
                    'peserta_didik_id' => $siswa['peserta_didik_id'] ?? null,
                    'nama' => $siswa['nama'] ?? '-',
                    'nisn' => $siswa['nisn'] ?? '-',
                    'semester_count' => $siswa['semester_count'] ?? 0,
                    'is_incomplete' => (bool) ($siswa['is_incomplete'] ?? false),
                    'nilai' => $nilai,
                    'prev_nilai' => $latestPrev,
                    'delta' => $latestDelta,
                    'latest_trend' => $latestTrend,
                    'has_drop' => count($downTransitions) > 0,
                    'down_transitions' => $downTransitions,
                ];
            }

            $breakdown[] = [
                'mata_pelajaran_id' => $mapelId,
                'mapel_key' => (string) $mapelId,
                'nama_mata_pelajaran' => $mapel['nama_mata_pelajaran'] ?? '-',
                'siswa' => $rows,
            ];
        }

        return [
            'mapel_breakdown' => $breakdown,
            'max_semester_count' => $raw['max_semester_count'] ?? 6,
            'shared_mapel_warnings' => $raw['shared_mapel_warnings'] ?? [],
        ];
    }

    public function summary(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfNotAdmin($request)) {
            return $denied;
        }

        $validated = $this->validateSummaryRequest($request);
        $validated['sekolah_id'] = (string) $request->user()->sekolah_id;

        try {
            $dataset = $this->collectSummaryDataset($validated);
            if ($dataset['rombels']->isEmpty()) {
                return response()->json([
                    'status' => 'success',
                    'data' => [
                        'totals' => [
                            'total_rombel' => 0,
                            'rombel_bermasalah' => 0,
                            'total_missing' => 0,
                            'total_drop' => 0,
                            'total_below_kkm' => 0,
                        ],
                        'items' => [],
                    ],
                ]);
            }

            $items = [];
            $totalBermasalah = 0;
            $totalMissing = 0;
            $totalDrop = 0;
            $totalBelowKkm = 0;

            foreach ($dataset['rombels'] as $rombel) {
                $rbId = $rombel->rombongan_belajar_id;
                $merdeka = $rombel->kurikulum ? merdeka($rombel->kurikulum->nama_kurikulum) : false;
                $students = $dataset['anggotaByRombel'][$rbId] ?? [];
                $mapelList = $this->getRombelMapelList($rbId, $students, $dataset['pilihanByPd'], $dataset['pembelajaranByRombel']);

                $missingCount = 0;
                $dropCount = 0;
                $belowKkmCount = 0;

                foreach ($mapelList as $pb) {
                    $jenisRombel = (int) ($pb->rombongan_belajar?->jenis_rombel ?? 1);
                    $reguler = $jenisRombel === 1;

                    foreach ($students as $st) {
                        $pdId = $st->peserta_didik_id;
                        $arId = $reguler
                            ? $st->anggota_rombel_id
                            : ($dataset['pilihanByPd'][$pdId][$pb->rombongan_belajar_id] ?? null);

                        if (! $reguler && $arId === null) {
                            continue;
                        }

                        $eval = $this->evaluateSummaryCell(
                            $pb,
                            $pdId,
                            $arId,
                            $merdeka,
                            $reguler,
                            $dataset['isPpa'],
                            $dataset['nilaiByPbAr'],
                            $dataset['prevScoresByPd'],
                            $dataset['kkmGlobal'],
                            $dataset['kkmPerMapel']
                        );

                        if ($eval['missing']) {
                            $missingCount++;
                            continue;
                        }
                        if ($eval['drop']) {
                            $dropCount++;
                        }
                        if ($eval['below_kkm']) {
                            $belowKkmCount++;
                        }
                    }
                }

                $issueTotal = $missingCount + $dropCount + $belowKkmCount;
                if ($issueTotal > 0) {
                    $totalBermasalah++;
                }
                $totalMissing += $missingCount;
                $totalDrop += $dropCount;
                $totalBelowKkm += $belowKkmCount;

                $items[] = [
                    'rombongan_belajar_id' => $rbId,
                    'nama' => $rombel->nama,
                    'tingkat' => (int) $rombel->tingkat,
                    'wali_kelas_nama' => $rombel->wali_kelas?->nama ?? '-',
                    'total_siswa' => count($students),
                    'total_mapel' => count($mapelList),
                    'missing_count' => $missingCount,
                    'drop_count' => $dropCount,
                    'below_kkm_count' => $belowKkmCount,
                    'issue_total' => $issueTotal,
                ];
            }

            return response()->json([
                'status' => 'success',
                'data' => [
                    'totals' => [
                        'total_rombel' => count($items),
                        'rombel_bermasalah' => $totalBermasalah,
                        'total_missing' => $totalMissing,
                        'total_drop' => $totalDrop,
                        'total_below_kkm' => $totalBelowKkm,
                    ],
                    'items' => $items,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse(
                'LegerViewController::summary failed',
                'Gagal memuat ringkasan kesehatan nilai rombel',
                $e,
                [
                    'sekolah_id' => $validated['sekolah_id'],
                    'semester_id' => $validated['semester_id'],
                ]
            );
        }
    }

    public function mapelSummary(Request $request): JsonResponse
    {
        if ($denied = $this->denyIfNotAdmin($request)) {
            return $denied;
        }

        $validated = $this->validateSummaryRequest($request);
        $validated['sekolah_id'] = (string) $request->user()->sekolah_id;

        try {
            $dataset = $this->collectSummaryDataset($validated);
            if ($dataset['rombels']->isEmpty()) {
                return response()->json([
                    'status' => 'success',
                    'data' => [
                        'totals' => [
                            'total_mapel' => 0,
                            'mapel_bermasalah' => 0,
                            'total_missing' => 0,
                            'total_drop' => 0,
                            'total_below_kkm' => 0,
                        ],
                        'items' => [],
                    ],
                ]);
            }

            $mapelGroups = [];

            foreach ($dataset['rombels'] as $rombel) {
                $rbId = $rombel->rombongan_belajar_id;
                $merdeka = $rombel->kurikulum ? merdeka($rombel->kurikulum->nama_kurikulum) : false;
                $students = $dataset['anggotaByRombel'][$rbId] ?? [];
                $mapelList = $this->getRombelMapelList($rbId, $students, $dataset['pilihanByPd'], $dataset['pembelajaranByRombel']);

                foreach ($mapelList as $pb) {
                    $jenisRombel = (int) ($pb->rombongan_belajar?->jenis_rombel ?? 1);
                    $reguler = $jenisRombel === 1;
                    $mapelId = (string) ($pb->mata_pelajaran_id ?? '');
                    $namaMapel = (string) ($pb->nama_mata_pelajaran ?? '-');
                    $groupKey = $reguler
                        ? 'reguler:' . $mapelId
                        : $this->resolveMapelTrendKey($mapelId, $namaMapel, $jenisRombel);

                    if (! isset($mapelGroups[$groupKey])) {
                        $mapelGroups[$groupKey] = [
                            'mapel_key' => $groupKey,
                            'mata_pelajaran_id' => $mapelId,
                            'nama_mata_pelajaran' => $namaMapel,
                            'is_pilihan' => ! $reguler,
                            'total_siswa' => 0,
                            'missing_count' => 0,
                            'drop_count' => 0,
                            'below_kkm_count' => 0,
                            'rombel_entries' => [],
                        ];
                    }

                    $guruDapodikNama = $pb->guru?->nama ?? '-';
                    $guruNama = $pb->pengajar?->nama ?? $guruDapodikNama;

                    $entryKey = $rbId . '|' . $pb->pembelajaran_id;
                    if (! isset($mapelGroups[$groupKey]['rombel_entries'][$entryKey])) {
                        $mapelGroups[$groupKey]['rombel_entries'][$entryKey] = [
                            'rombongan_belajar_id' => $rbId,
                            'nama_rombel' => $rombel->nama,
                            'tingkat' => (int) $rombel->tingkat,
                            'guru_nama' => $guruNama,
                            'guru_dapodik_nama' => $guruDapodikNama,
                            'total_siswa' => 0,
                            'missing_count' => 0,
                            'drop_count' => 0,
                            'below_kkm_count' => 0,
                        ];
                    }

                    foreach ($students as $st) {
                        $pdId = $st->peserta_didik_id;
                        $arId = $reguler
                            ? $st->anggota_rombel_id
                            : ($dataset['pilihanByPd'][$pdId][$pb->rombongan_belajar_id] ?? null);

                        if (! $reguler && $arId === null) {
                            continue;
                        }

                        $mapelGroups[$groupKey]['total_siswa']++;
                        $mapelGroups[$groupKey]['rombel_entries'][$entryKey]['total_siswa']++;

                        $eval = $this->evaluateSummaryCell(
                            $pb,
                            $pdId,
                            $arId,
                            $merdeka,
                            $reguler,
                            $dataset['isPpa'],
                            $dataset['nilaiByPbAr'],
                            $dataset['prevScoresByPd'],
                            $dataset['kkmGlobal'],
                            $dataset['kkmPerMapel']
                        );

                        if ($eval['missing']) {
                            $mapelGroups[$groupKey]['missing_count']++;
                            $mapelGroups[$groupKey]['rombel_entries'][$entryKey]['missing_count']++;
                            continue;
                        }
                        if ($eval['drop']) {
                            $mapelGroups[$groupKey]['drop_count']++;
                            $mapelGroups[$groupKey]['rombel_entries'][$entryKey]['drop_count']++;
                        }
                        if ($eval['below_kkm']) {
                            $mapelGroups[$groupKey]['below_kkm_count']++;
                            $mapelGroups[$groupKey]['rombel_entries'][$entryKey]['below_kkm_count']++;
                        }
                    }
                }
            }

            $items = [];
            $mapelBermasalah = 0;
            $totalMissing = 0;
            $totalDrop = 0;
            $totalBelowKkm = 0;

            foreach ($mapelGroups as $group) {
                $rombelsOut = [];
                $distinctRombelIds = [];
                foreach ($group['rombel_entries'] as $entry) {
                    $distinctRombelIds[$entry['rombongan_belajar_id']] = true;
                    $entry['issue_total'] = $entry['missing_count'] + $entry['drop_count'] + $entry['below_kkm_count'];
                    $rombelsOut[] = $entry;
                }

                usort($rombelsOut, function ($a, $b) {
                    if ($a['issue_total'] !== $b['issue_total']) {
                        return $b['issue_total'] <=> $a['issue_total'];
                    }
                    if ($a['tingkat'] !== $b['tingkat']) {
                        return $a['tingkat'] <=> $b['tingkat'];
                    }

                    return strcmp((string) $a['nama_rombel'], (string) $b['nama_rombel']);
                });

                $issueTotal = $group['missing_count'] + $group['drop_count'] + $group['below_kkm_count'];
                if ($issueTotal > 0) {
                    $mapelBermasalah++;
                }
                $totalMissing += $group['missing_count'];
                $totalDrop += $group['drop_count'];
                $totalBelowKkm += $group['below_kkm_count'];

                $items[] = [
                    'mapel_key' => $group['mapel_key'],
                    'mata_pelajaran_id' => $group['mata_pelajaran_id'],
                    'nama_mata_pelajaran' => $group['nama_mata_pelajaran'],
                    'is_pilihan' => $group['is_pilihan'],
                    'total_rombel' => count($distinctRombelIds),
                    'total_siswa' => $group['total_siswa'],
                    'missing_count' => $group['missing_count'],
                    'drop_count' => $group['drop_count'],
                    'below_kkm_count' => $group['below_kkm_count'],
                    'issue_total' => $issueTotal,
                    'rombels' => $rombelsOut,
                ];
            }

            usort($items, function ($a, $b) {
                if ($a['issue_total'] !== $b['issue_total']) {
                    return $b['issue_total'] <=> $a['issue_total'];
                }

                return strcmp((string) $a['nama_mata_pelajaran'], (string) $b['nama_mata_pelajaran']);
            });

            return response()->json([
                'status' => 'success',
                'data' => [
                    'totals' => [
                        'total_mapel' => count($items),
                        'mapel_bermasalah' => $mapelBermasalah,
                        'total_missing' => $totalMissing,
                        'total_drop' => $totalDrop,
                        'total_below_kkm' => $totalBelowKkm,
                    ],
                    'items' => $items,
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->serverErrorResponse(
                'LegerViewController::mapelSummary failed',
                'Gagal memuat ringkasan kesehatan nilai per mata pelajaran',
                $e,
                [
                    'sekolah_id' => $validated['sekolah_id'],
                    'semester_id' => $validated['semester_id'],
                ]
            );
        }
    }

    private function validateSummaryRequest(Request $request): array
    {
        return $request->validate([
            'sekolah_id' => ['required', 'string'],
            'semester_id' => ['required', 'string'],
            'tingkat' => ['nullable', 'integer', 'in:10,11,12,13'],
            'kkm_global' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'kkm_per_mapel' => ['nullable', 'array'],
            'kkm_per_mapel.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], [
            'sekolah_id.required' => 'Identitas sekolah wajib diisi.',
            'semester_id.required' => 'Identitas semester wajib diisi.',
            'tingkat.in' => 'Tingkat kelas tidak valid.',
        ]);
    }

    private function collectSummaryDataset(array $validated): array
    {
        $sekolahId = (string) $validated['sekolah_id'];
        $semesterId = (string) $validated['semester_id'];
        $tingkat = isset($validated['tingkat']) ? (int) $validated['tingkat'] : null;
        $kkmGlobal = array_key_exists('kkm_global', $validated) && $validated['kkm_global'] !== null
            ? (float) $validated['kkm_global']
            : null;
        $kkmPerMapel = is_array($validated['kkm_per_mapel'] ?? null) ? $validated['kkm_per_mapel'] : [];

        $rombelQuery = RombonganBelajar::query()
            ->with(['kurikulum:kurikulum_id,nama_kurikulum', 'wali_kelas:guru_id,nama'])
            ->where('jenis_rombel', 1)
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId);

        if ($tingkat !== null) {
            $rombelQuery->where('tingkat', $tingkat);
        }

        $rombels = $rombelQuery->orderBy('tingkat')->orderBy('nama')->get();
        if ($rombels->isEmpty()) {
            return [
                'rombels' => $rombels,
                'anggotaByRombel' => [],
                'pilihanByPd' => [],
                'pembelajaranByRombel' => [],
                'nilaiByPbAr' => [],
                'prevScoresByPd' => [],
                'isPpa' => is_ppa($semesterId),
                'kkmGlobal' => $kkmGlobal,
                'kkmPerMapel' => $kkmPerMapel,
            ];
        }

        $rombelIds = $rombels->pluck('rombongan_belajar_id')->all();

        $regAnggota = AnggotaRombel::query()
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->get(['anggota_rombel_id', 'rombongan_belajar_id', 'peserta_didik_id']);

        $anggotaByRombel = [];
        $allPdIds = [];
        $allAnggotaIds = [];
        foreach ($regAnggota as $ar) {
            $anggotaByRombel[$ar->rombongan_belajar_id][] = $ar;
            $allAnggotaIds[] = $ar->anggota_rombel_id;
            if (is_string($ar->peserta_didik_id) && Str::isUuid($ar->peserta_didik_id)) {
                $allPdIds[$ar->peserta_didik_id] = true;
            }
        }
        $uniquePdIds = array_keys($allPdIds);

        $pilihanByPd = [];
        $pilihanRombelIds = [];
        if ($uniquePdIds !== []) {
            $pilihanAnggota = AnggotaRombel::query()
                ->whereIn('peserta_didik_id', $uniquePdIds)
                ->where('semester_id', $semesterId)
                ->whereHas('rombongan_belajar', function ($q) use ($semesterId, $sekolahId) {
                    $q->where('sekolah_id', $sekolahId)
                        ->where('semester_id', $semesterId)
                        ->where('jenis_rombel', 16);
                })
                ->get(['anggota_rombel_id', 'rombongan_belajar_id', 'peserta_didik_id']);

            foreach ($pilihanAnggota as $pa) {
                $pilihanByPd[$pa->peserta_didik_id][$pa->rombongan_belajar_id] = $pa->anggota_rombel_id;
                $pilihanRombelIds[$pa->rombongan_belajar_id] = true;
                $allAnggotaIds[] = $pa->anggota_rombel_id;
            }
        }

        $allTargetRombelIds = array_values(array_unique(array_merge($rombelIds, array_keys($pilihanRombelIds))));
        $pembelajaranRows = Pembelajaran::query()
            ->with([
                'rombongan_belajar:rombongan_belajar_id,jenis_rombel',
                'guru:guru_id,nama',
                'pengajar:guru_id,nama',
            ])
            ->whereIn('rombongan_belajar_id', $allTargetRombelIds)
            ->whereNull('induk_pembelajaran_id')
            ->whereNotNull('kelompok_id')
            ->whereNotNull('no_urut')
            ->orderBy('kelompok_id')
            ->orderBy('no_urut')
            ->get([
                'pembelajaran_id',
                'rombongan_belajar_id',
                'mata_pelajaran_id',
                'nama_mata_pelajaran',
                'guru_id',
                'guru_pengajar_id',
                'rasio_p',
                'rasio_k',
            ]);

        $pembelajaranByRombel = [];
        $allPembelajaranIds = [];
        foreach ($pembelajaranRows as $pb) {
            $pembelajaranByRombel[$pb->rombongan_belajar_id][] = $pb;
            $allPembelajaranIds[] = $pb->pembelajaran_id;
        }

        $nilaiByPbAr = [];
        if ($allAnggotaIds !== [] && $allPembelajaranIds !== []) {
            $nilaiRows = NilaiAkhir::query()
                ->whereIn('anggota_rombel_id', array_values(array_unique($allAnggotaIds)))
                ->whereIn('pembelajaran_id', array_values(array_unique($allPembelajaranIds)))
                ->whereIn('kompetensi_id', [1, 2, 4])
                ->get(['pembelajaran_id', 'anggota_rombel_id', 'kompetensi_id', 'nilai']);

            foreach ($nilaiRows as $nr) {
                $nilaiByPbAr[$nr->pembelajaran_id][$nr->anggota_rombel_id][(int) $nr->kompetensi_id] = (float) $nr->nilai;
            }
        }

        $isPpa = is_ppa($semesterId);
        $prevData = $this->buildPreviousSemesterMap(
            array_map(fn ($id) => ['peserta_didik_id' => $id], $uniquePdIds),
            $semesterId,
            $isPpa
        );

        return [
            'rombels' => $rombels,
            'anggotaByRombel' => $anggotaByRombel,
            'pilihanByPd' => $pilihanByPd,
            'pembelajaranByRombel' => $pembelajaranByRombel,
            'nilaiByPbAr' => $nilaiByPbAr,
            'prevScoresByPd' => $prevData['scores'],
            'isPpa' => $isPpa,
            'kkmGlobal' => $kkmGlobal,
            'kkmPerMapel' => $kkmPerMapel,
        ];
    }

    private function getRombelMapelList(string $rbId, array $students, array $pilihanByPd, array $pembelajaranByRombel): array
    {
        $rbPilihanIds = [];
        foreach ($students as $st) {
            foreach (array_keys($pilihanByPd[$st->peserta_didik_id] ?? []) as $pRbId) {
                $rbPilihanIds[$pRbId] = true;
            }
        }

        $mapelList = $pembelajaranByRombel[$rbId] ?? [];
        foreach (array_keys($rbPilihanIds) as $pRbId) {
            foreach ($pembelajaranByRombel[$pRbId] ?? [] as $pb) {
                $mapelList[] = $pb;
            }
        }

        return $mapelList;
    }

    private function evaluateSummaryCell(
        Pembelajaran $pb,
        string $pdId,
        string $arId,
        bool $merdeka,
        bool $reguler,
        bool $isPpa,
        array $nilaiByPbAr,
        array $prevScoresByPd,
        ?float $kkmGlobal,
        array $kkmPerMapel
    ): array {
        $komp = $nilaiByPbAr[$pb->pembelajaran_id][$arId] ?? [];
        $nilai = null;
        if ($merdeka || ! $reguler) {
            $nilai = $komp[4] ?? null;
        } elseif ($isPpa) {
            $nilai = $komp[1] ?? null;
        } elseif (isset($komp[1], $komp[2])) {
            $rasioP = (float) ($pb->rasio_p ?? 50);
            $rasioK = (float) ($pb->rasio_k ?? 50);
            $nilai = (int) ceil((($komp[1] * $rasioP) + ($komp[2] * $rasioK)) / 100);
        }

        if ($nilai === null) {
            return ['missing' => true, 'drop' => false, 'below_kkm' => false];
        }

        $jenisRombel = (int) ($pb->rombongan_belajar?->jenis_rombel ?? 1);
        $mapelId = (string) ($pb->mata_pelajaran_id ?? '');
        $mapelKey = $this->resolveMapelTrendKey(
            $mapelId,
            (string) ($pb->nama_mata_pelajaran ?? ''),
            $jenisRombel
        );
        $prevNilai = $prevScoresByPd[$pdId][$mapelKey] ?? null;
        [$trend] = $this->computeTrend($nilai, $prevNilai);

        $effectiveKkm = $this->resolveEffectiveKkm($mapelId, $kkmGlobal, $kkmPerMapel);

        return [
            'missing' => false,
            'drop' => $trend === 'down',
            'below_kkm' => $effectiveKkm !== null && (float) $nilai < $effectiveKkm,
        ];
    }

    private function resolveEffectiveKkm(string $mataPelajaranId, ?float $kkmGlobal, array $kkmPerMapel): ?float
    {
        if ($mataPelajaranId !== '' && array_key_exists($mataPelajaranId, $kkmPerMapel) && is_numeric($kkmPerMapel[$mataPelajaranId])) {
            return (float) $kkmPerMapel[$mataPelajaranId];
        }

        return $kkmGlobal;
    }
}
