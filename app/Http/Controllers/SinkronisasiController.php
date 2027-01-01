<?php

namespace App\Http\Controllers;
set_time_limit(0);
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use App\Models\Semester;
use App\Models\Sekolah;
use App\Models\CapaianPembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\MatevRapor;
use App\Models\SyncLog;
use App\Models\Setting;
use App\Models\MstWilayah;
use App\Models\User;
use App\Models\Role;
use App\Models\Team;
use Carbon\Carbon;
use Storage;
use Artisan;
use DB;

class SinkronisasiController extends Controller
{
    public function __construct()
    {
        set_time_limit(0);
    }
    private function authorizeSyncAdmin(?string $semesterId = null)
    {
        $user = request()->user();
        $semester = $semesterId
            ? Semester::find($semesterId)
            : Semester::where('periode_aktif', 1)->first();
        if (!$semester) {
            $semester = Semester::where('periode_aktif', 1)->first();
        }
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole('admin', $semester->nama)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang memiliki akses sinkronisasi.',
            ], 403);
        }

        return null;
    }

    private function syncProgressFile(?string $sekolahId): ?string
    {
        $clean = basename(trim((string) $sekolahId));
        if ($clean === '' || !preg_match('/^[a-zA-Z0-9\-]+$/', $clean)) {
            return null;
        }

        return 'proses_sync_'.$clean.'.json';
    }

    public function index(){
        if ($denied = $this->authorizeSyncAdmin(request()->input('semester_id'))) {
            return $denied;
        }
        request()->merge(['sekolah_id' => (string) request()->user()->sekolah_id]);
        $file = $this->syncProgressFile(request()->sekolah_id);
        if($file && Storage::disk('public')->exists($file)){
			Storage::disk('public')->delete($file);
		}
        $error = NULL;
        $jam_sinkron = jam_sinkron();
        $data_sinkron = [];
        $dapodik = NULL;
        if(!$jam_sinkron){
            $getDapodik = ($this->data_dapodik()) ?? NULL;
            $erapor = $this->ref_erapor();
            if($getDapodik && !$getDapodik['error']){
                $dapodik = $getDapodik['dapodik'];
            } else {
                $error = $getDapodik;
            }
            $general = [
                [
                    'nama' => 'Sekolah',
                    'dapodik' => 1,
                    'erapor' => $erapor['sekolah'],
                    'sinkron' => $erapor['sekolah'],
                    'aksi' => 'sekolah',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'GTK',
                    'dapodik' => ($dapodik) ? $dapodik->ptk_terdaftar : 0,
                    'erapor' => $erapor['ptk'],
                    'sinkron' => $erapor['ptk'],
                    'aksi' => 'ptk',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Rombongan Belajar',
                    'dapodik' => ($dapodik) ? $dapodik->rombongan_belajar : 0,
                    'erapor' => $erapor['rombongan_belajar'],
                    'sinkron' => $erapor['rombongan_belajar'],
                    'aksi' => 'rombongan_belajar',
                    'server' => 'dapodik',
                    'icon' => TRUE,
                    'html' => 'Jumlah Rombel Reguler &amp; Rombel Matpel Pilihan',
                ],
                [
                    'nama' => 'Peserta Didik Aktif',
                    'dapodik' => ($dapodik) ? $dapodik->registrasi_peserta_didik : 0,
                    'erapor' => $erapor['peserta_didik_aktif'],
                    'sinkron' => $erapor['peserta_didik_aktif'],
                    'aksi' => 'peserta_didik_aktif',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Peserta Didik Keluar',
                    'dapodik' => ($dapodik) ? $dapodik->siswa_keluar_dapodik : 0,
                    'erapor' => $erapor['peserta_didik_keluar'],
                    'sinkron' => $erapor['peserta_didik_keluar'],
                    'aksi' => 'peserta_didik_keluar',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Anggota Rombel Matpel Pilihan',
                    'dapodik' => ($dapodik) ? $dapodik->anggota_rombel_pilihan : 0,
                    'erapor' => $erapor['anggota_rombel_pilihan'],
                    'sinkron' => $erapor['anggota_rombel_pilihan'],
                    'aksi' => 'anggota_rombel_pilihan',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Pembelajaran',
                    'dapodik' => ($dapodik) ? $dapodik->pembelajaran_dapodik : 0,
                    'erapor' => $erapor['pembelajaran'],
                    'sinkron' => $erapor['pembelajaran'],
                    'aksi' => 'pembelajaran',
                    'server' => 'dapodik',
                    'icon' => TRUE,
                    'html' => 'Jumlah Pembelajaran Reguler &amp; Pembelajaran Matpel Pilihan',
                ],
                [
                    'nama' => 'Ekstrakurikuler',
                    'dapodik' => ($dapodik) ? $dapodik->ekskul_dapodik : 0,
                    'erapor' => $erapor['ekstrakurikuler'],
                    'sinkron' => $erapor['ekstrakurikuler'],
                    'aksi' => 'ekstrakurikuler',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
                [
                    'nama' => 'Anggota Ekstrakurikuler',
                    'dapodik' => ($dapodik) ? $dapodik->anggota_ekskul_dapodik : 0,
                    'erapor' => $erapor['anggota_ekskul'],
                    'sinkron' => $erapor['anggota_ekskul'],
                    'aksi' => 'anggota_ekskul',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
            ];
            $smk = [
                [
                    'nama' => 'Relasi Dunia Usaha & Industri',
                    'dapodik' => ($dapodik) ? $dapodik->dudi_dapodik : 0,
                    'erapor' => $erapor['dudi'],
                    'sinkron' => $erapor['dudi'],
                    'aksi' => 'dudi',
                    'server' => 'dapodik',
                    'icon' => FALSE,
                    'html' => NULL,
                ],
            ];
            if($erapor['data']?->bentuk_pendidikan_id && $erapor['data']?->bentuk_pendidikan_id === 15){
                $data_sinkron = array_merge($general, $smk);
            } else {
                $data_sinkron = $general;
            }
        }
        $data = [
            'jam_sinkron' => $jam_sinkron,
            'data_sinkron' => $data_sinkron,
            'error' => $error,
        ];
        return response()->json($data);
    }
    public function data_dapodik(){
        /*try {
            $semester = Semester::find(request()->semester_id);
            $user = auth()->user();
            $data_sync = [
                'username_dapo'		=> $user->email,
                'password_dapo'		=> $user->password,
                'npsn'				=> $user->sekolah->npsn,
                'tahun_ajaran_id'	=> $semester->tahun_ajaran_id,
                'semester_id'		=> $semester->semester_id,
                'sekolah_id'		=> $user->sekolah->sekolah_id,
            ];
            $response = http_client('status', $data_sync);
            if($response){
                $data = [
                    'error' => FALSE,
                    'dapodik' => $response->dapodik,
                    'message' => NULL,
                ];
            } else {
                $data = [
                    'error' => TRUE,
                    'dapodik' => [],
                    'message' => $response->message,
                ];
            }
        } catch (\Exception $e){
            $data = [
                'error' => TRUE,
                'dapodik' => [],
                'message' => $e->getMessage(),
            ];
        }*/
        $data = [
            'error' => TRUE,
            'dapodik' => [],
            'message' => 'Pengambilan Dapodik ditutup. Proses Pengambilan Dapodik hanya melalui aplikasi Synchronizer v.2. Silahkan unduh <a href="https://s.id/eRaporSMK8154" target="_blank">disini</a>',
        ];
        return $data;
    }
    private function ref_erapor(){
        $sekolah = Sekolah::withCount([
            'ptk' => function($query){
                $query->where('is_dapodik', 1);
                if(Schema::hasTable('ptk_keluar')){
                    $query->whereDoesntHave('ptk_keluar', function($query){
                        $query->where('semester_id', request()->semester_id);
                    });
                }
            }, 
            'rombongan_belajar' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereIn('jenis_rombel', [1, 8, 9, 16]);
            },
            'peserta_didik as pd_aktif_count' => function($query){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->whereHas('rombongan_belajar', function($query){
                        $query->where('jenis_rombel', 1);
                    });
                });
                $query->whereDoesntHave('pd_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'peserta_didik as pd_keluar_count' => function($query){
                $query->whereHas('pd_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'anggota_rombel as anggota_rombel_pilihan' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 16);
                });
            },
            'pembelajaran' => function($query){
                $query->where('semester_id', request()->semester_id);
            },
            'ekstrakurikuler' => function($query){
                $query->where('semester_id', request()->semester_id);
            },
            'anggota_rombel as anggota_ekskul_count' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 51);
                });
                $query->whereHas('peserta_didik', function($query){
                    $query->doesntHave('pd_keluar');
                });
            },
            'dudi'
        ])->find(request()->sekolah_id);
        $ref_cp_sync = NULL;
        try {
            $ref_cp_sync = CapaianPembelajaran::where(function($query){
                $query->whereIsDir(1);
            })->count();
        } catch (\Exception $e){
            $ref_cp_sync = '<a data-bs-toggle="tooltip" data-bs-placement="top" data-bs-html="true" title="" data-bs-original-title="Jalankan<br><strong>php artisan erapor:update</strong>">
            <i class="fa-regular fa-circle-question"></i>
        </a>';
        }
        return [
            'sekolah' => $sekolah->sinkron,
            'ptk' => $sekolah->ptk_count,
            'rombongan_belajar' => $sekolah->rombongan_belajar_count,
            'peserta_didik_aktif' => $sekolah->pd_aktif_count,
            'peserta_didik_keluar' => $sekolah->pd_keluar_count,
            'anggota_rombel_pilihan' => $sekolah->anggota_rombel_pilihan,
            'pembelajaran' => $sekolah->pembelajaran_count,
            'ekstrakurikuler' => $sekolah->ekstrakurikuler_count,
            'anggota_ekskul' => $sekolah->anggota_ekskul_count,
            'dudi' => $sekolah->dudi_count,
            'data' => $sekolah,
        ];
    }
    public function proses_sync(){
        if ($denied = $this->authorizeSyncAdmin(request()->input('semester_id'))) {
            return $denied;
        }
        $tujuan = strtolower(trim((string) request()->tujuan));
        if (!in_array($tujuan, ['dapodik'], true)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Tujuan sinkronisasi tidak valid.',
            ], 422);
        }
        $satuan = (string) request()->satuan;
        if ($satuan !== '' && !preg_match('/^[a-z0-9_]+$/i', $satuan)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Parameter satuan sinkronisasi tidak valid.',
            ], 422);
        }
        $sekolahId = (string) request()->user()->sekolah_id;
        $argumen = ['satuan' => $satuan, 'akses' => 1, 'sekolah_id' => $sekolahId, 'semester_id' => request()->semester_id];
        Artisan::call('sinkron:'.$tujuan, $argumen);
    }
    public function hitung(){
        if ($denied = $this->authorizeSyncAdmin(request()->input('semester_id'))) {
            return $denied;
        }
        $requestedSekolahId = (string) request()->route('sekolah_id');
        $userSekolahId = (string) request()->user()->sekolah_id;
        if ($requestedSekolahId !== '' && $requestedSekolahId !== $userSekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Akses ditolak untuk sekolah lain.',
            ], 403);
        }
        $file = $this->syncProgressFile($userSekolahId);
        $json = NULL;
        if($file && Storage::disk('public')->exists($file)){
			$json = Storage::disk('public')->get($file);
		}
		$data = [
            'output' => json_decode($json),
            'json' => $json,
            'file' => $file,
        ];
        return response()->json($data);
    }
    private function invalidSemesterResponse(?string $semesterId)
    {
        if (!preg_match('/^\d{5}$/', (string) $semesterId)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Format semester_id tidak valid (harus 5 digit, contoh: 20252).',
            ], 422);
        }

        return null;
    }

    public function rombongan_belajar(){
        if ($invalid = $this->invalidSemesterResponse(request()->semester_id)) {
            return $invalid;
        }
        $data = RombonganBelajar::where(function($query){
            $query->whereIn('jenis_rombel', [1, 16]);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })->with([
            'wali_kelas' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
        ])
        ->withCount([
            'pembelajaran' => function($query){
                $query->with(['mata_pelajaran']);
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
            },
            'pembelajaran as matev' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
                $query->has('matev_rapor');
            },
            'pembelajaran as matev_terkirim' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
                $query->whereNull('induk_pembelajaran_id');
                $query->whereHas('matev_rapor', function($query){
                    $query->where('status', 1);
                });
            },
        ])
        ->orderBy(in_array(request()->sortby, ['nama', 'tingkat', 'created_at', 'updated_at'], true) ? request()->sortby : 'nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->orderBy('nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query){
            $needle = '%' . mb_strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle){
                $search->whereRaw('LOWER(nama) LIKE ?', [$needle])
                    ->orWhereHas('wali_kelas', function($q) use ($needle){
                        $q->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                    })
                    ->orWhereHas('jurusan_sp', function($q) use ($needle){
                        $q->whereRaw('LOWER(nama_jurusan_sp) LIKE ?', [$needle]);
                    })
                    ->orWhereHas('kurikulum', function($q) use ($needle){
                        $q->whereRaw('LOWER(nama_kurikulum) LIKE ?', [$needle]);
                    });
            });
        })->paginate(request()->per_page);
        return response()->json([
            'status' => 'success', 
            'data' => $data,
            'request' => request()->all(),
        ]);
    }
    public function matev_rapor($repeat = NULL){
        try {
            $rombel = RombonganBelajar::with('sekolah')->find(request()->rombongan_belajar_id);
            if (!$rombel || !$rombel->sekolah) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Data rombongan belajar atau sekolah tidak ditemukan.',
                    'request' => request()->all(),
                ]);
            }
            $getMatev = null;
            try {
                $getMatev = getMatev($rombel->sekolah_id, $rombel->sekolah->npsn, $rombel->semester_id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('matev_rapor: getMatev gagal, fallback ke generate lokal', [
                    'rombongan_belajar_id' => request()->rombongan_belajar_id,
                    'error' => $e->getMessage(),
                ]);
            }
            if($getMatev){
                $jml_pembelajaran = Pembelajaran::where(function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                    $query->whereNotNull('kelompok_id');
                    $query->whereNotNull('no_urut');
                    $query->whereNull('induk_pembelajaran_id');
                })->count();
                $filtered = $getMatev->filter(function ($value, $key) {
                    return $value->rombongan_belajar_id == request()->rombongan_belajar_id;
                });
                if($filtered->count()){
                    MatevRapor::where('rombongan_belajar_id', request()->rombongan_belajar_id)->delete();
                    foreach($filtered->all() as $matev){
                        DB::table('dapodik.matev_rapor')->updateOrInsert(
                            ['id_evaluasi' => $matev->id_evaluasi],
                            [
                                'rombongan_belajar_id' => $matev->rombongan_belajar_id,
                                'mata_pelajaran_id' => $matev->mata_pelajaran_id,
                                'pembelajaran_id' => $matev->pembelajaran_id,
                                'nm_mata_evaluasi' => $matev->nm_mata_evaluasi,
                                'a_dari_template' => $matev->a_dari_template,
                                'no_urut' => $matev->no_urut,
                                'create_date' => $matev->create_date,
                                'last_update' => $matev->last_update,
                                'soft_delete' => $matev->soft_delete,
                                'last_sync' => $matev->last_sync,
                                'updater_id' => $matev->updater_id,
                            ]
                        );
                    }
                    if($jml_pembelajaran > $filtered->count()){
                        $this->createMatev(request()->rombongan_belajar_id);
                    }
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => $jml_pembelajaran.' Mata Evaluasi berhasil di ambil dari Dapodik',
                        'request' => request()->all(),
                    ];
                } else {
                    $this->createMatev(request()->rombongan_belajar_id);
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => 'Mata Evaluasi berhasil di generate dari kelas '.request()->nama_kelas.'!',
                        'request' => request()->all(),
                    ];
                }
            } else {
                $pembelajaran = Pembelajaran::with('mata_pelajaran')->where(function($query){
                    $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                    $query->whereNotNull('kelompok_id');
                    $query->whereNotNull('no_urut');
                    $query->whereNull('induk_pembelajaran_id');
                })->orderBy('mata_pelajaran_id')->get();
                $insert = 0;
                $pembelajaran_id = [];
                foreach($pembelajaran as $mapel){
                    $insert++;
                    $pembelajaran_id[] = $mapel->pembelajaran_id;
                    $namaMapel = $mapel->mata_pelajaran?->nama ?? $mapel->nama_mata_pelajaran ?? '-';
                    MatevRapor::updateOrCreate(
                        [
                            'rombongan_belajar_id' => $mapel->rombongan_belajar_id,
                            'mata_pelajaran_id' => $mapel->mata_pelajaran_id,
                            'pembelajaran_id' => $mapel->pembelajaran_id,
                        ],
                        [
                            'nm_mata_evaluasi' => Str::of($namaMapel)->limit(40),
                            'a_dari_template' => 1,
                            'no_urut' => $mapel->no_urut,
                            'create_date' => Carbon::now()->subHour(),
                            'last_update' => Carbon::now(),
                            'soft_delete' => 0,
                            'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                            'updater_id' => Str::uuid(),
                        ]
                    );
                }
                MatevRapor::where('rombongan_belajar_id', request()->rombongan_belajar_id)->whereNotIn('pembelajaran_id', $pembelajaran_id)->update(['soft_delete' => 0]);
                $data = [
                    'color' => 'success',
                    'title' => 'Berhasil!',
                    'text' => $insert.' Mata Evaluasi berhasil di generate dari kelas '.request()->nama_kelas.'!',
                    'request' => request()->all(),
                ];
            }
            return response()->json($data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('matev_rapor gagal: '.$e->getMessage(), [
                'rombongan_belajar_id' => request()->rombongan_belajar_id,
                'exception' => $e,
            ]);
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Gagal generate Mata Evaluasi: '.$e->getMessage(),
                'request' => request()->all(),
            ]);
        }
    }
    private function createMatev($rombongan_belajar_id){
        $pembelajaran = Pembelajaran::with('mata_pelajaran')->where(function($query) use ($rombongan_belajar_id){
            $query->where('rombongan_belajar_id', $rombongan_belajar_id);
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereNull('induk_pembelajaran_id');
            $query->doesntHave('matev_rapor');
        })->orderBy('mata_pelajaran_id')->get();
        $insert = 0;
        $pembelajaran_id = [];
        foreach($pembelajaran as $mapel){
            $insert++;
            $pembelajaran_id[] = $mapel->pembelajaran_id;
            MatevRapor::updateOrCreate(
                [
                    'rombongan_belajar_id' => $mapel->rombongan_belajar_id,
                    'mata_pelajaran_id' => $mapel->mata_pelajaran_id,
                    'pembelajaran_id' => $mapel->pembelajaran_id,
                ],
                [
                    'nm_mata_evaluasi' => Str::of($mapel->mata_pelajaran->nama)->limit(40),
                    'a_dari_template' => 1,
                    'no_urut' => $mapel->no_urut,
                    'create_date' => Carbon::now()->subHour(),
                    'last_update' => Carbon::now(),
                    'soft_delete' => 0,
                    'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                    'updater_id' => Str::uuid(),
                ]
            );
        }
    }
    private function kirimNilaiPoolAdaptif(array $params, string $endpoint, string $token, string $namaMapel, int $initialBatchSize, array &$errors): array
    {
        $success = 0;
        $failed = 0;
        $batchSize = max(1, min(15, $initialBatchSize));
        $offset = 0;
        $total = count($params);
        $retryQueue = [];

        while ($offset < $total) {
            $chunk = array_slice($params, $offset, $batchSize);
            $offset += count($chunk);
            $adaThrottleAtauTimeout = false;

            $responses = Http::pool(function ($pool) use ($chunk, $endpoint, $token) {
                $requests = [];
                foreach ($chunk as $idx => $param) {
                    $requests[$idx] = $pool->as((string) $idx)
                        ->withToken($token)
                        ->timeout(20)
                        ->post($endpoint, $param);
                }

                return $requests;
            });

            foreach ($chunk as $idx => $param) {
                $res = $responses[(string) $idx] ?? $responses[$idx] ?? null;
                if ($res instanceof \Throwable || $res === null) {
                    $adaThrottleAtauTimeout = true;
                    $retryQueue[] = ['param' => $param, 'reason' => $res ? $res->getMessage() : 'Tidak ada respons'];
                    continue;
                }

                $status = $res->status();
                if ($status === 429 || $status >= 500) {
                    $adaThrottleAtauTimeout = true;
                    $retryQueue[] = ['param' => $param, 'reason' => 'HTTP '.$status];
                    continue;
                }

                $body = $res->object();
                if ($res->successful() && $body && ($body->success ?? false)) {
                    $success++;
                } else {
                    $failed++;
                    $msg = $body->message ?? ('HTTP '.$status);
                    if (count($errors) < 10) {
                        $errors[] = 'Nilai '.$namaMapel.': '.$msg;
                    }
                }
            }

            if ($adaThrottleAtauTimeout && $batchSize > 1) {
                $batchSize = max(1, (int) floor($batchSize / 2));
            }
        }

        // Retry 1x secara sekuensial untuk item yang terkena timeout/429/5xx
        foreach ($retryQueue as $item) {
            try {
                $res = Http::withToken($token)->timeout(20)->post($endpoint, $item['param']);
                $body = $res->object();
                if ($res->successful() && $body && ($body->success ?? false)) {
                    $success++;
                } else {
                    $failed++;
                    $msg = $body->message ?? ('HTTP '.$res->status());
                    if (count($errors) < 10) {
                        $errors[] = 'Nilai '.$namaMapel.': '.$msg;
                    }
                }
            } catch (\Throwable $e) {
                $failed++;
                if (count($errors) < 10) {
                    $errors[] = 'Nilai '.$namaMapel.': '.$e->getMessage();
                }
            }
        }

        return ['success' => $success, 'failed' => $failed];
    }

    public function kirim_nilai(){
        if ($invalid = $this->invalidSemesterResponse(request()->semester_id)) {
            return $invalid;
        }
        $user = auth()->user();
        $semesterId = (string) request()->semester_id;
        $npsn = (string) (request()->npsn ?: ($user->sekolah->npsn ?? ''));
        $urlDapodik = rtrim((string) request()->url_dapodik, '/');
        $tokenDapodik = (string) request()->token_dapodik;
        $updater_id = getUpdaterID($user->sekolah_id, $npsn, $semesterId, $user->email);

        try {
            $preflight = Http::withToken($tokenDapodik)
                ->timeout(15)
                ->get($urlDapodik.'/WebService/getRombonganBelajar?npsn='.$npsn.'&semester_id='.$semesterId);

            if (!$preflight->successful()) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Pre-flight check Dapodik gagal (HTTP '.$preflight->status().') untuk semester '.$semesterId.'.',
                    'matev_success' => 0,
                    'matev_failed' => 0,
                    'nilai_success' => 0,
                    'nilai_failed' => 0,
                ]);
            }

            $preflightBody = $preflight->json();
            $activePembelajaranIds = null;
            if (is_array($preflightBody) && array_key_exists('rows', $preflightBody) && is_array($preflightBody['rows'])) {
                $foundRombelRow = collect($preflightBody['rows'])->first(function ($row) {
                    return is_array($row) && ($row['rombongan_belajar_id'] ?? null) === request()->rombongan_belajar_id;
                });

                if (!$foundRombelRow) {
                    return response()->json([
                        'color' => 'error',
                        'title' => 'Rombel Tidak Ditemukan!',
                        'text' => 'Kelas '.request()->nama_kelas.' tidak ditemukan di Dapodik pada semester '.$semesterId.'. Pastikan semester tujuan sesuai.',
                        'matev_success' => 0,
                        'matev_failed' => 0,
                        'matev_skipped' => 0,
                        'nilai_success' => 0,
                        'nilai_failed' => 0,
                    ]);
                }

                if (isset($foundRombelRow['pembelajaran']) && is_array($foundRombelRow['pembelajaran'])) {
                    $activePembelajaranIds = collect($foundRombelRow['pembelajaran'])
                        ->map(fn ($p) => is_array($p) ? ($p['pembelajaran_id'] ?? null) : null)
                        ->filter()
                        ->values()
                        ->all();
                }
            }
        } catch (\Throwable $e) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Gagal terkoneksi ke Web Services Dapodik saat verifikasi rombel: '.$e->getMessage(),
                'message' => $e->getMessage(),
                'matev_success' => 0,
                'matev_failed' => 0,
                'nilai_success' => 0,
                'nilai_failed' => 0,
            ]);
        }

        $matevSuccess = 0;
        $matevFailed = 0;
        $matevSkipped = 0;
        $sentEvalIds = [];
        $skippedNames = [];
        $nilaiSuccess = 0;
        $nilaiFailed = 0;
        $errors = [];
        $all_response = [];
        try {
            $matev_rapor = MatevRapor::with(['pembelajaran' => function($query){
                $query->with(['all_nilai_akhir_pengetahuan', 'all_nilai_akhir_kurmer', 'deskripsi_mata_pelajaran']);
            }])->where(function($query){
                $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
            })->get();
            foreach($matev_rapor as $matev){
                if ($activePembelajaranIds !== null && $matev->pembelajaran_id && !in_array($matev->pembelajaran_id, $activePembelajaranIds, true)) {
                    $matevSkipped++;
                    $skippedNames[] = $matev->nm_mata_evaluasi;
                    continue;
                }
                $insert_matev = $matev->toArray();
                unset($insert_matev['status'], $insert_matev['pembelajaran']);
                $insert_matev['last_update'] = Carbon::now()->addHour(6);
                $insert_matev['last_sync'] = Carbon::now()->addMinutes(330);
                $insert_matev['updater_id'] = $updater_id;
                $insert_matev['nm_mata_evaluasi'] = Str::limit($matev->nm_mata_evaluasi, 40);

                try {
                    $response = Http::withToken($tokenDapodik)
                        ->timeout(20)
                        ->post($urlDapodik.'/WebService/postMatevRapor?npsn='.$npsn.'&semester_id='.$semesterId, $insert_matev);
                    $all_response[] = $response;

                    $matev_dapo = $response->object();
                    $isMatevOk = $response->successful() && $matev_dapo && ($matev_dapo->success ?? false);
                    if (!$isMatevOk) {
                        $matevFailed++;
                        $msg = $matev_dapo->message ?? ('HTTP '.$response->status());
                        if (count($errors) < 10) {
                            $errors[] = 'Matev '.$matev->nm_mata_evaluasi.': '.$msg;
                        }
                        continue;
                    }

                    $matevSuccess++;
                    $sentEvalIds[] = (string) $matev->id_evaluasi;
                    $matev->status = 1;
                    $matev->save();

                    $params = [];
                    $nilaiRows = $matev->pembelajaran?->all_nilai_akhir_pengetahuan?->count()
                        ? $matev->pembelajaran->all_nilai_akhir_pengetahuan
                        : ($matev->pembelajaran?->all_nilai_akhir_kurmer ?? collect());

                    foreach($nilaiRows as $nilai_akhir){
                        $params[] = [
                            'nilai_id' => $nilai_akhir->nilai_akhir_id,
                            'id_evaluasi' => $matev->id_evaluasi,
                            'anggota_rombel_id' => $nilai_akhir->anggota_rombel_id,
                            'nilai_kognitif_angka' => $nilai_akhir->nilai,
                            'create_date' => Carbon::now()->timezone('UTC')->subHour(),
                            'last_update' => Carbon::now()->timezone('UTC'),
                            'soft_delete' => 0,
                            'last_sync' => Carbon::now()->timezone('UTC')->subMinutes(30),
                            'updater_id' => $updater_id,
                        ];
                    }

                    $batchSize = max(1, min(15, (int) (request()->input('batch_size') ?? request()->input('concurrency') ?? 8)));
                    $hasilPool = $this->kirimNilaiPoolAdaptif(
                        $params,
                        $urlDapodik.'/WebService/postNilai?npsn='.$npsn.'&semester_id='.$semesterId.'&table=rapor',
                        $tokenDapodik,
                        $matev->nm_mata_evaluasi,
                        $batchSize,
                        $errors
                    );
                    $nilaiSuccess += $hasilPool['success'];
                    $nilaiFailed += $hasilPool['failed'];

                    if ($hasilPool['success'] > 0) {
                        app(\App\Services\DapodikSnapshotService::class)->recordBatch(
                            (string) $user->sekolah_id,
                            $semesterId,
                            (string) request()->rombongan_belajar_id,
                            $matev->pembelajaran_id ? (string) $matev->pembelajaran_id : null,
                            (string) $matev->id_evaluasi,
                            $params,
                            $user->email ?? null,
                        );
                    }
                } catch (\Throwable $me) {
                    $matevFailed++;
                    if (count($errors) < 10) {
                        $errors[] = 'Matev '.$matev->nm_mata_evaluasi.': '.$me->getMessage();
                    }
                }
            }
        } catch (\Throwable $e){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Gagal terkoneksi ke Web Services Dapodik: '.$e->getMessage(),
                'message' => $e->getMessage(),
                'matev_success' => $matevSuccess,
                'matev_failed' => $matevFailed,
                'nilai_success' => $nilaiSuccess,
                'nilai_failed' => $nilaiFailed,
                'errors' => $errors,
            ]);
        }

        $color = 'success';
        $title = 'Berhasil!';
        if ($matevSuccess === 0 && ($matevFailed > 0 || $nilaiFailed > 0)) {
            $color = 'error';
            $title = 'Gagal!';
        } elseif ($matevFailed > 0 || $nilaiFailed > 0) {
            $color = 'warning';
            $title = 'Sebagian Berhasil';
        }

        $text = $matevSuccess.' Mata Evaluasi dan '.$nilaiSuccess.' Nilai Akhir berhasil dikirim dari kelas '.request()->nama_kelas.' (semester '.$semesterId.').';
        if ($matevSkipped > 0) {
            $text .= ' Dilewati (tidak ada di Dapodik): '.$matevSkipped.' Mata Evaluasi.';
        }
        if ($matevFailed > 0 || $nilaiFailed > 0) {
            $text .= ' Gagal: '.$matevFailed.' Mata Evaluasi, '.$nilaiFailed.' Nilai.';
        }

        \App\Services\AuditLogService::record(
            'kirim_nilai',
            'kirim_nilai_dapodik',
            'Kirim nilai kelas '.request()->nama_kelas.' (semester '.$semesterId.'): '.$matevSuccess.' matev, '.$nilaiSuccess.' nilai sukses, '.$matevSkipped.' dilewati, '.$matevFailed.' matev/'.$nilaiFailed.' nilai gagal.',
            [
                'rombongan_belajar_id' => request()->rombongan_belajar_id,
                'semester_id' => $semesterId,
                'matev_success' => $matevSuccess,
                'matev_skipped' => $matevSkipped,
                'matev_failed' => $matevFailed,
                'nilai_success' => $nilaiSuccess,
                'nilai_failed' => $nilaiFailed,
            ],
            (string) $user->sekolah_id,
            $user,
        );

        $responsePayload = [
            'color' => $color,
            'title' => $title,
            'text' => $text,
            'matev_success' => $matevSuccess,
            'matev_failed' => $matevFailed,
            'matev_skipped' => $matevSkipped,
            'skipped_names' => $skippedNames,
            'nilai_success' => $nilaiSuccess,
            'nilai_failed' => $nilaiFailed,
            'errors' => $errors,
            'request' => request()->all(),
            'all_response' => $all_response,
        ];

        $roDiagnostic = app(\App\Services\DapodikReadOnlyDiagnosticService::class);
        if ($roDiagnostic->isConfigured()) {
            $responsePayload['verifikasi_db_lokal'] = $roDiagnostic->verifyPostSendNilai(
                (string) request()->rombongan_belajar_id,
                $sentEvalIds
            );
        }

        return response()->json($responsePayload);
    }
    public function get_matev_rapor(){
        if ($invalid = $this->invalidSemesterResponse(request()->semester_id)) {
            return $invalid;
        }
        $user = request()->user();
        if (!$user || empty($user->sekolah_id)) {
            return response()->json(['status' => 'error', 'message' => 'Akses ditolak.'], 403);
        }
        $data = MatevRapor::withWhereHas('pembelajaran', function($query) use ($user){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', $user->sekolah_id);
            $query->with(['guru' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            }]);
        })->orderBy(in_array(request()->sortby, ['nm_mata_evaluasi', 'rombongan_belajar_id', 'status', 'created_at', 'updated_at'], true) ? request()->sortby : 'nm_mata_evaluasi', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->orderBy('rombongan_belajar_id', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query){
            $needle = '%' . mb_strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle){
                $search->whereRaw('LOWER(nm_mata_evaluasi) LIKE ?', [$needle])
                    ->orWhereHas('pembelajaran', function($q) use ($needle){
                        $q->whereHas('guru', function($gq) use ($needle){
                            $gq->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                        });
                    });
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);        
    }
    public function erapor(){
        $user = auth()->user();
        $semester = Semester::find(request()->semester_id);
        $data_sync = [
            'username_dapo'		=> $user->email,
            'password_dapo'		=> $user->password,
            'npsn'				=> $user->sekolah->npsn,
            'tahun_ajaran_id'	=> $semester->tahun_ajaran_id,
            'semester_id'		=> $semester->semester_id,
            'sekolah_id'		=> $user->sekolah->sekolah_id,
            'kirim'              => TRUE,
        ];
        $response = NULL;
        try {
            $response = http_client('status', $data_sync);
        } catch (\Exception $e){
            $response = [
                'status' => 200,
                'error' => TRUE,
                'message' => $e->getMessage(),
            ];
        }
        $last_sync = SyncLog::where('user_id', request()->user_id)->orderBy('created_at', 'DESC')->first();
        $table_sync = [];
        $jumlah = 0;
        foreach(table_sync() as $table){
            $count = get_table($table, request()->sekolah_id, substr(request()->semester_id, 0, 4), request()->semester_id, 1);
            $jumlah += $count;
            if($count){
                $table_sync[] = [
                    'data' => nama_table($table),
                    'count' => $count,
                ];
            }
        }
        $data = [
            'last_sync' => ($last_sync) ? $last_sync->updated_at->translatedFormat('d F Y H:i:s') : '-',
            'table_sync' => $table_sync,
            'jumlah' => $jumlah,
            'response' => $response,
        ];
        return response()->json($data);
    }
    public function kirim_data(){
        foreach(table_sync() as $sync){
            Artisan::call('kirim:erapor', [
                'table' => $sync,
                'sekolah_id' => request()->sekolah_id,
                'tahun_ajaran_id' => substr(request()->semester_id, 0, 4),
                'semester_id' => request()->semester_id,
                'akses' => 1,
                'user_id' => request()->user_id,
            ]);
        }
        $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Pengiriman data e-Rapor berhasil',
        ];
        return response()->json($data);
    }
    public function nilai_dapodik(){
        $url_dapodik = get_setting('url_dapodik', request()->sekolah_id);
        $token_dapodik = get_setting('token_dapodik', request()->sekolah_id);
        $body = NULL;
        try {
            if($url_dapodik && $token_dapodik){
                $response = Http::withToken($token_dapodik)->retry(3, 100)->get($url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id);
                if($response->object()){
                    $body = $response->object();
                } else {
                    $body = get_string_between($response->body(), '{', '}');
                    $body = json_decode('{'.$body.'}');
                }
            }
        } catch (\Throwable $th) {
            $body = ['message' => $th->getMessage()];
        }
        $sekolahId = (string) request()->sekolah_id;
        $requestedSemesterId = (string) (request()->semester_id ?? '');

        $rombelCounts = DB::table('rombongan_belajar')
            ->select('semester_id', DB::raw('COUNT(*) as rombel_count'))
            ->where('sekolah_id', $sekolahId)
            ->whereIn('jenis_rombel', [1, 16])
            ->whereNull('deleted_at')
            ->groupBy('semester_id')
            ->pluck('rombel_count', 'semester_id');

        $matevCounts = DB::table('dapodik.matev_rapor as mr')
            ->join('rombongan_belajar as rb', 'rb.rombongan_belajar_id', '=', 'mr.rombongan_belajar_id')
            ->select('rb.semester_id', DB::raw('COUNT(*) as matev_count'))
            ->where('rb.sekolah_id', $sekolahId)
            ->whereIn('rb.jenis_rombel', [1, 16])
            ->whereNull('rb.deleted_at')
            ->where('mr.soft_delete', 0)
            ->groupBy('rb.semester_id')
            ->pluck('matev_count', 'semester_id');

        $activeSemester = Semester::where('periode_aktif', 1)->orderByDesc('semester_id')->first();
        $activeSemesterId = $activeSemester ? (string) $activeSemester->semester_id : $requestedSemesterId;

        $allowedSemesterIds = collect($rombelCounts->keys()->all())
            ->merge(array_filter([$activeSemesterId, $requestedSemesterId]))
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values()
            ->all();

        $semesters = Semester::whereIn('semester_id', $allowedSemesterIds)
            ->orderByDesc('semester_id')
            ->get(['semester_id', 'nama', 'periode_aktif'])
            ->map(function ($sem) use ($rombelCounts, $matevCounts) {
                $sid = (string) $sem->semester_id;
                return [
                    'semester_id' => $sid,
                    'nama' => $sem->nama,
                    'periode_aktif' => (int) $sem->periode_aktif,
                    'rombel_count' => (int) ($rombelCounts[$sid] ?? 0),
                    'matev_count' => (int) ($matevCounts[$sid] ?? 0),
                ];
            })
            ->values();

        $data = [
            'url_dapodik' => $url_dapodik,
            'token_dapodik' => $token_dapodik,
            'active_semester_id' => $activeSemesterId,
            'semesters' => $semesters,
            'rombel_erapor' => [],
            'rombel_dapodik' => [],
            'matev_dapodik' => [],
            'matev_erapor' => [],
            'nilai_dapodik' => [],
            'nilai_erapor' => [],
            'dapodik' => $body,
        ];
        return response()->json($data);
    }
    public function cek_koneksi(){
        request()->validate(
            [
                'url_dapodik' => 'required|url',
                'token_dapodik' => 'required',
            ],
            [
                'url_dapodik.required' => 'URL Dapodik tidak boleh kosong',
                'url_dapodik.url' => 'URL Dapodik tidak valid',
                'token_dapodik.required' => 'Token Dapodik  tidak boleh kosong',
            ]
        );
        $response = NULL;
        try {
            $response = Http::withToken(request()->token_dapodik)->retry(3, 100)->get(request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id);
        } catch (\Exception $e){
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $e->getMessage(),
            ];
            return response()->json($data);
        }
        if($response){
            if($response->successful()){
                if($response->object()){
                    $body = $response->object();
                    $success = TRUE;
                    $message = NULL;
                } else {
                    $body = get_string_between($response->body(), '{', '}');
                    $body = json_decode('{'.$body.'}');
                    $success = $body->success;
                    $message = $body->message;
                }
                if($success){
                    Setting::updateOrCreate(
                        [
                            'key' => 'url_dapodik',
                            'sekolah_id' => request()->sekolah_id,
                        ],
                        [
                            'value' => request()->url_dapodik,
                        ]
                    );
                    Setting::updateOrCreate(
                        [
                            'key' => 'token_dapodik',
                            'sekolah_id' => request()->sekolah_id,
                        ],
                        [
                            'value' => request()->token_dapodik,
                        ]
                    );
                }
                $data = [
                    'color' => ($success) ? 'success' : 'error',
                    'title' => ($success) ? 'Berhasil' : 'Gagal!',
                    'text' => ($success) ? 'Koneksi Web Services Dapodik berhasil!' : $message,
                    'status' => $response->status(),
                    'body' => $body,
                    'url' => request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id,
                ];
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Gagal terkoneksi ke Web Services Dapodik. Silahkan periksa kembali isian Anda!',
                    'status' => $response->status(),
                    'response' => $response->body(),
                    'url' => request()->url_dapodik.'/WebService/getSekolah?npsn='.request()->npsn.'&semester_id='.request()->semester_id,
                ];
            }
        }
        return response()->json($data);
    }
    private const ALLOWED_SYNC_TABLES = [
        'ptk',
        'rombel',
        'rombongan_belajar',
        'mapel',
        'pembelajaran',
        'pd_keluar',
        'reconcile_pd_aktif',
        'reconcile_anggota_ekskul',
        'pd_aktif',
        'peserta_didik_aktif',
        'ekskul',
        'anggota_ekskul',
        'dudi',
        'anggota_matpil',
        'cek_sekolah',
    ];

    private const CUSTOM_SYNC_TABLES = [
        'cek_admin',
        'update_admin',
        'list_matev_pending',
        'export_nilai_rombel',
        'mark_matev_terkirim',
    ];

    private function verifySyncTokenForSekolah(string $sekolahId): ?\Illuminate\Http\JsonResponse
    {
        $storedTokenHash = trim((string) get_setting('synchronizer_api_token_hash', $sekolahId));
        if ($storedTokenHash !== '') {
            $syncToken = request()->header('X-Sync-Token');
            if (!is_string($syncToken) || trim($syncToken) === '' || !hash_equals($storedTokenHash, hash('sha256', trim($syncToken)))) {
                return response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: X-Sync-Token tidak valid atau belum diisi.',
                ], 403);
            }
        }

        return null;
    }

    public function synchronizer(){
        set_time_limit(0);
        $table = str_replace('-', '_', (string) request()->table);
        if ($table === 'cek_patch') {
            return $this->cekPatchFromSynchronizer();
        }
        $apiKey = trim((string) request()->header('X-Api-Key', ''));
        if ($apiKey !== '') {
            if ($tokenError = $this->verifySyncTokenForSekolah($apiKey)) {
                return $tokenError;
            }
        }
        if ($table === 'cek_count') {
            return response()->json([
                'processed' => 0,
                'errors'    => [],
            ]);
        }
        if (!in_array($table, self::CUSTOM_SYNC_TABLES, true) && !in_array($table, self::ALLOWED_SYNC_TABLES, true)) {
            return response()->json([
                'processed' => 0,
                'errors'    => [],
                'message'   => 'Tabel sinkronisasi tidak diizinkan.',
            ], 422);
        }
        $rawJson = request()->json;
        $items = empty($rawJson) ? [] : json_decode(prepare_receive($rawJson));
        if ($table === 'cek_admin') {
            return $this->cekAdminFromSynchronizer($items);
        }
        if ($table === 'update_admin') {
            return $this->updateAdminFromSynchronizer($items);
        }
        if ($table === 'list_matev_pending') {
            return $this->listMatevPendingFromSynchronizer($items);
        }
        if ($table === 'export_nilai_rombel') {
            return $this->exportNilaiRombelFromSynchronizer($items);
        }
        if ($table === 'mark_matev_terkirim') {
            return $this->markMatevTerkirimFromSynchronizer($items);
        }
        if (!empty($rawJson) && !is_array($items) && !is_object($items)) {
            return response()->json([
                'processed' => 0,
                'errors'    => [],
                'message'   => 'Payload JSON tidak valid atau gagal didekode oleh server e-Rapor.',
            ], 422);
        }
        if ($table === 'pembelajaran') {
            ensure_cp_defaults();
        }
        $function = 'simpan_'.$table;
        $result = [];
        $errors = [];
        if(is_array($items)){
            foreach($items as $k => $item){
                try {
                    $result[] = $function($item);
                } catch (\Throwable $e) {
                    $nama = is_object($item) ? ($item->nama ?? ('Item #' . $k)) : ($item['nama'] ?? ('Item #' . $k));
                    $nisn = is_object($item) ? ($item->nisn ?? '-') : ($item['nisn'] ?? '-');
                    $errors[] = [
                        'index' => $k,
                        'nama'  => $nama,
                        'nisn'  => $nisn,
                        'error' => $e->getMessage(),
                    ];
                    \Log::error('synchronizer ['.(request()->table).'] error on item '.$k.': '.$e->getMessage());
                }
            }
        }
        return response()->json([
            'processed' => count($result),
            'errors'    => $errors,
        ]);
    }

    /**
     * Verify X-Api-Key matches payload sekolah_id and exists for the given NPSN.
     * Returns [payload, Sekolah] on success, or a JSON error response on failure.
     */
    private function verifySynchronizerSchoolOwnership($items): array
    {
        $raw = is_array($items) ? ($items[0] ?? null) : $items;
        $payload = $raw ? array_to_object($raw) : null;
        $apiKey = trim((string) request()->header('X-Api-Key', ''));

        if (
            !$payload
            || empty($payload->sekolah_id)
            || empty($payload->npsn)
            || $apiKey === ''
            || !hash_equals((string) $payload->sekolah_id, $apiKey)
        ) {
            return [null, null, response()->json([
                'success' => false,
                'message' => 'Akses ditolak: sekolah_id tidak cocok dengan X-Api-Key.',
            ], 403)];
        }

        $sekolah = Sekolah::where('sekolah_id', $payload->sekolah_id)
            ->where('npsn', $payload->npsn)
            ->first();

        if (!$sekolah) {
            return [null, null, response()->json([
                'success' => false,
                'message' => 'Sekolah dengan NPSN tersebut tidak ditemukan di e-Rapor.',
            ], 404)];
        }

        // Phase 1 dual-mode: enforce X-Sync-Token only when a school has configured synchronizer_api_token_hash.
        $storedTokenHash = trim((string) get_setting('synchronizer_api_token_hash', $sekolah->sekolah_id));
        if ($storedTokenHash !== '') {
            $syncToken = request()->header('X-Sync-Token');
            if (!is_string($syncToken) || trim($syncToken) === '' || !hash_equals($storedTokenHash, hash('sha256', trim($syncToken)))) {
                return [null, null, response()->json([
                    'success' => false,
                    'message' => 'Akses ditolak: X-Sync-Token tidak valid atau belum diisi.',
                ], 403)];
            }
        }

        return [$payload, $sekolah, null];
    }

    /**
     * List active rombels and pending MatevRapor counts for Nilai Relay.
     */
    private function listMatevPendingFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $semesterId = $payload->semester_id ?? null;
        if (empty($semesterId)) {
            return response()->json([
                'success' => false,
                'message' => 'semester_id wajib diisi.',
            ], 422);
        }

        $rombels = RombonganBelajar::where('sekolah_id', $sekolah->sekolah_id)
            ->where('semester_id', $semesterId)
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat', 'jenis_rombel']);

        $rombelIds = $rombels->pluck('rombongan_belajar_id')->all();
        $matevCounts = [];
        $pembelajaranCounts = [];
        $pklRombelIds = [];
        $pklTingkatMap = [];

        if (count($rombelIds)) {
            $rows = MatevRapor::whereIn('rombongan_belajar_id', $rombelIds)
                ->selectRaw('rombongan_belajar_id, COUNT(*) as total_matev, SUM(CASE WHEN COALESCE(status, 0) = 1 THEN 1 ELSE 0 END) as sent_matev')
                ->groupBy('rombongan_belajar_id')
                ->get();
            foreach ($rows as $row) {
                $matevCounts[$row->rombongan_belajar_id] = [
                    'total' => (int) $row->total_matev,
                    'sent' => (int) $row->sent_matev,
                ];
            }

            $pembelajaranRows = Pembelajaran::with('mata_pelajaran')
                ->whereIn('rombongan_belajar_id', $rombelIds)
                ->get(['rombongan_belajar_id', 'mata_pelajaran_id', 'kelompok_id', 'no_urut', 'induk_pembelajaran_id', 'nama_mata_pelajaran']);

            $rombelById = $rombels->keyBy('rombongan_belajar_id');
            foreach ($pembelajaranRows as $pb) {
                $rid = $pb->rombongan_belajar_id;
                if (!is_null($pb->kelompok_id) && !is_null($pb->no_urut) && is_null($pb->induk_pembelajaran_id)) {
                    $pembelajaranCounts[$rid] = ($pembelajaranCounts[$rid] ?? 0) + 1;
                }

                $mapelNama = strtolower((string) ($pb->nama_mata_pelajaran ?: ($pb->mata_pelajaran->nama ?? '')));
                $isPklPb = ((int) $pb->mata_pelajaran_id === 800001000)
                    || str_contains($mapelNama, 'praktik kerja lapangan')
                    || (bool) preg_match('/\bpkl\b/', $mapelNama);

                if ($isPklPb) {
                    $pklRombelIds[$rid] = true;
                    $rombelObj = $rombelById->get($rid);
                    if ($rombelObj && in_array((int) $rombelObj->jenis_rombel, [1, 8, 9], true)) {
                        $pklTingkatMap[(string) $rombelObj->tingkat] = true;
                    }
                }
            }
        }

        $data = $rombels->map(function ($rombel) use ($matevCounts, $pembelajaranCounts, $pklRombelIds, $pklTingkatMap) {
            $rid = $rombel->rombongan_belajar_id;
            $counts = $matevCounts[$rid] ?? ['total' => 0, 'sent' => 0];
            $pbCount = $pembelajaranCounts[$rid] ?? 0;
            $isPklRombel = !empty($pklRombelIds[$rid]);
            $isMatpelPilihan = ((int) $rombel->jenis_rombel === 16);
            $hasPklOnTingkat = !empty($pklTingkatMap[(string) $rombel->tingkat]);
            $pklSkipReason = ($isMatpelPilihan && $hasPklOnTingkat && $counts['total'] === 0 && $pbCount === 0)
                ? 'Semester PKL (Matpel Pilihan kosong)'
                : null;

            return [
                'rombongan_belajar_id' => $rid,
                'nama' => $rombel->nama,
                'tingkat' => $rombel->tingkat,
                'jenis_rombel' => (int) $rombel->jenis_rombel,
                'pembelajaran_count' => $pbCount,
                'total_matev' => $counts['total'],
                'sent_matev' => $counts['sent'],
                'pending_matev' => max(0, $counts['total'] - $counts['sent']),
                'is_pkl_rombel' => $isPklRombel,
                'pkl_skip_reason' => $pklSkipReason,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'rombels' => $data,
        ]);
    }

    /**
     * Export MatevRapor and student final grades for a single rombel for Nilai Relay.
     */
    private function exportNilaiRombelFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $rombelId = $payload->rombongan_belajar_id ?? null;
        if (empty($rombelId)) {
            return response()->json([
                'success' => false,
                'message' => 'rombongan_belajar_id wajib diisi.',
            ], 422);
        }

        $rombel = RombonganBelajar::where('rombongan_belajar_id', $rombelId)
            ->where('sekolah_id', $sekolah->sekolah_id)
            ->first();

        if (!$rombel) {
            return response()->json([
                'success' => false,
                'message' => 'Rombel tidak ditemukan untuk sekolah ini.',
            ], 404);
        }

        if (MatevRapor::where('rombongan_belajar_id', $rombelId)->count() === 0) {
            $this->createMatev($rombelId);
        }

        $matevList = MatevRapor::with(['pembelajaran' => function ($query) {
            $query->with(['all_nilai_akhir_pengetahuan', 'all_nilai_akhir_kurmer']);
        }])->where('rombongan_belajar_id', $rombelId)->get();

        $exported = [];
        foreach ($matevList as $matev) {
            $matevPayload = $matev->toArray();
            unset($matevPayload['status'], $matevPayload['pembelajaran']);
            $matevPayload['nm_mata_evaluasi'] = Str::limit($matev->nm_mata_evaluasi, 40);

            $nilaiRows = [];
            if ($matev->pembelajaran) {
                $source = $matev->pembelajaran->all_nilai_akhir_pengetahuan->count()
                    ? $matev->pembelajaran->all_nilai_akhir_pengetahuan
                    : $matev->pembelajaran->all_nilai_akhir_kurmer;
                foreach ($source as $nilaiAkhir) {
                    $nilaiRows[] = [
                        'nilai_id' => $nilaiAkhir->nilai_akhir_id,
                        'id_evaluasi' => $matev->id_evaluasi,
                        'anggota_rombel_id' => $nilaiAkhir->anggota_rombel_id,
                        'nilai_kognitif_angka' => $nilaiAkhir->nilai,
                    ];
                }
            }

            $exported[] = [
                'id_evaluasi' => $matev->id_evaluasi,
                'nm_mata_evaluasi' => $matevPayload['nm_mata_evaluasi'],
                'status' => (int) ($matev->status ?? 0),
                'matev' => $matevPayload,
                'nilai' => $nilaiRows,
            ];
        }

        return response()->json([
            'success' => true,
            'rombongan_belajar_id' => $rombelId,
            'nama_rombel' => $rombel->nama,
            'matev_list' => $exported,
        ]);
    }

    /**
     * Mark MatevRapor records as sent (status = 1) after local Dapodik push succeeds.
     */
    private function markMatevTerkirimFromSynchronizer($items)
    {
        [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $rombelId = $payload->rombongan_belajar_id ?? null;
        $rawEvalList = $payload->id_evaluasi_list ?? null;
        if ($rawEvalList instanceof \stdClass) {
            $rawEvalList = (array) $rawEvalList;
        }
        $idEvaluasiList = is_array($rawEvalList)
            ? array_values(array_filter(array_map('strval', $rawEvalList)))
            : [];
        if (empty($rombelId) || !count($idEvaluasiList)) {
            return response()->json([
                'success' => false,
                'message' => 'rombongan_belajar_id dan id_evaluasi_list wajib diisi.',
            ], 422);
        }

        $rombel = RombonganBelajar::where('rombongan_belajar_id', $rombelId)
            ->where('sekolah_id', $sekolah->sekolah_id)
            ->first();

        if (!$rombel) {
            return response()->json([
                'success' => false,
                'message' => 'Rombel tidak ditemukan untuk sekolah ini.',
            ], 404);
        }

        $updated = MatevRapor::where('rombongan_belajar_id', $rombelId)
            ->whereIn('id_evaluasi', $idEvaluasiList)
            ->update(['status' => 1]);

        return response()->json([
            'success' => true,
            'updated' => $updated,
        ]);
    }

    /**
     * Return patch version and supported Synchronizer capabilities.
     */
    private function cekPatchFromSynchronizer()
    {
        $mtime = @filemtime(__FILE__);
        $sha256 = @hash_file('sha256', __FILE__);
        $opcacheEnabled = function_exists('opcache_get_status') && @opcache_get_status(false) !== false;

        return response()->json([
            'success' => true,
            'patch_version' => '2026-12-22',
            'file_mtime' => $mtime !== false ? date('c', $mtime) : null,
            'file_sha256_short' => is_string($sha256) ? substr($sha256, 0, 12) : null,
            'opcache_enabled' => $opcacheEnabled,
            'capabilities' => [
                'cek_count',
                'cek_patch',
                'cek_admin',
                'update_admin',
                'list_matev_pending',
                'export_nilai_rombel',
                'mark_matev_terkirim',
                'nullable_pembelajaran_guru',
                'sync_api_token',
            ],
        ]);
    }

    private function findSchoolAdminUser(string $sekolahId, ?string $fallbackEmail = null): ?User
    {
        $baseQuery = fn () => User::where('sekolah_id', $sekolahId)
            ->orderByRaw("CASE WHEN name = 'Administrator' THEN 0 ELSE 1 END")
            ->orderByDesc('last_sync')
            ->orderBy('created_at');

        // Prioritize pure 'admin' accounts (exclude Penguji UKK / dual-role accounts that also carry 'user', 'guru', 'siswa', 'tu')
        $adminUser = $baseQuery()
            ->whereHas('roles', function ($q) {
                $q->where('name', 'admin');
            })
            ->whereDoesntHave('roles', function ($q) {
                $q->whereIn('name', ['user', 'guru', 'siswa', 'tu', 'ptk']);
            })
            ->first();

        if (!$adminUser) {
            $adminUser = $baseQuery()
                ->whereHas('roles', function ($q) {
                    $q->where('name', 'admin');
                })
                ->first();
        }

        if (!$adminUser) {
            $adminUser = User::where('sekolah_id', $sekolahId)
                ->where('name', 'Administrator')
                ->first();
        }

        if (!$adminUser && $fallbackEmail) {
            $adminUser = User::where('sekolah_id', $sekolahId)
                ->where('email', $fallbackEmail)
                ->first();
        }

        return $adminUser;
    }

    /**
     * Check whether the school Administrator account exists in e-Rapor without modifying it.
     */
    private function cekAdminFromSynchronizer($items)
    {
        try {
            [, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
            if ($errorResponse) {
                return $errorResponse;
            }

            $adminUser = $this->findSchoolAdminUser($sekolah->sekolah_id);

            return response()->json([
                'success' => true,
                'exists' => (bool) $adminUser,
                'email' => $adminUser?->email,
                'name' => $adminUser?->name,
                'last_sync' => $adminUser?->last_sync ? (string) $adminUser->last_sync : null,
                'message' => $adminUser
                    ? 'Akun Administrator e-Rapor ditemukan (' . $adminUser->email . ').'
                    : 'Belum ada akun Administrator untuk sekolah ini di e-Rapor.',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('cekAdminFromSynchronizer error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan internal saat memeriksa akun Administrator e-Rapor.',
            ], 500);
        }
    }

    /**
     * Update the school Administrator email & password from Synchronizer.
     * Protected by auth.apikey + strict X-Api-Key/NPSN ownership checks.
     */
    private function updateAdminFromSynchronizer($items)
    {
        try {
            [$payload, $sekolah, $errorResponse] = $this->verifySynchronizerSchoolOwnership($items);
        if ($errorResponse) {
            return $errorResponse;
        }

        $email = strtolower(trim((string) ($payload->email ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json([
                'success' => false,
                'message' => 'Format email operator Dapodik tidak valid.',
            ], 422);
        }

        $password = (string) ($payload->password ?? '');
        if ($password === '') {
            return response()->json([
                'success' => false,
                'message' => 'Password operator Dapodik tidak ditemukan.',
            ], 422);
        }
        $password = $this->normalizeDapodikPasswordHash($password);

        $adminUser = $this->findSchoolAdminUser($sekolah->sekolah_id, $email);

        $emailTaken = User::where('email', $email)
            ->when($adminUser, fn ($q) => $q->where('user_id', '!=', $adminUser->user_id))
            ->exists();

        if ($emailTaken) {
            return response()->json([
                'success' => false,
                'message' => 'Email tersebut sudah digunakan oleh akun lain di e-Rapor.',
            ], 422);
        }

        if (!$adminUser) {
            $adminUser = User::create([
                'sekolah_id' => $sekolah->sekolah_id,
                'name' => 'Administrator',
                'email' => $email,
                'password' => $password,
                'last_sync' => now(),
            ]);
            $adminRole = Role::where('name', 'admin')->first();
            $semester = Semester::where('periode_aktif', 1)->first();
            if ($adminRole && $semester) {
                $team = Team::updateOrCreate([
                    'name' => $semester->nama,
                    'display_name' => $semester->nama,
                    'description' => $semester->nama,
                ]);
                $adminUser->addRole($adminRole, $team);
            }
        } else {
            $adminUser->email = $email;
            $adminUser->password = $password;
            $adminUser->last_sync = now();
            $adminUser->save();
        }

            return response()->json([
                'success' => true,
                'email' => $email,
                'message' => 'Akun Administrator e-Rapor berhasil diperbarui ke ' . $email . '.',
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('updateAdminFromSynchronizer error: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan internal saat memperbarui akun Administrator e-Rapor.',
            ], 500);
        }
    }

    /**
     * Normalize Dapodik bcrypt prefix ($2b$/$2a$) to $2y$ so Laravel's 'hashed' cast
     * recognizes it via Hash::isHashed() and does not double-hash the password.
     */
    private function normalizeDapodikPasswordHash(string $password): string
    {
        if (str_starts_with($password, '$2b$') || str_starts_with($password, '$2a$')) {
            return '$2y$' . substr($password, 4);
        }

        return $password;
    }

    public function register(){
        $data = $this->create_user(request()->sekolah);
        $status = 200;
        if (is_array($data) && isset($data['__http_status'])) {
            $status = (int) $data['__http_status'];
            unset($data['__http_status']);
        }
        return response()->json($data, $status);
    }
    private function create_user($data){
        if (!is_array($data) && !is_object($data)) {
            return [
                '__http_status' => 422,
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Gagal!',
                'text' => 'Payload registrasi sekolah tidak lengkap.',
            ];
        }
        $data = array_to_object($data);
        $sekolahId = trim((string) ($data->sekolah_id ?? ''));
        $email = trim((string) ($data->pengguna->username ?? ''));
        $rawPassword = (string) ($data->pengguna->password ?? '');
        if ($sekolahId === '' || $email === '' || $rawPassword === '') {
            return [
                '__http_status' => 422,
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Gagal!',
                'text' => 'Payload registrasi sekolah tidak lengkap.',
            ];
        }
        if (Sekolah::count() > 0 || User::count() > 0) {
            \Illuminate\Support\Facades\Log::warning('Percobaan registrasi ulang /api/sinkronisasi/register ditolak.', [
                'ip' => request()->ip(),
                'sekolah_id' => $sekolahId,
            ]);
            return [
                '__http_status' => 403,
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Ditolak!',
                'text' => 'Registrasi awal sudah dinonaktifkan karena e-Rapor sudah memiliki sekolah atau akun terdaftar.',
            ];
        }
        $password = $this->normalizeDapodikPasswordHash($rawPassword);
        $set_data = $data;
        $semester = Semester::where('periode_aktif', 1)->first();
        if (!$semester) {
            return [
                '__http_status' => 422,
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Gagal!',
                'text' => 'Semester aktif belum tersedia.',
            ];
        }
        $bentuk_pendidikan = config('erapor.bentuk_pendidikan');
        $allowed = FALSE;
        if($bentuk_pendidikan){
            if(in_array($set_data->bentuk_pendidikan_id, $bentuk_pendidikan)){
                $allowed = TRUE;
            }
        }
        if($allowed){
            $get_kode_wilayah = $set_data->wilayah;
            $kode_wilayah = $set_data->kode_wilayah;
            $kecamatan = '-';
            $kabupaten = '-';
            $provinsi = '-';
            if($get_kode_wilayah){
                $kode_wilayah = $get_kode_wilayah->kode_wilayah;
                if($get_kode_wilayah->parrent_recursive){
                    $kecamatan = $get_kode_wilayah->parrent_recursive->nama;
                    if($get_kode_wilayah->parrent_recursive->parrent_recursive){
                        $kabupaten = $get_kode_wilayah->parrent_recursive->parrent_recursive->nama;
                        if($get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive){
                            $provinsi = $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->nama;
                            MstWilayah::updateOrCreate(
                                [
                                    'kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->kode_wilayah,
                                ],
                                [
                                    'nama' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->nama,
                                    'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->id_level_wilayah,
                                    'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->mst_kode_wilayah,
                                    'negara_id' => $get_kode_wilayah->parrent_recursive->parrent_recursive->parrent_recursive->negara_id,
                                    'last_sync' => now(),
                                ]
                            );
                        }
                        MstWilayah::updateOrCreate(
                            [
                                'kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->kode_wilayah,
                            ],
                            [
                                'nama' => $get_kode_wilayah->parrent_recursive->parrent_recursive->nama,
                                'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->id_level_wilayah,
                                'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->parrent_recursive->mst_kode_wilayah,
                                'negara_id' => $get_kode_wilayah->parrent_recursive->parrent_recursive->negara_id,
                                'last_sync' => now(),
                            ]
                        );
                    }
                    MstWilayah::updateOrCreate(
                        [
                            'kode_wilayah' => $get_kode_wilayah->parrent_recursive->kode_wilayah,
                        ],
                        [
                            'nama' => $get_kode_wilayah->parrent_recursive->nama,
                            'id_level_wilayah' => $get_kode_wilayah->parrent_recursive->id_level_wilayah,
                            'mst_kode_wilayah' => $get_kode_wilayah->parrent_recursive->mst_kode_wilayah,
                            'negara_id' => $get_kode_wilayah->parrent_recursive->negara_id,
                            'last_sync' => now(),
                        ]
                    );
                }
                MstWilayah::updateOrCreate(
                    [
                        'kode_wilayah' => $get_kode_wilayah->kode_wilayah,
                    ],
                    [
                        'nama' => $get_kode_wilayah->nama,
                        'id_level_wilayah' => $get_kode_wilayah->id_level_wilayah,
                        'mst_kode_wilayah' => $get_kode_wilayah->mst_kode_wilayah,
                        'negara_id' => $get_kode_wilayah->negara_id,
                        'last_sync' => now(),
                    ]
                );
            }
            $sekolah = Sekolah::updateOrCreate(
                ['sekolah_id' => $set_data->sekolah_id],
                [
                    'npsn' 					=> $set_data->npsn,
                    'nss' 					=> $set_data->nss,
                    'nama' 					=> $set_data->nama,
                    'alamat' 				=> $set_data->alamat_jalan,
                    'desa_kelurahan'		=> $set_data->desa_kelurahan,
                    'kode_wilayah'			=> $kode_wilayah,
                    'kecamatan' 			=> $kecamatan,
                    'kabupaten' 			=> $kabupaten,
                    'provinsi' 				=> $provinsi,
                    'kode_pos' 				=> $set_data->kode_pos,
                    'lintang' 				=> $set_data->lintang,
                    'bujur' 				=> $set_data->bujur,
                    'no_telp' 				=> $set_data->nomor_telepon,
                    'no_fax' 				=> $set_data->nomor_fax,
                    'email' 				=> $set_data->email,
                    'website' 				=> $set_data->website,
                    'status_sekolah'		=> $set_data->status_sekolah,
                    'bentuk_pendidikan_id'  => $set_data->bentuk_pendidikan_id,
                    'last_sync'				=> now(),
                ]
            );
            $semester = Semester::where('periode_aktif', 1)->first();
            $user = User::create([
                'sekolah_id' => $sekolah->sekolah_id,
                'name' => 'Administrator',
                'email' => $email,
                'password' => $password,
                'last_sync'	=> now(),
            ]);
            $adminRole = Role::where('name', 'admin')->first();
            $team = Team::updateOrCreate([
                'name' => $semester->nama,
                'display_name' => $semester->nama,
                'description' => $semester->nama,
            ]);
            $user->addRole($adminRole, $team);
            $output = [
                'icon' => 'tabler-check',
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'URL e-Rapor SMK v8 berhasil disimpan',
            ]; 
        } else {
            $output = [
                'color' => 'error',
                'icon' => 'tabler-xbox-x',
                'title' => 'Gagal!',
                'text' => 'Sekolah tidak ditemukan',
            ];
        }
        return $output;
    }
}
