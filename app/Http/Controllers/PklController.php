<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\PraktikKerjaLapangan;
use App\Models\RombonganBelajar;
use App\Models\Dudi;
use App\Models\AktPd;
use App\Models\PesertaDidik;
use App\Models\TujuanPembelajaran;
use App\Models\TpPkl;
use App\Models\PdPkl;
use App\Models\NilaiPkl;
use App\Models\AbsensiPkl;
use App\Models\AnggotaAktPd;
use App\Models\Pembelajaran;

class PklController extends Controller
{
    private function resolvePklGuruIds($guruId, $semesterId = null, $rombonganBelajarId = null): array
    {
        $dapodikGuruIds = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->when($semesterId, function ($query) use ($semesterId) {
                $query->where('semester_id', $semesterId);
            })
            ->when($rombonganBelajarId, function ($query) use ($rombonganBelajarId) {
                $query->where('rombongan_belajar_id', $rombonganBelajarId);
            })
            ->where(function ($query) use ($guruId) {
                $query->where('guru_pengajar_id', $guruId)
                    ->orWhereHas('pengajarTambahan', fn ($q) => $q->whereKey($guruId));
            })
            ->pluck('guru_id')
            ->filter()
            ->all();

        return array_values(array_unique(array_merge([$guruId], $dapodikGuruIds)));
    }
    private function resolveEffectivePklGuruId($guruId, $semesterId, $rombonganBelajarId, $sekolahId = null)
    {
        $sekolahId = $sekolahId ?: request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return $guruId;
        }
        $dapodikGuruId = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->where('sekolah_id', $sekolahId)
            ->where(function ($query) use ($guruId) {
                $query->where('guru_pengajar_id', $guruId)
                    ->orWhereHas('pengajarTambahan', fn ($q) => $q->whereKey($guruId));
            })
            ->where('semester_id', $semesterId)
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->orderBy('pembelajaran_id')
            ->value('guru_id');

        return $dapodikGuruId ?: $guruId;
    }
    private function resolveEffectivePklScope($guruId, $semesterId = null, $rombonganBelajarId = null): array
    {
        $effective = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->when($semesterId, function ($query) use ($semesterId) {
                $query->where('semester_id', $semesterId);
            })
            ->when($rombonganBelajarId, function ($query) use ($rombonganBelajarId) {
                $query->where('rombongan_belajar_id', $rombonganBelajarId);
            })
            ->where(function ($query) use ($guruId) {
                $query->where('guru_pengajar_id', $guruId)
                    ->orWhereHas('pengajarTambahan', fn ($q) => $q->whereKey($guruId))
                    ->orWhere(function ($q) use ($guruId) {
                        $q->where('guru_id', $guruId)
                            ->where(function ($q2) {
                                $q2->whereNull('guru_pengajar_id')
                                    ->orWhereColumn('guru_pengajar_id', 'guru_id');
                            });
                    });
            })
            ->get(['rombongan_belajar_id', 'guru_id', 'nama_mata_pelajaran']);

        if ($effective->isEmpty()) {
            $hasDelegatedOnly = Pembelajaran::where('mata_pelajaran_id', 800001000)
                ->when($semesterId, function ($query) use ($semesterId) {
                    $query->where('semester_id', $semesterId);
                })
                ->when($rombonganBelajarId, function ($query) use ($rombonganBelajarId) {
                    $query->where('rombongan_belajar_id', $rombonganBelajarId);
                })
                ->where('guru_id', $guruId)
                ->whereNotNull('guru_pengajar_id')
                ->where('guru_pengajar_id', '!=', $guruId)
                ->exists();

            return [
                'has_pembelajaran' => $hasDelegatedOnly,
                'groups' => [],
                'guru_ids' => $hasDelegatedOnly ? [] : [$guruId],
            ];
        }

        $dapodikGuruIds = $effective->pluck('guru_id')->filter()->unique()->values()->all();
        $rombelIds = $effective->pluck('rombongan_belajar_id')->filter()->unique()->values()->all();

        $totalCounts = Pembelajaran::where('mata_pelajaran_id', 800001000)
            ->when($semesterId, function ($query) use ($semesterId) {
                $query->where('semester_id', $semesterId);
            })
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->whereIn('guru_id', $dapodikGuruIds)
            ->get(['rombongan_belajar_id', 'guru_id'])
            ->groupBy(fn ($item) => $item->rombongan_belajar_id . '|' . $item->guru_id)
            ->map->count();

        $groups = [];
        foreach ($effective->groupBy(fn ($item) => $item->rombongan_belajar_id . '|' . $item->guru_id) as $key => $items) {
            $first = $items->first();
            $totalForPair = $totalCounts->get($key, $items->count());
            $juduls = $this->expandPklJudulCandidates(
                $items->pluck('nama_mata_pelajaran')->all()
            );

            $groups[] = [
                'rombongan_belajar_id' => $first->rombongan_belajar_id,
                'guru_id' => $first->guru_id,
                'filter_by_judul' => $totalForPair > 1 && !empty($juduls),
                'juduls' => $juduls,
            ];
        }

        return [
            'has_pembelajaran' => true,
            'groups' => $groups,
            'guru_ids' => array_values(array_unique(array_merge([$guruId], $dapodikGuruIds))),
        ];
    }
    private function expandPklJudulCandidates(array $names): array
    {
        $candidates = [];
        foreach ($names as $name) {
            $normalized = strtolower(trim((string) $name));
            if ($normalized === '' || $normalized === 'praktik kerja lapangan') {
                continue;
            }
            $base = preg_replace('/^pkl[\s_.:-]+/', '', $normalized);
            $candidates[] = $normalized;
            if ($base !== '') {
                $candidates[] = $base;
                $candidates[] = 'pkl_' . $base;
                $candidates[] = 'pkl ' . $base;
                $candidates[] = 'pkl-' . $base;
            }
        }
        return array_values(array_unique($candidates));
    }
    private function applyEffectivePklScope($query, array $scope): void
    {
        if (!$scope['has_pembelajaran']) {
            $query->whereIn('guru_id', $scope['guru_ids']);
            return;
        }

        if (empty($scope['groups'])) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where(function ($outer) use ($scope) {
            foreach ($scope['groups'] as $group) {
                $outer->orWhere(function ($q) use ($group) {
                    $q->where('rombongan_belajar_id', $group['rombongan_belajar_id'])
                        ->where('guru_id', $group['guru_id']);
                    if ($group['filter_by_judul']) {
                        $juduls = $group['juduls'];
                        $q->whereHas('akt_pd', function ($aktQuery) use ($juduls) {
                            $aktQuery->whereIn(\DB::raw('LOWER(akt_pd.judul_akt_pd)'), $juduls);
                        });
                    }
                });
            }
        });
    }
    private function applyEffectiveAktPdScope($query, array $scope, bool $ignoreJudulFilter = false): void
    {
        if (!$scope['has_pembelajaran']) {
            $query->whereHas('bimbing_pd', function ($bimbingQuery) use ($scope) {
                $bimbingQuery->whereIn('guru_id', $scope['guru_ids']);
            });
            return;
        }

        if (empty($scope['groups'])) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where(function ($outer) use ($scope, $ignoreJudulFilter) {
            foreach ($scope['groups'] as $group) {
                $outer->orWhere(function ($q) use ($group, $ignoreJudulFilter) {
                    $q->whereHas('bimbing_pd', function ($bimbingQuery) use ($group) {
                        $bimbingQuery->where('guru_id', $group['guru_id']);
                    });
                    if (!$ignoreJudulFilter && $group['filter_by_judul']) {
                        $juduls = $group['juduls'];
                        $q->whereIn(\DB::raw('LOWER(akt_pd.judul_akt_pd)'), $juduls);
                    }
                });
            }
        });
    }
    public function index(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses data PKL.',
            ], 403);
        }
        $scope = $this->resolveEffectivePklScope(request()->guru_id, request()->semester_id);
        $guruIds = $scope['guru_ids'];
        $allowedSorts = ['created_at', 'updated_at', 'tanggal_mulai', 'tanggal_selesai', 'instruktur'];
        $sortAliases = ['tanggal_mulai_str' => 'tanggal_mulai', 'tanggal_selesai_str' => 'tanggal_selesai'];
        $rawSort = $sortAliases[request()->sortby] ?? request()->sortby;
        $sortBy = in_array($rawSort, $allowedSorts, true) ? $rawSort : 'created_at';
        $sortDir = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = PraktikKerjaLapangan::where(function($query) use ($scope, $sekolahId){
            $this->applyEffectivePklScope($query, $scope);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', $sekolahId);
        })->with([
            'rombongan_belajar' => function($query) use ($guruIds){
                $query->withCount([
                    'anggota_rombel' => function($query) use ($guruIds){
                        $query->whereHas('peserta_didik', function($query) use ($guruIds){
                            $query->whereHas('pd_pkl', function($query) use ($guruIds){
                                $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds){
                                    $query->whereIn('guru_id', $guruIds);
                                });
                            });
                        });
                    },
                ]);
            },
            'akt_pd.dudi'
        ])->withCount('pd_pkl')->orderBy($sortBy, $sortDir)
        ->when(request()->q, function($query){
            $needle = '%' . strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle){
                $search->whereRaw('LOWER(instruktur) LIKE ?', [$needle]);
                $search->orWhereHas('rombongan_belajar', function($query) use ($needle){
                    $query->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                });
                $search->orWhereHas('akt_pd', function($query) use ($needle){
                    $query->whereRaw('LOWER(judul_akt_pd) LIKE ?', [$needle])
                        ->orWhereHas('dudi', function($dudiQuery) use ($needle){
                            $dudiQuery->whereRaw('LOWER(dudi.nama) LIKE ?', [$needle]);
                        });
                });
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);
    }
    public function simpan(){
        request()->validate(
            [
                'tingkat' => 'required',
                'rombongan_belajar_id' => 'required',
                'dudi_id' => 'required',
                'akt_pd_id' => 'required',
                'tanggal_mulai' => 'required',
                'tanggal_selesai' => 'required',
                'instruktur' => 'required',
            ],
            [
                'tingkat.required' => 'Tingkat Kelas tidak boleh kosong!',
                'rombongan_belajar_id.required' => 'Rombongan Belajar tidak boleh kosong!',
                'dudi_id.required' => 'DUDI tidak boleh kosong!',
                'akt_pd_id.required' => 'Perjanjian Kerja Sama (PKS) tidak boleh kosong!',
                'tanggal_mulai.required' => 'Tanggal Mulai tidak boleh kosong!',
                'tanggal_selesai.required' => 'Tanggal Selesai tidak boleh kosong!',
                'instruktur.required' => 'Nama Lengkap Instruktur tidak boleh kosong!',
            ]
        );
        $insert = 0;
        if(request()->tp_id){
            $user = request()->user();
            $sekolahId = $user?->sekolah_id;
            if (!$sekolahId) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anda tidak berhak menyimpan perencanaan PKL.',
                ], 403);
            }
            $rombelValid = RombonganBelajar::where('sekolah_id', $sekolahId)
                ->where('rombongan_belajar_id', request()->rombongan_belajar_id)
                ->exists();
            if (!$rombelValid) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rombongan belajar tidak ditemukan.',
                ], 404);
            }
            $effectiveGuruId = $this->resolveEffectivePklGuruId(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id, $sekolahId);
            $pkl = PraktikKerjaLapangan::create([
                'sekolah_id' => $sekolahId,
                'guru_id' => $effectiveGuruId,
                'rombongan_belajar_id' => request()->rombongan_belajar_id,
                'akt_pd_id' => request()->akt_pd_id,
                'tanggal_mulai' => request()->tanggal_mulai,
                'tanggal_selesai' => request()->tanggal_selesai,
                'semester_id' => request()->semester_id,
                'instruktur' => request()->instruktur,
                'nip' => request()->nip,
            ]);
            foreach(request()->tp_id as $tp_id){
                TpPkl::create([
                    'tp_id' => $tp_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
                $insert++;
            }
            $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->where('akt_pd_id', request()->akt_pd_id)->get();
            foreach($anggota_akt_pd as $anggota){
                PdPkl::create([
                    'peserta_didik_id' => $anggota->peserta_didik_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
            }
            if($insert){
                $data = [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => 'Rencana Penilaian PKL berhasil disimpan',
                ];
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rencana Penilaian PKL gagal disimpan. Silahkan coba beberapa saat lagi!',
                ];
            }
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rencana Penilaian PKL gagal disimpan. Pastikan telah memilih Tujuan Pembelajaran!',
            ];
        }
        return response()->json($data);
    }
    public function get_data(){
        $aksi = str_replace('-', '_', (string) request()->data);
        $data = match ($aksi) {
            'rombel' => $this->get_rombel(),
            'dudi' => $this->get_dudi(),
            'akt_pd' => $this->get_akt_pd(),
            'tp' => $this->get_tp(),
            'detil' => $this->get_detil(),
            'pkl' => $this->get_pkl(),
            'siswa' => $this->get_siswa(),
            'rapor' => $this->get_rapor(),
            default => null,
        };
        if ($data === null) {
            return response()->json(['message' => 'Data PKL tidak valid.'], 422);
        }
        return response()->json($data);
    }
    private function get_rombel(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return collect();
        }
        $data = RombonganBelajar::where(function($query) use ($sekolahId){
            if(request()->tingkat){
                $query->where('tingkat', request()->tingkat);
            }
            if(request()->semester_id){
                $query->where('semester_id', request()->semester_id);
            }
            $query->where('sekolah_id', $sekolahId);
            $query->where(function($q){
                $q->whereHas('pembelajaran', function($q2){
                    $q2->where('mata_pelajaran_id', 800001000);
                    $q2->where('semester_id', request()->semester_id);
                    $q2->where(function($q3){
                        $q3->where('guru_id', request()->guru_id)
                           ->orWhere(fn ($q4) => $q4->pengajarYangDitugaskan(request()->guru_id));
                    });
                })->orWhere(function($q2){
                    $q2->whereHas('pembelajaran', function($q3){
                        $q3->where('mata_pelajaran_id', 800001000);
                        $q3->where('semester_id', request()->semester_id);
                    });
                    $q2->whereHas('anggota_rombel.peserta_didik.anggota_akt_pd.akt_pd.bimbing_pd', function($q3){
                        $q3->where('guru_id', request()->guru_id);
                    });
                });
            });
        })->orderBy('nama')->get();
        return $data;
    }
    private function hasStrictAktPdMatch(array $scope): bool
    {
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return false;
        }
        return AktPd::where('sekolah_id', $sekolahId)
            ->whereHas('anggota_akt_pd', function ($query) {
                $query->whereHas('anggota_rombel', function ($query) {
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                });
            })
            ->where(function ($query) use ($scope) {
                $this->applyEffectiveAktPdScope($query, $scope, false);
            })
            ->exists();
    }
    private function get_dudi(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return collect();
        }
        $scope = $this->resolveEffectivePklScope(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $ignoreJudulFilter = collect($scope['groups'])->contains('filter_by_judul', true)
            && !$this->hasStrictAktPdMatch($scope);
        $data = Dudi::where(function($query) use ($scope, $ignoreJudulFilter, $sekolahId){
            $query->where('sekolah_id', $sekolahId);
            $query->whereHas('akt_pd', function($query) use ($scope, $ignoreJudulFilter){
                $query->whereHas('anggota_akt_pd', function($query){
                    $query->whereHas('anggota_rombel', function($query){
                        $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                    });
                });
                $this->applyEffectiveAktPdScope($query, $scope, $ignoreJudulFilter);
            });
        })->orderBy('nama')->get();
        return $data;
    }
    private function get_akt_pd(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return collect();
        }
        $scope = $this->resolveEffectivePklScope(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $ignoreJudulFilter = collect($scope['groups'])->contains('filter_by_judul', true)
            && !$this->hasStrictAktPdMatch($scope);
        $data = AktPd::where(function($query) use ($scope, $ignoreJudulFilter, $sekolahId){
            $query->where('sekolah_id', $sekolahId);
            $query->whereHas('dudi', function($query){
                $query->where('mou.dudi_id', request()->dudi_id);
            });
            $query->whereHas('anggota_akt_pd', function($query){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                });
            });
            $this->applyEffectiveAktPdScope($query, $scope, $ignoreJudulFilter);
        })->with(['pembimbing'])->orderBy('judul_akt_pd')->get();
        return $data;
    }
    private function get_tp(){
        $guruIds = $this->resolvePklGuruIds(request()->guru_id, request()->semester_id);
        $data = TujuanPembelajaran::whereHas('tp_mapel', function($query) use ($guruIds){
            $query->where('mata_pelajaran_id', 800001000)
                ->where('semester_id', request()->semester_id)
                ->where(function ($q) use ($guruIds) {
                    $q->whereIn('guru_id', $guruIds)
                        ->orWhereHas('pengajarTambahan', fn ($guru) => $guru->whereKey(request()->guru_id));
                });
        })->get();
        return $data;
    }
    public function get_detil(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses perencanaan PKL.',
            ], 403);
        }
        $data = PraktikKerjaLapangan::with(['rombongan_belajar', 'tp_pkl'])
            ->where('sekolah_id', $sekolahId)
            ->find(request()->pkl_id);
        if ($data) {
            $activeDapodikIds = AnggotaAktPd::where('akt_pd_id', $data->akt_pd_id)
                ->pluck('peserta_didik_id')
                ->unique()
                ->all();

            $pdPklRows = PdPkl::where('pkl_id', $data->pkl_id)
                ->with(['pd:peserta_didik_id,nama,nisn'])
                ->withCount(['nilai_pkl' => function ($query) use ($data) {
                    $query->where('pkl_id', $data->pkl_id);
                }])
                ->get()
                ->sortBy(function ($item) {
                    return strtolower($item->pd->nama ?? '');
                })
                ->values()
                ->map(function ($item) use ($activeDapodikIds) {
                    return [
                        'pd_pkl_id' => $item->pd_pkl_id,
                        'peserta_didik_id' => $item->peserta_didik_id,
                        'nama' => $item->pd->nama ?? '-',
                        'nisn' => $item->pd->nisn ?? '-',
                        'nilai_pkl_count' => (int) $item->nilai_pkl_count,
                        'ada_di_dapodik' => in_array($item->peserta_didik_id, $activeDapodikIds, true),
                    ];
                });

            $existingPdIds = $pdPklRows->pluck('peserta_didik_id')->all();
            $siswaBaruDapodik = AnggotaAktPd::where('akt_pd_id', $data->akt_pd_id)
                ->whereHas('anggota_rombel', function ($query) use ($data) {
                    $query->where('rombongan_belajar_id', $data->rombongan_belajar_id);
                })
                ->when(!empty($existingPdIds), function ($query) use ($existingPdIds) {
                    $query->whereNotIn('peserta_didik_id', $existingPdIds);
                })
                ->with(['siswa:peserta_didik_id,nama,nisn'])
                ->get()
                ->unique('peserta_didik_id')
                ->sortBy(function ($item) {
                    return strtolower($item->siswa->nama ?? $item->nm_pd ?? '');
                })
                ->values()
                ->map(function ($item) {
                    return [
                        'peserta_didik_id' => $item->peserta_didik_id,
                        'nama' => $item->siswa->nama ?? $item->nm_pd ?? '-',
                        'nisn' => $item->siswa->nisn ?? '-',
                    ];
                });

            $data->setAttribute('pd_pkl', $pdPklRows);
            $data->setAttribute('siswa_baru_dapodik', $siswaBaruDapodik);
        }
        return $data;
    }
    public function save(){
        $insert = 0;
        $text = 'Rencana Penilaian PKL';
        $user = request()->user();
        $sekolahId = $user?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengubah perencanaan PKL.',
            ], 403);
        }
        if (in_array(request()->aksi, ['nilai', 'absen', 'hapus-pd', 'sync-pd', 'hapus', 'edit'], true)) {
            $pklExists = PraktikKerjaLapangan::where('sekolah_id', $sekolahId)
                ->where('pkl_id', request()->pkl_id)
                ->exists();
            if (!$pklExists) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Data perencanaan PKL tidak ditemukan.',
                ], 404);
            }
        }
        if(request()->aksi == 'nilai'){
            $text = 'Nilai PKL';
            foreach((is_array(request()->nilai) ? request()->nilai : []) as $uuid => $nilai){
                $segments = Str::of($uuid)->split('/[\s#]+/');
                $peserta_didik_id = $segments->last();
                $tp_id = $segments->first();
                if ($nilai === null || $nilai === '') {
                    NilaiPkl::where('peserta_didik_id', $peserta_didik_id)
                        ->where('pkl_id', request()->pkl_id)
                        ->where('tp_id', $tp_id)
                        ->delete();
                    $insert++;
                    continue;
                }
                NilaiPkl::updateOrCreate(
                    [
                        'peserta_didik_id' => $peserta_didik_id,
                        'pkl_id' => request()->pkl_id,
                        'tp_id' => $tp_id,
                    ],
                    [
                        'nilai' => $nilai,
                        'deskripsi' => isset(request()->deskripsi[$uuid]) ? request()->deskripsi[$uuid] : NULL,
                    ]
                );
                $insert++;
            }
            foreach((is_array(request()->catatan) ? request()->catatan : []) as $peserta_didik_id => $catatan){
                $find = PdPkl::where('peserta_didik_id', $peserta_didik_id)->where('pkl_id', request()->pkl_id)->first();
                if($find){
                    $find->catatan = $catatan;
                    $find->save();
                }
            }
        } elseif(request()->aksi == 'absen'){
            $text = 'Absensi PKL';
            foreach((is_array(request()->peserta_didik_id) ? request()->peserta_didik_id : []) as $peserta_didik_id){
                AbsensiPkl::updateOrCreate(
                    [
                        'peserta_didik_id' => $peserta_didik_id,
                        'pkl_id' => request()->pkl_id,
                    ],
                    [
                        'sakit' => request()->sakit[$peserta_didik_id],
                        'izin' => request()->izin[$peserta_didik_id],
                        'alpa' => request()->alpa[$peserta_didik_id],
                    ]
                );
                $insert++;
            }
        } elseif(request()->aksi == 'hapus-pd'){
            request()->validate([
                'pkl_id' => 'required',
                'peserta_didik_id' => 'required',
            ]);
            $deleted = DB::transaction(function () {
                $pklId = request()->pkl_id;
                $pdId = request()->peserta_didik_id;
                NilaiPkl::where('pkl_id', $pklId)->where('peserta_didik_id', $pdId)->delete();
                AbsensiPkl::where('pkl_id', $pklId)->where('peserta_didik_id', $pdId)->delete();
                return PdPkl::where('pkl_id', $pklId)->where('peserta_didik_id', $pdId)->delete();
            });
            $data = $deleted
                ? [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => 'Peserta didik berhasil dihapus dari perencanaan PKL',
                ]
                : [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Peserta didik tidak ditemukan pada perencanaan PKL ini',
                ];
            return response()->json($data);
        } elseif(request()->aksi == 'sync-pd'){
            request()->validate([
                'pkl_id' => 'required',
            ]);
            $pkl = PraktikKerjaLapangan::find(request()->pkl_id);
            if (!$pkl) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rencana Penilaian PKL tidak ditemukan',
                ]);
            }
            $anggotaAktPd = AnggotaAktPd::where('akt_pd_id', $pkl->akt_pd_id)
                ->whereHas('anggota_rombel', function ($query) use ($pkl) {
                    $query->where('rombongan_belajar_id', $pkl->rombongan_belajar_id);
                })
                ->get()
                ->unique('peserta_didik_id');
            $addedCount = 0;
            foreach ($anggotaAktPd as $anggota) {
                $pdPkl = PdPkl::firstOrCreate([
                    'peserta_didik_id' => $anggota->peserta_didik_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
                if ($pdPkl->wasRecentlyCreated) {
                    $addedCount++;
                }
            }
            return response()->json([
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $addedCount > 0
                    ? "{$addedCount} peserta didik baru berhasil ditambahkan ke perencanaan PKL"
                    : 'Tidak ada peserta didik baru yang perlu ditambahkan',
                'added_count' => $addedCount,
            ]);
        } elseif(request()->aksi == 'hapus'){
            $find = PraktikKerjaLapangan::find(request()->pkl_id);
            if($find){
                if($find->delete()){
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => 'Rencana Penilaian PKL berhasil dihapus',
                    ];
                } else {
                    $data = [
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Rencana Penilaian PKL Gagal dihapus',
                    ];
                }
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rencana Penilaian PKL tidak ditemukan',
                ];
            }
            return response()->json($data);
        } else {
            request()->validate(
                [
                    'tingkat' => 'required',
                    'rombongan_belajar_id' => 'required',
                    'dudi_id' => 'required',
                    'akt_pd_id' => 'required',
                    'tanggal_mulai' => 'required',
                    'tanggal_selesai' => 'required',
                    'instruktur' => 'required',
                ],
                [
                    'tingkat.required' => 'Tingkat Kelas tidak boleh kosong!',
                    'rombongan_belajar_id.required' => 'Rombongan Belajar tidak boleh kosong!',
                    'dudi_id.required' => 'DUDI tidak boleh kosong!',
                    'akt_pd_id.required' => 'Perjanjian Kerja Sama (PKS) tidak boleh kosong!',
                    'tanggal_mulai.required' => 'Tanggal Mulai tidak boleh kosong!',
                    'tanggal_selesai.required' => 'Tanggal Selesai tidak boleh kosong!',
                    'instruktur.required' => 'Nama Lengkap Instruktur tidak boleh kosong!',
                ]
            );
        }
        if(request()->aksi == 'add'){
            $rombelValid = RombonganBelajar::where('sekolah_id', $sekolahId)
                ->where('rombongan_belajar_id', request()->rombongan_belajar_id)
                ->exists();
            if (!$rombelValid) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rombongan belajar tidak ditemukan.',
                ], 404);
            }
            if(is_array(request()->tp_id) && !empty(request()->tp_id)){
                $effectiveGuruId = $this->resolveEffectivePklGuruId(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id, $sekolahId);
                $pkl = PraktikKerjaLapangan::create([
                    'sekolah_id' => $sekolahId,
                    'guru_id' => $effectiveGuruId,
                    'rombongan_belajar_id' => request()->rombongan_belajar_id,
                    'akt_pd_id' => request()->akt_pd_id,
                    'tanggal_mulai' => request()->tanggal_mulai,
                    'tanggal_selesai' => request()->tanggal_selesai,
                    'semester_id' => request()->semester_id,
                    'instruktur' => request()->instruktur,
                    'nip' => request()->nip,
                ]);
                foreach(request()->tp_id as $tp_id){
                    TpPkl::create([
                        'tp_id' => $tp_id,
                        'pkl_id' => $pkl->pkl_id,
                    ]);
                    $insert++;
                }
                $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                })->where('akt_pd_id', request()->akt_pd_id)->get();
                foreach($anggota_akt_pd as $anggota){
                    PdPkl::create([
                        'peserta_didik_id' => $anggota->peserta_didik_id,
                        'pkl_id' => $pkl->pkl_id,
                    ]);
                }
            }
        }
        if(request()->aksi == 'edit'){
            $rombelValid = RombonganBelajar::where('sekolah_id', $sekolahId)
                ->where('rombongan_belajar_id', request()->rombongan_belajar_id)
                ->exists();
            if (!$rombelValid) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Rombongan belajar tidak ditemukan.',
                ], 404);
            }
            $pkl = PraktikKerjaLapangan::where('sekolah_id', $sekolahId)->find(request()->pkl_id);
            if (!$pkl) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Data perencanaan PKL tidak ditemukan.',
                ], 404);
            }
            $hasTpInput = array_key_exists('tp_id', request()->all());
            $tpIds = $hasTpInput && is_array(request()->tp_id) ? request()->tp_id : [];
            $pkl->rombongan_belajar_id = request()->rombongan_belajar_id;
            $pkl->akt_pd_id = request()->akt_pd_id;
            $pkl->tanggal_mulai = request()->tanggal_mulai;
            $pkl->tanggal_selesai = request()->tanggal_selesai;
            $pkl->semester_id = request()->semester_id;
            $pkl->instruktur = request()->instruktur;
            $pkl->nip = request()->nip;
            $pkl->save();
            if ($hasTpInput) {
                foreach($tpIds as $tp_id){
                    TpPkl::updateOrCreate([
                        'tp_id' => $tp_id,
                        'pkl_id' => $pkl->pkl_id,
                    ]);
                    $insert++;
                }
                TpPkl::where('pkl_id', request()->pkl_id)->whereNotIn('tp_id', $tpIds)->delete();
            }
            $anggota_akt_pd = AnggotaAktPd::whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->where('akt_pd_id', request()->akt_pd_id)->get();
            $peserta_didik_id = [];
            foreach($anggota_akt_pd as $anggota){
                $peserta_didik_id[] = $anggota->peserta_didik_id;
                PdPkl::updateOrCreate([
                    'peserta_didik_id' => $anggota->peserta_didik_id,
                    'pkl_id' => $pkl->pkl_id,
                ]);
            }
            if (!empty($peserta_didik_id)) {
                PdPkl::where('pkl_id', request()->pkl_id)->whereNotIn('peserta_didik_id', $peserta_didik_id)->delete();
            }
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text.' berhasil disimpan',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text.' gagal disimpan. Tidak ada TP terpilih!',
            ];
        }
        return response()->json($data);
    }
    public function get_pkl(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses perencanaan PKL.',
            ], 403);
        }
        $scope = $this->resolveEffectivePklScope(request()->guru_id, request()->semester_id, request()->rombongan_belajar_id);
        $data = PraktikKerjaLapangan::where(function($query) use ($scope, $sekolahId){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            $query->where('sekolah_id', $sekolahId);
            $this->applyEffectivePklScope($query, $scope);
        })->orderBy('created_at')->get();
        return $data;
    }
    public function get_siswa(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses data siswa PKL.',
            ], 403);
        }
        $pklExists = PraktikKerjaLapangan::where('sekolah_id', $sekolahId)
            ->where('pkl_id', request()->pkl_id)
            ->exists();
        if (!$pklExists) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data perencanaan PKL tidak ditemukan.',
            ], 404);
        }
        $data = [
            'siswa' => PesertaDidik::select('peserta_didik_id', 'nama', 'nisn', 'photo')->withWhereHas('pd_pkl', function($query){
                $query->where('pkl_id', request()->pkl_id);
            })->whereHas('anggota_rombel', function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->with([
                'nilai_pkl' => function($query){
                    $query->where('pkl_id', request()->pkl_id);
                },
                'absensi_pkl' => function($query){
                    $query->where('pkl_id', request()->pkl_id);
                }
            ])->orderByRaw('LOWER(nama) ASC')->get(),
            'tp' => TujuanPembelajaran::withWhereHas('tp_pkl', function($query){
                $query->where('pkl_id', request()->pkl_id);
            })->orderBy('deskripsi')->get(),
        ];
        return $data;
    }
    public function get_rapor(){
        $scope = $this->resolveEffectivePklScope(request()->guru_id, request()->semester_id);
        $data = PesertaDidik::select('peserta_didik_id', 'nama', 'nisn', 'photo')->withWhereHas('all_pd_pkl', function($query) use ($scope){
            $query->withCount(['nilai_pkl' => function($query) use ($scope){
                $query->whereHas('praktik_kerja_lapangan', function($query) use ($scope){
                    $this->applyEffectivePklScope($query, $scope);
                    $query->where('semester_id', request()->semester_id);
                });    
            }]);
            $query->withWhereHas('praktik_kerja_lapangan', function($query) use ($scope){
                $this->applyEffectivePklScope($query, $scope);
                $query->where('semester_id', request()->semester_id);
            });
        })->withWhereHas('pd_pkl', function($query) use ($scope){
            $query->withWhereHas('praktik_kerja_lapangan', function($query) use ($scope){
                $this->applyEffectivePklScope($query, $scope);
                $query->where('semester_id', request()->semester_id);
            });
        })->with([
            'kelas' => function($query){
                $query->where('jenis_rombel', 1);
                $query->where('rombongan_belajar.semester_id', request()->semester_id);
            },
        ])->orderByRaw('LOWER(nama) ASC')->get();
        return $data;
    }
}
