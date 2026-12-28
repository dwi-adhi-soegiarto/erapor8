<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Sekolah;
use App\Models\Semester;
use App\Models\StatusPenilaian;
use App\Models\TujuanPembelajaran;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\AnggotaRombel;
use App\Models\DeskripsiMataPelajaran;
use App\Models\Absensi;
use App\Models\NilaiAkhir;
use App\Models\PesertaDidik;

class DashboardController extends Controller
{
    public function index()
    {
        $user = auth()->user();
        if (!$user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak: akun tidak terhubung ke sekolah.'], 403);
        }
        if($user->hasRole(['admin', 'tu'], request()->periode_aktif)){
            $data = $this->dashboard_admin();
        } elseif($user->hasRole('guru', request()->periode_aktif)){
            $data = $this->dashboard_guru();
        } elseif($user->hasRole('siswa', request()->periode_aktif)){
            $data = $this->dashboard_siswa();
        } else {
            $data = $this->dashboard_user();
        }
        return response()->json($data);
    }
    public function status_penilaian(){
      $user = request()->user();
      $semesterId = request()->semester_id;
      $semester = $semesterId ? Semester::find($semesterId) : Semester::where('periode_aktif', 1)->first();
      if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole(['admin', 'waka'], $semester->nama)) {
         return response()->json([
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Hanya Administrator atau Waka yang boleh mengubah status penilaian.',
         ], 403);
      }
      $insert = 0;
      if(request()->has('rombongan_belajar_id')){
         $rombel = RombonganBelajar::where('sekolah_id', $user->sekolah_id)
            ->find(request()->rombongan_belajar_id);
         if (!$rombel) {
            return response()->json([
               'color' => 'error',
               'title' => 'Gagal!',
               'text' => 'Rombongan belajar tidak ditemukan.',
            ], 404);
         }
         $rombel->kunci_nilai = (request()->status) ? 0 : 1;
         $insert = $rombel->save();
      } else {
         $insert = StatusPenilaian::updateOrCreate(
            [
               'sekolah_id' => $user->sekolah_id,
               'semester_id' => $semester->semester_id,
            ],
            ['status' => (request()->status) ? 1 : 0]
         );
      }
      if($insert){
         $data = [
             'color' => 'success',
             'title' => 'Berhasil',
             'text' => 'Status Penilaian berhasil di simpan',
             'status' => (request()->status) ? 0 : 1,
         ];
     } else {
         $data = [
             'color' => 'error',
             'title' => 'Gagal',
             'text' => 'Status Penilaian gagal disimpan. Silahkan coba beberapa saat lagi!',
             'status' => (request()->status) ? 0 : 1,
         ];
     }
     return response()->json($data);
   }
    private function dashboard_admin(){
        $sekolahId = (string) request()->user()?->sekolah_id;
        $sekolah = Sekolah::with(['kepala_sekolah' => function($query){
            $query->where('semester_id', request()->semester_id);
        }])->withCount([
            'ptk' => function($query){
                $query->where('is_dapodik', 1);
                $query->whereDoesntHave('ptk_keluar', function($query){
                $query->where('semester_id', request()->semester_id);
            });
            },
            'pd_aktif' => function($query){
                $query->where('semester_id', request()->semester_id);
                $query->whereHas('rombongan_belajar', function($query){
                    $query->where('jenis_rombel', 1);
                });
            },
            'nilai_akhir' => function($query) use ($sekolahId){
                $query->whereHas('pembelajaran', function($query) use ($sekolahId){
                    $query->where('sekolah_id', $sekolahId);
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'cp' => function($query) use ($sekolahId){
                $query->whereHas('pembelajaran', function($query) use ($sekolahId){
                    $query->where('sekolah_id', $sekolahId);
                    $query->where('semester_id', request()->semester_id);
                });
            },
            'nilai_projek' => function($query) use ($sekolahId){
                $query->whereHas('anggota_rombel', function($query) use ($sekolahId){
                    $query->where('sekolah_id', $sekolahId);
                    $query->where('semester_id', request()->semester_id);
                });
                $query->whereNotNull('rencana_budaya_kerja_id');
            }
        ])->find($sekolahId);
        if (!$sekolah) {
            return [
                'sekolah' => null,
                'rekap' => [],
                'status_penilaian' => false,
                'helpdesk' => [],
            ];
        }
        $status_penilaian = StatusPenilaian::firstOrCreate(
            [
                'sekolah_id' => $sekolahId,
                'semester_id' => request()->semester_id,
            ],
            ['status' => 1]
        );
         $tp = TujuanPembelajaran::where(function($query) use ($sekolahId){
            $query->whereHas('cp', function($query) use ($sekolahId){
               $query->whereHas('pembelajaran', function($query) use ($sekolahId){
                  $query->where('sekolah_id', $sekolahId);
                  $query->where('semester_id', request()->semester_id);
               });
            });
            $query->orWhereHas('kd', function($query) use ($sekolahId){
                  $query->whereHas('pembelajaran', function($query) use ($sekolahId){
                  $query->where('sekolah_id', $sekolahId);
                  $query->where('semester_id', request()->semester_id);
               });
            });
         })->count();
         $data = [
            'sekolah' => $sekolah,
            'rekap' => [
                [
                'data' => 'PTK',
                'jml' => $sekolah->ptk_count,
                'icon' => 'user-graduate',
                'variant' => 'info',
                'html' => '',
                ],
                [
                'data' => 'Peserta Didik',
                'jml' => $sekolah->pd_aktif_count,
                'icon' => 'children',
                'variant' => 'warning',
                'html' => '',
                ],
                [
                'data' => 'CP',
                'jml' => $sekolah->cp_count,
                'icon' => 'list-check',
                'variant' => 'success',
                'html' => 'Jumlah Mata Pelajaran yang telah di input Deskripsi Capaian Pembelajaran',
                ],
                [
                'data' => 'TP',
                'jml' => $tp,
                  'icon' => 'spell-check',
                  'variant' => 'error',
                  'html' => 'Jumlah Tujuan Pembelajaran yang telah di input oleh PTKa',
                ],
                [
                'data' => 'Nilai Akhir',
                'jml' => $sekolah->nilai_akhir_count,
                'icon' => 'list-check',
                'variant' => 'primary',
                'html' => 'Jumlah Nilai Akhir yang siap dicetak',
                ],
                [
                'data' => 'Nilai Projek',
                'jml' => $sekolah->nilai_projek_count,
                'icon' => 'list-check',
                'variant' => 'error',
                'html' => 'Jumlah Peserta Didik yang telah dinilai P5',
                ],
            ],
            'app' => [
                'app_name' => config('app.name'),
                'app_version' => get_setting('app_version'),
                'db_version' => get_setting('db_version'),
                'status_penilaian' => ($status_penilaian->status) ? TRUE: FALSE
            ],
            'text_wa' => urlencode('Mohon bantuan terkait e-Rapor SMK'."\n".'NPSN:'.$sekolah->npsn),
            'helpdesk' => [
                [
                'nama' => 'Wahyudin',
                'hp' => '628156441864',
                'instansi' => 'SMKN 1 Tangerang',
                ],
                [
                'nama' => 'Ahmad Aripin',
                'hp' => '6281229997730',
                'instansi' => 'SMK Ariya Metta Tangerang'
                ],
                [
                'nama' => 'Ikhsan Wijaya',
                'hp' => '6282174508706',
                'instansi' => 'SMKN 1 Lubuk Sikaping',
                ],
                [
                'nama' => 'Adhi Prasetya',
                'hp' => '6285643935009',
                'instansi' => 'SMK Muhammadiyah 1 Temon',
                ],
                [
                'nama' => 'Bambang Hermanto',
                'hp' => '6281356723484',
                'instansi' => 'SMK Budi Luhur Sintang',
                ],
                [
                'nama' => 'Djoko Poernomo',
                'hp' => '628119890509',
                'instansi' => 'SMKN 51 Jakarta',
                ],
                [
                'nama' => 'Muhamad Nazmudin',
                'hp' => '6285651414221',
                'instansi' => 'SMK Negeri 1 Cilimus',
                ],
                [
                'nama' => 'Didik Harianto',
                'hp' => '6285258636767',
                'instansi' => 'SMKN 1 Kraksaan'
                ],
                [
                'nama' => 'Iwan Sutisna',
                'hp' => '6285258636767',
                'instansi' => 'SMKN 1 Lemahabang'
                ],
            ],
        ];
        return $data;
    }
    private function applyAktPdJudulMatchColumn($query): void
    {
        $query->where(function ($j) {
            $j->whereRaw('LOWER(akt_pd.judul_akt_pd) = LOWER(pembelajaran.nama_mata_pelajaran)')
                ->orWhereRaw("LOWER(akt_pd.judul_akt_pd) = 'pkl_' || LOWER(pembelajaran.nama_mata_pelajaran)")
                ->orWhereRaw("'pkl_' || LOWER(akt_pd.judul_akt_pd) = LOWER(pembelajaran.nama_mata_pelajaran)")
                ->orWhereRaw("LOWER(akt_pd.judul_akt_pd) = 'pkl ' || LOWER(pembelajaran.nama_mata_pelajaran)")
                ->orWhereRaw("'pkl ' || LOWER(akt_pd.judul_akt_pd) = LOWER(pembelajaran.nama_mata_pelajaran)")
                ->orWhereRaw("LOWER(akt_pd.judul_akt_pd) = 'pkl-' || LOWER(pembelajaran.nama_mata_pelajaran)")
                ->orWhereRaw("'pkl-' || LOWER(akt_pd.judul_akt_pd) = LOWER(pembelajaran.nama_mata_pelajaran)");
        });
    }
    private function pklJudulCandidates(?string $name): array
    {
        $normalized = strtolower(trim((string) $name));
        if ($normalized === '') {
            return [];
        }
        $base = preg_replace('/^pkl[\s_.:-]+/', '', $normalized);
        $candidates = [$normalized];
        if ($base !== '') {
            $candidates[] = $base;
            $candidates[] = 'pkl_' . $base;
            $candidates[] = 'pkl ' . $base;
            $candidates[] = 'pkl-' . $base;
        }
        return array_values(array_unique($candidates));
    }
    private function applyPklPembimbingCountFilter($query): void
    {
        $query->whereHas('praktik_kerja_lapangan', function ($query) {
            $query->where(function ($query) {
                $query->whereColumn('praktik_kerja_lapangan.guru_id', 'pembelajaran.guru_id')
                    ->orWhere(function ($query) {
                        $query->whereNotNull('pembelajaran.guru_pengajar_id')
                            ->whereColumn('praktik_kerja_lapangan.guru_id', 'pembelajaran.guru_pengajar_id');
                    })
                    ->orWhereExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('pengajar_pkl')
                            ->join('guru as pp_guru', 'pp_guru.guru_id', '=', 'pengajar_pkl.guru_id')
                            ->whereNull('pp_guru.deleted_at')
                            ->whereColumn('pengajar_pkl.pembelajaran_id', 'pembelajaran.pembelajaran_id')
                            ->whereColumn('pengajar_pkl.guru_id', 'praktik_kerja_lapangan.guru_id');
                    });
            });
            $query->where(function ($query) {
                $query->whereRaw("LOWER(pembelajaran.nama_mata_pelajaran) = 'praktik kerja lapangan'")
                    ->orWhereNotExists(function ($sub) {
                        $sub->selectRaw('1')
                            ->from('pembelajaran as p2')
                            ->whereColumn('p2.rombongan_belajar_id', 'pembelajaran.rombongan_belajar_id')
                            ->whereColumn('p2.semester_id', 'pembelajaran.semester_id')
                            ->where('p2.mata_pelajaran_id', 800001000)
                            ->whereColumn('p2.pembelajaran_id', '<>', 'pembelajaran.pembelajaran_id')
                            ->whereNull('p2.deleted_at')
                            ->whereNotNull('p2.kelompok_id')
                            ->whereNotNull('p2.no_urut')
                            ->where(function ($q) {
                                $q->whereColumn('p2.guru_id', 'pembelajaran.guru_id')
                                    ->orWhereColumn('p2.guru_pengajar_id', 'pembelajaran.guru_id')
                                    ->orWhere(function ($q2) {
                                        $q2->whereNotNull('pembelajaran.guru_pengajar_id')
                                            ->where(function ($q3) {
                                                $q3->whereColumn('p2.guru_id', 'pembelajaran.guru_pengajar_id')
                                                    ->orWhereColumn('p2.guru_pengajar_id', 'pembelajaran.guru_pengajar_id');
                                            });
                                    })
                                    ->orWhereExists(function ($extraSub) {
                                        $extraSub->selectRaw('1')
                                            ->from('pengajar_pkl as pp2')
                                            ->join('guru as pp2_guru', 'pp2_guru.guru_id', '=', 'pp2.guru_id')
                                            ->whereNull('pp2_guru.deleted_at')
                                            ->whereColumn('pp2.pembelajaran_id', 'p2.pembelajaran_id')
                                            ->where(function ($match) {
                                                $match->whereColumn('pp2.guru_id', 'pembelajaran.guru_id')
                                                    ->orWhere(function ($matchPengajar) {
                                                        $matchPengajar->whereNotNull('pembelajaran.guru_pengajar_id')
                                                            ->whereColumn('pp2.guru_id', 'pembelajaran.guru_pengajar_id');
                                                    })
                                                    ->orWhereExists(function ($matchExtra) {
                                                        $matchExtra->selectRaw('1')
                                                            ->from('pengajar_pkl as pp1')
                                                            ->join('guru as pp1_guru', 'pp1_guru.guru_id', '=', 'pp1.guru_id')
                                                            ->whereNull('pp1_guru.deleted_at')
                                                            ->whereColumn('pp1.pembelajaran_id', 'pembelajaran.pembelajaran_id')
                                                            ->whereColumn('pp1.guru_id', 'pp2.guru_id');
                                                    });
                                            });
                                    });
                            });
                    })
                    ->orWhereHas('akt_pd', function ($aktQuery) {
                        $this->applyAktPdJudulMatchColumn($aktQuery);
                    });
            });
        });
    }
    private function shouldFilterPklByAktPdJudul(Pembelajaran $pembelajaran): bool
    {
        if (strtolower((string) $pembelajaran->nama_mata_pelajaran) === 'praktik kerja lapangan') {
            return false;
        }

        $guruIds = array_values(array_unique(array_filter(array_merge(
            [$pembelajaran->guru_id, $pembelajaran->guru_pengajar_id],
            $pembelajaran->pengajarTambahan()->pluck('guru.guru_id')->all()
        ))));
        if (empty($guruIds)) {
            return false;
        }

        return Pembelajaran::where('rombongan_belajar_id', $pembelajaran->rombongan_belajar_id)
            ->where('semester_id', $pembelajaran->semester_id)
            ->where('mata_pelajaran_id', 800001000)
            ->where('pembelajaran_id', '<>', $pembelajaran->pembelajaran_id)
            ->whereNotNull('kelompok_id')
            ->whereNotNull('no_urut')
            ->where(function ($query) use ($guruIds) {
                $query->whereIn('guru_id', $guruIds)
                    ->orWhereIn('guru_pengajar_id', $guruIds)
                    ->orWhereHas('pengajarTambahan', fn ($q) => $q->whereIn('guru.guru_id', $guruIds));
            })
            ->exists();
    }
    private function kondisi(){
      return function($query){
         $query->withCount([
            'anggota_rombel',
            'pd_pkl' => function($query){
               $this->applyPklPembimbingCountFilter($query);
            },
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $this->applyPklPembimbingCountFilter($query);
               $query->whereHas('nilai_pkl', function($query){
                  $query->whereColumn('nilai_pkl.pkl_id', 'pd_pkl.pkl_id');
               });
            }
          ]);
          $query->orderBy('mata_pelajaran_id');
          $query->where('semester_id', request()->semester_id);
          $query->where('sekolah_id', (string) request()->user()?->sekolah_id);
          $query->whereNotNull('kelompok_id');
          $query->whereNotNull('no_urut');
          $query->where(function($query){
             $query->where(function($q){
                $q->where('mata_pelajaran_id', '<>', 800001000);
                $q->where(function($guruQuery){
                   $guruQuery->where('guru_id', request()->guru_id)
                      ->orWhere('guru_pengajar_id', request()->guru_id);
                });
             })->orWhere(function($q){
                $q->where('mata_pelajaran_id', 800001000);
                $q->where(function($guruQuery){
                   $guruQuery->where('guru_pengajar_id', request()->guru_id)
                      ->orWhereHas('pengajarTambahan', fn ($extra) => $extra->whereKey(request()->guru_id))
                      ->orWhere(function($dapodikQuery){
                         $dapodikQuery->where('guru_id', request()->guru_id)
                            ->where(function($emptyPengajar){
                               $emptyPengajar->whereNull('guru_pengajar_id')
                                  ->orWhereColumn('guru_pengajar_id', 'guru_id');
                            });
                      });
                });
                $q->where(function($hasStudents){
                   $hasStudents->whereHas('pd_pkl', function($pdPklQuery){
                      $this->applyPklPembimbingCountFilter($pdPklQuery);
                   })->orWhereExists(function($aktSub){
                      $aktSub->selectRaw('1')
                         ->from('akt_pd')
                         ->join('bimbing_pd', 'bimbing_pd.akt_pd_id', '=', 'akt_pd.akt_pd_id')
                         ->join('anggota_akt_pd', 'anggota_akt_pd.akt_pd_id', '=', 'akt_pd.akt_pd_id')
                         ->join('anggota_rombel', 'anggota_rombel.peserta_didik_id', '=', 'anggota_akt_pd.peserta_didik_id')
                         ->whereNull('akt_pd.deleted_at')
                         ->whereNull('bimbing_pd.deleted_at')
                         ->whereNull('anggota_akt_pd.deleted_at')
                         ->whereNull('anggota_rombel.deleted_at')
                         ->whereColumn('anggota_rombel.rombongan_belajar_id', 'pembelajaran.rombongan_belajar_id')
                         ->whereColumn('anggota_rombel.semester_id', 'pembelajaran.semester_id')
                         ->whereNotExists(function($plannedSub){
                            $plannedSub->selectRaw('1')
                               ->from('pd_pkl')
                               ->join('praktik_kerja_lapangan', 'praktik_kerja_lapangan.pkl_id', '=', 'pd_pkl.pkl_id')
                               ->whereColumn('pd_pkl.peserta_didik_id', 'anggota_akt_pd.peserta_didik_id')
                               ->whereColumn('praktik_kerja_lapangan.akt_pd_id', 'akt_pd.akt_pd_id')
                               ->whereColumn('praktik_kerja_lapangan.rombongan_belajar_id', 'pembelajaran.rombongan_belajar_id')
                               ->whereColumn('praktik_kerja_lapangan.semester_id', 'pembelajaran.semester_id');
                         })
                         ->where(function($bimbingGuru){
                            $bimbingGuru->whereColumn('bimbing_pd.guru_id', 'pembelajaran.guru_id')
                               ->orWhere(function($pengajarBimbing){
                                  $pengajarBimbing->whereNotNull('pembelajaran.guru_pengajar_id')
                                     ->whereColumn('bimbing_pd.guru_id', 'pembelajaran.guru_pengajar_id');
                               })
                               ->orWhereExists(function($extraBimbing){
                                  $extraBimbing->selectRaw('1')
                                     ->from('pengajar_pkl')
                                     ->join('guru as pp_guru', 'pp_guru.guru_id', '=', 'pengajar_pkl.guru_id')
                                     ->whereNull('pp_guru.deleted_at')
                                     ->whereColumn('pengajar_pkl.pembelajaran_id', 'pembelajaran.pembelajaran_id')
                                     ->whereColumn('pengajar_pkl.guru_id', 'bimbing_pd.guru_id');
                               });
                         })
                         ->where(function($judulMatch){
                            $judulMatch->whereRaw("LOWER(pembelajaran.nama_mata_pelajaran) = 'praktik kerja lapangan'")
                               ->orWhereNotExists(function($otherPkl){
                                  $otherPkl->selectRaw('1')
                                     ->from('pembelajaran as p2')
                                     ->whereColumn('p2.rombongan_belajar_id', 'pembelajaran.rombongan_belajar_id')
                                     ->whereColumn('p2.semester_id', 'pembelajaran.semester_id')
                                     ->where('p2.mata_pelajaran_id', 800001000)
                                     ->whereColumn('p2.pembelajaran_id', '<>', 'pembelajaran.pembelajaran_id')
                                     ->whereNull('p2.deleted_at')
                                     ->whereNotNull('p2.kelompok_id')
                                     ->whereNotNull('p2.no_urut')
                                     ->where(function($sameGuru){
                                        $sameGuru->whereColumn('p2.guru_id', 'pembelajaran.guru_id')
                                           ->orWhereColumn('p2.guru_pengajar_id', 'pembelajaran.guru_id')
                                           ->orWhere(function($samePengajar){
                                              $samePengajar->whereNotNull('pembelajaran.guru_pengajar_id')
                                                 ->where(function($q3){
                                                    $q3->whereColumn('p2.guru_id', 'pembelajaran.guru_pengajar_id')
                                                       ->orWhereColumn('p2.guru_pengajar_id', 'pembelajaran.guru_pengajar_id');
                                                 });
                                           })
                                           ->orWhereExists(function($extraSub){
                                              $extraSub->selectRaw('1')
                                                 ->from('pengajar_pkl as pp2')
                                                 ->join('guru as pp2_guru', 'pp2_guru.guru_id', '=', 'pp2.guru_id')
                                                 ->whereNull('pp2_guru.deleted_at')
                                                 ->whereColumn('pp2.pembelajaran_id', 'p2.pembelajaran_id')
                                                 ->where(function($match){
                                                    $match->whereColumn('pp2.guru_id', 'pembelajaran.guru_id')
                                                       ->orWhere(function($matchPengajar){
                                                          $matchPengajar->whereNotNull('pembelajaran.guru_pengajar_id')
                                                             ->whereColumn('pp2.guru_id', 'pembelajaran.guru_pengajar_id');
                                                       })
                                                       ->orWhereExists(function($matchExtra){
                                                          $matchExtra->selectRaw('1')
                                                             ->from('pengajar_pkl as pp1')
                                                             ->join('guru as pp1_guru', 'pp1_guru.guru_id', '=', 'pp1.guru_id')
                                                             ->whereNull('pp1_guru.deleted_at')
                                                             ->whereColumn('pp1.pembelajaran_id', 'pembelajaran.pembelajaran_id')
                                                             ->whereColumn('pp1.guru_id', 'pp2.guru_id');
                                                       });
                                                 });
                                           });
                                     });
                               })
                               ->orWhere(function ($aktQuery) {
                                  $this->applyAktPdJudulMatchColumn($aktQuery);
                               });
                         });
                   });
                });
             });
          });
      };
    }
    private function dashboard_guru(){
        $data_rombel = RombonganBelajar::withCount('anggota_rombel')->withWhereHas('pembelajaran', $this->kondisi())->with(['wali_kelas' => function($query){
         $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
      }])->orderBy('tingkat')->get();
      $result = [];
      $no = 1;
      foreach($data_rombel as $rombel){
         foreach($rombel->pembelajaran as $pembelajaran){
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $pembelajaran->pembelajaran_id,
               'rombongan_belajar_id' => $pembelajaran->rombongan_belajar_id,
               'mata_pelajaran_id' => $pembelajaran->mata_pelajaran_id,
               'induk_pembelajaran_id' => $pembelajaran->induk_pembelajaran_id,
               'nama_mata_pelajaran' => $pembelajaran->nama_mata_pelajaran,
               'rombel' => $rombel->nama,
               'wali_kelas' => ($rombel->wali_kelas) ? $rombel->wali_kelas->nama_lengkap : '-',
               'pd' => $pembelajaran->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($pembelajaran->pembelajaran_id, $pembelajaran->rombongan_belajar_id),
               'kkm' => $pembelajaran->kkm,
               'kelompok_id' => $pembelajaran->kelompok_id,
               'semester_id' => $pembelajaran->semester_id,
               'pd_pkl_count' => $pembelajaran->pd_pkl_count,
               'pd_pkl_dinilai' => $pembelajaran->pd_pkl_dinilai,
            ];
         }
      }
      return ['pembelajaran' => $result];
    }
    private function dashboard_siswa(){
        $data = [];
        return response()->json($data);
    }
    private function dashboard_user(){
        $data = [];
        return response()->json($data);
    }
   public function wali_matpil(){
      $user = request()->user();
      if (!$user || empty($user->sekolah_id)) {
         return response()->json(['message' => 'Akses ditolak.'], 403);
      }
      $semester = request()->semester_id ? Semester::find(request()->semester_id) : Semester::where('periode_aktif', 1)->first();
      $isPrivileged = $semester && $user->hasRole(['admin', 'waka', 'tu'], $semester->nama);
      $sekolahId = (string) $user->sekolah_id;
      $requestedGuruId = request()->guru_id;
      if (!$isPrivileged) {
         if ((request()->filled('sekolah_id') && request()->sekolah_id !== $sekolahId)
            || ($requestedGuruId && $requestedGuruId !== $user->guru_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
         }
         $guruId = $user->guru_id;
      } else {
         $guruId = $requestedGuruId ?: $user->guru_id;
      }
      $rombel = RombonganBelajar::withCount('anggota_rombel')->where(function($query) use ($guruId, $sekolahId){
         $query->where('jenis_rombel', 16);
         $query->where('guru_id', $guruId);
         $query->where('semester_id', request()->semester_id);
         $query->where('sekolah_id', $sekolahId);
      })->first();
      $result = [];
      if($rombel){
         $pembelajaran = Pembelajaran::where(function($query) use ($rombel){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->where('rombongan_belajar_id', $rombel->rombongan_belajar_id);
            /*$query->whereHas('rombongan_belajar', function($query){
               $query->where('jenis_rombel', 1);
               $query->where('guru_id', request()->guru_id);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', request()->sekolah_id);
            });*/
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
         ])->withCount([
            'pd_pkl' => function($query){
               $this->applyPklPembimbingCountFilter($query);
            },
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $this->applyPklPembimbingCountFilter($query);
               $query->whereHas('nilai_pkl', function($query){
                  $query->whereColumn('nilai_pkl.pkl_id', 'pd_pkl.pkl_id');
               });
            },
            'tema as sub_mapel_count' => function($query){
               $query->where('mata_pelajaran_id', '!=', '800001000');
            },
          ])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result = [];
         foreach($pembelajaran as $item){
            if((string) $item->mata_pelajaran_id === '800001000' && (int) $item->pd_pkl_count === 0){
               continue;
            }
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $item->pembelajaran_id,
               'mata_pelajaran_id' => $item->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
               'guru' => ($item->pengajar) ? $item->pengajar->nama_lengkap : $item->guru->nama_lengkap,
               'pd' => $rombel->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item->pembelajaran_id, $item->rombongan_belajar_id),
               'kkm' => $item->kkm,
               'kelompok_id' => $item->kelompok_id,
               'semester_id' => $item->semester_id,
               'pd_pkl_count' => $item->pd_pkl_count,
               'pd_pkl_dinilai' => $item->pd_pkl_dinilai,
               'has_sub_mapel' => (string) $item->mata_pelajaran_id !== '800001000' && is_null($item->induk_pembelajaran_id) && (int) $item->sub_mapel_count > 0,
            ];
         }
         return response()->json([
         'pembelajaran' => $result, 
         'rombel' => $rombel,
      ]);
      }
   }
   public function wali(){
      $user = request()->user();
      if (!$user || empty($user->sekolah_id)) {
         return response()->json(['message' => 'Akses ditolak.'], 403);
      }
      $semester = request()->semester_id ? Semester::find(request()->semester_id) : Semester::where('periode_aktif', 1)->first();
      $isPrivileged = $semester && $user->hasRole(['admin', 'waka', 'tu'], $semester->nama);
      $sekolahId = (string) $user->sekolah_id;
      $requestedGuruId = request()->guru_id;
      if (!$isPrivileged) {
         if ((request()->filled('sekolah_id') && request()->sekolah_id !== $sekolahId)
            || ($requestedGuruId && $requestedGuruId !== $user->guru_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
         }
         $guruId = $user->guru_id;
      } else {
         $guruId = $requestedGuruId ?: $user->guru_id;
      }
      $rombel = RombonganBelajar::withCount('anggota_rombel')->where(function($query) use ($guruId, $sekolahId){
         $query->where('jenis_rombel', 1);
         $query->where('guru_id', $guruId);
         $query->where('semester_id', request()->semester_id);
         $query->where('sekolah_id', $sekolahId);
      })->first();
      $result = [];
      $result_pilihan = [];
      $rombel_pilihan = '';
      if($rombel){
         //$rombel = $rombel->nama;
         $pembelajaran = Pembelajaran::where(function($query) use ($guruId, $sekolahId){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereHas('rombongan_belajar', function($query) use ($guruId, $sekolahId){
               $query->where('jenis_rombel', 1);
               $query->where('guru_id', $guruId);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', $sekolahId);
            });
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
         ])->withCount([
            'pd_pkl' => function($query){
               $this->applyPklPembimbingCountFilter($query);
            },
            'pd_pkl as pd_pkl_dinilai' => function($query){
               $this->applyPklPembimbingCountFilter($query);
               $query->whereHas('nilai_pkl', function($query){
                  $query->whereColumn('nilai_pkl.pkl_id', 'pd_pkl.pkl_id');
               });
            },
            'tema as sub_mapel_count' => function($query){
               $query->where('mata_pelajaran_id', '!=', '800001000');
            },
          ])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result = [];
         foreach($pembelajaran as $item){
            if((string) $item->mata_pelajaran_id === '800001000' && (int) $item->pd_pkl_count === 0){
               continue;
            }
            $result[] = [
               'no' => $no++,
               'pembelajaran_id' => $item->pembelajaran_id,
               'mata_pelajaran_id' => $item->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
               'guru' => ($item->pengajar) ? $item->pengajar->nama_lengkap : $item->guru->nama_lengkap,
               'pd' => $rombel->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item->pembelajaran_id, $item->rombongan_belajar_id),
               'kkm' => $item->kkm,
               'kelompok_id' => $item->kelompok_id,
               'semester_id' => $item->semester_id,
               'pd_pkl_count' => $item->pd_pkl_count,
               'pd_pkl_dinilai' => $item->pd_pkl_dinilai,
               'has_sub_mapel' => (string) $item->mata_pelajaran_id !== '800001000' && is_null($item->induk_pembelajaran_id) && (int) $item->sub_mapel_count > 0,
            ];
         }
         /*$pembelajaran_pilihan = Pembelajaran::where(function($query){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->whereHas('rombongan_belajar', function($query){
               $query->where('jenis_rombel', 16);
               $query->where('guru_id', request()->guru_id);
               $query->where('semester_id', request()->semester_id);
               $query->where('sekolah_id', request()->sekolah_id);
            });
         })->with([
            'guru' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
               }, 
            'pengajar' => function($query){
               $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang');
            },
            'rombongan_belajar' => function($query){
               $query->select('rombongan_belajar_id', 'nama');
            },
         ])->withCount(['anggota_rombel'])->orderBy('mata_pelajaran_id')->get();
         $no = 1;
         $result_pilihan = [];
         $rombel_pilihan = '';
         foreach($pembelajaran_pilihan as $item_pilihan){
            $result_pilihan[] = [
               'no' => $no++,
               'pembelajaran_id' => $item_pilihan->pembelajaran_id,
               'mata_pelajaran_id' => $item_pilihan->mata_pelajaran_id,
               'induk_pembelajaran_id' => $item_pilihan->induk_pembelajaran_id,
               'rombongan_belajar_id' => $item_pilihan->rombongan_belajar_id,
               'nama_mata_pelajaran' => $item_pilihan->nama_mata_pelajaran,
               'guru' => ($item_pilihan->pengajar) ? $item_pilihan->pengajar->nama_lengkap : $item_pilihan->guru->nama_lengkap,
               'rombel' => $item_pilihan->rombongan_belajar->nama,
               'wali_kelas' => ($item_pilihan->rombongan_belajar->wali_kelas) ? $item_pilihan->rombongan_belajar->wali_kelas->nama_lengkap : '-',
               'pd' => $item_pilihan->anggota_rombel_count,
               'pd_dinilai' => $this->anggota_dinilai($item_pilihan->pembelajaran_id, $item_pilihan->rombongan_belajar_id),
               'kkm' => $item_pilihan->kkm,
               'kelompok_id' => $item_pilihan->kelompok_id,
               'semester_id' => $item_pilihan->semester_id,
            ];
            $rombel_pilihan = $item_pilihan->rombongan_belajar;
         }*/
      }
      return response()->json([
         'pembelajaran' => $result, 
         'rombel' => $rombel,
         //'pembelajaran_pilihan' => $result_pilihan,
         //'rombel_pilihan' => $rombel_pilihan,
      ]);
   }
   public function anggota_dinilai($pembelajaran_id, $rombongan_belajar_id){
      $data = AnggotaRombel::whereHas('nilai_akhir', function($query) use ($pembelajaran_id, $rombongan_belajar_id){
         $query->where('rombongan_belajar_id', $rombongan_belajar_id);
         $query->where('pembelajaran_id', $pembelajaran_id);
      })->count();
      return $data;
   }
    public function detil_penilaian(){
        $pembelajaran = Pembelajaran::with([
            'induk' => function($query){
                $query->whereNotNull('kelompok_id');
                $query->whereNotNull('no_urut');
            }, 
            'rombongan_belajar' => function($query){
                $query->with([
                    'kurikulum',
                    'pd' => function($query){
                    $query->orderBy('nama');
                    $query->with([
                        'nilai_akhir_kurmer' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'nilai_akhir_pengetahuan' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'nilai_akhir_keterampilan' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                        },
                        'deskripsi_mapel' => function($query){
                            $query->where('pembelajaran_id', request()->pembelajaran_id);
                            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
                            $query->where('asal', 0);
                        },
                        'agama',
                    ]);
                },
                ]);
            },
        ])->withCount([
            'pd_pkl' => function($query){
                $this->applyPklPembimbingCountFilter($query);
            },
            'pd_pkl as pd_pkl_dinilai' => function($query){
                $this->applyPklPembimbingCountFilter($query);
                $query->whereHas('nilai_pkl', function($query){
                    $query->whereColumn('nilai_pkl.pkl_id', 'pd_pkl.pkl_id');
                });
            },
            'tema',
        ])->when(request()->user()?->sekolah_id, function ($query, $sekolahId) {
            $query->where('sekolah_id', $sekolahId);
        })->find(request()->pembelajaran_id);
        if (!$pembelajaran) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data pembelajaran tidak ditemukan.',
            ], 404);
        }
        $data_siswa = [];
        if($pembelajaran->mata_pelajaran_id == 800001000){
            $guruIds = array_values(array_unique(array_filter(array_merge(
            [$pembelajaran->guru_id, $pembelajaran->guru_pengajar_id],
            $pembelajaran->pengajarTambahan()->pluck('guru.guru_id')->all()
        ))));
            $filterByJudul = $this->shouldFilterPklByAktPdJudul($pembelajaran);
            $pembelajaran->load([
                'pd_pkl' => function($query) use ($guruIds, $filterByJudul, $pembelajaran){
                    $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds, $filterByJudul, $pembelajaran){
                        $query->whereIn('guru_id', $guruIds);
                        if($filterByJudul){
                            $juduls = $this->pklJudulCandidates($pembelajaran->nama_mata_pelajaran);
                            $query->whereHas('akt_pd', function($aktQuery) use ($juduls){
                                $aktQuery->whereIn(\DB::raw('LOWER(akt_pd.judul_akt_pd)'), $juduls);
                            });
                        }
                    });
                    $query->with([
                        'pd' => function($query){
                            $query->with([
                                'nilai_akhir_kurmer' => function($query){
                                    $query->where('pembelajaran_id', request()->pembelajaran_id);
                                },
                                'deskripsi_mapel' => function($query){
                                    $query->where('pembelajaran_id', request()->pembelajaran_id);
                                },
                                'agama',
                            ]);
                        },
                    ]);
                }
            ]);
            foreach($pembelajaran->pd_pkl as $pd){
                if ($pd->pd) {
                    $data_siswa[] = $pd->pd;
                }
            }
            $data_siswa = collect($data_siswa)
                ->unique('peserta_didik_id')
                ->sortBy('nama')
                ->values()
                ->all();
        } else {
            $data_siswa = $pembelajaran->rombongan_belajar->pd;
        }
        return response()->json([
            'pembelajaran' => $pembelajaran,
            'data_siswa' => $data_siswa,
            'merdeka' => merdeka($pembelajaran->rombongan_belajar->kurikulum->nama_kurikulum),
            'title' => 'Detil Penilaian Mata Pelajaran '.$pembelajaran->nama_mata_pelajaran,
            'is_ppa' => is_ppa($pembelajaran->semester_id),
        ]);
    }
    private function generateSinglePklPembelajaran(Pembelajaran $pembelajaran): array
    {
      $guruIds = array_values(array_unique(array_filter(array_merge(
         [$pembelajaran->guru_id, $pembelajaran->guru_pengajar_id],
         $pembelajaran->pengajarTambahan()->pluck('guru.guru_id')->all()
      ))));
      $filterByJudul = $pembelajaran->mata_pelajaran_id == 800001000 && $this->shouldFilterPklByAktPdJudul($pembelajaran);
      $pembelajaran->load([
         'pd_pkl' => function($query) use ($guruIds, $filterByJudul, $pembelajaran){
            $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds, $filterByJudul, $pembelajaran){
               $query->whereIn('guru_id', $guruIds);
               if($filterByJudul){
                  $juduls = $this->pklJudulCandidates($pembelajaran->nama_mata_pelajaran);
                  $query->whereHas('akt_pd', function($aktQuery) use ($juduls){
                     $aktQuery->whereIn(\DB::raw('LOWER(akt_pd.judul_akt_pd)'), $juduls);
                  });
               }
            });
            $query->withWhereHas('anggota_rombel', function($query) use ($pembelajaran){
               $query->where('rombongan_belajar_id', $pembelajaran->rombongan_belajar_id);
            });
            $query->withWhereHas('nilai_pkl', function($query) use ($guruIds, $filterByJudul, $pembelajaran){
               $query->whereHas('praktik_kerja_lapangan', function($query) use ($guruIds, $filterByJudul, $pembelajaran){
                  $query->whereIn('guru_id', $guruIds);
                  if($filterByJudul){
                     $juduls = $this->pklJudulCandidates($pembelajaran->nama_mata_pelajaran);
                     $query->whereHas('akt_pd', function($aktQuery) use ($juduls){
                        $aktQuery->whereIn(\DB::raw('LOWER(akt_pd.judul_akt_pd)'), $juduls);
                     });
                  }
               });
            });
            $query->withSum('absensi_pkl as sakit', 'sakit');
            $query->withSum('absensi_pkl as izin', 'izin');
            $query->withSum('absensi_pkl as alpa', 'alpa');
         }
      ]);

      if($pembelajaran->pd_pkl->isEmpty()){
         return [
            'generated' => false,
            'pd_count' => 0,
            'pd_pkl' => $pembelajaran->pd_pkl,
            'nilai' => [],
            'desc' => [],
         ];
      }

      $targetPembelajaranIds = [$pembelajaran->pembelajaran_id];
      if($pembelajaran->induk_pembelajaran_id){
         $indukExists = Pembelajaran::where('pembelajaran_id', $pembelajaran->induk_pembelajaran_id)
            ->where('mata_pelajaran_id', 800001000)
            ->exists();
         if($indukExists){
            $targetPembelajaranIds[] = $pembelajaran->induk_pembelajaran_id;
         }
      }

      $nilai = [];
      $desc = [];
      foreach($pembelajaran->pd_pkl as $pd){
         $nilai = [];
         $desc = [];
         foreach($pd->nilai_pkl as $nilai_pkl){
            if($nilai_pkl->pkl_id !== $pd->pkl_id){
               continue;
            }
            $nilai[] = $nilai_pkl->nilai;
            $desc[] = $nilai_pkl->deskripsi;
         }
         $nilaiAkhirVal = number_format(collect(array_filter($nilai))->avg(), 0);
         $descText = $desc ? collect(array_unique(array_filter($desc)))->implode(', ') : null;

         foreach($targetPembelajaranIds as $targetPembelajaranId){
            if($descText !== null && $descText !== ''){
               DeskripsiMataPelajaran::updateOrCreate(
                  [
                     'sekolah_id' => $pd->anggota_rombel->sekolah_id,
                     'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
                     'pembelajaran_id' => $targetPembelajaranId,
                  ],
                  [
                     'deskripsi_pengetahuan' => $descText,
                     'last_sync' => now()->subDays(30),
                  ]
               );
            }
            NilaiAkhir::updateOrCreate(
               [
                  'sekolah_id' => $pd->anggota_rombel->sekolah_id,
                  'pembelajaran_id' => $targetPembelajaranId,
                  'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
                  'kompetensi_id' => 4,
               ],
               [
                  'nilai' => $nilaiAkhirVal,
                  'last_sync' => now()->subDays(30),
               ]
            );
         }
         Absensi::updateOrCreate(
            [
               'sekolah_id' => $pd->anggota_rombel->sekolah_id,
               'anggota_rombel_id' => $pd->anggota_rombel->anggota_rombel_id,
            ],
            [
               'sakit' => $pd->sakit,
               'izin' => $pd->izin,
               'alpa' => $pd->alpa,
               'last_sync' => now()->subDays(30),
            ]
         );
      }

      return [
         'generated' => true,
         'pd_count' => $pembelajaran->pd_pkl->count(),
         'pd_pkl' => $pembelajaran->pd_pkl,
         'nilai' => $nilai,
         'desc' => $desc,
      ];
    }

    public function generate_nilai_pkl_bulk(){
      $rombel = RombonganBelajar::when(request()->user()?->sekolah_id, function ($query, $sekolahId) {
         $query->where('sekolah_id', $sekolahId);
      })->find(request()->rombongan_belajar_id);
      if(!$rombel){
         return response()->json([
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Data rombongan belajar tidak ditemukan.',
         ], 404);
      }

      $pembelajarans = Pembelajaran::where('rombongan_belajar_id', $rombel->rombongan_belajar_id)
         ->where('mata_pelajaran_id', 800001000)
         ->whereNotNull('kelompok_id')
         ->whereNotNull('no_urut')
         ->withCount([
            'pd_pkl' => function($query){
               $this->applyPklPembimbingCountFilter($query);
            },
         ])
         ->orderBy('nama_mata_pelajaran')
         ->get()
         ->filter(fn($item) => (int) $item->pd_pkl_count > 0)
         ->values();

      if($pembelajarans->isEmpty()){
         return response()->json([
            'color' => 'warning',
            'title' => 'Perhatian!',
            'text' => 'Tidak ada mata pelajaran PKL dengan siswa bimbingan pada rombongan belajar ini.',
            'generated_count' => 0,
            'skipped_count' => 0,
            'skipped_mapel' => [],
            'total_pd' => 0,
         ]);
      }

      $generatedCount = 0;
      $skippedCount = 0;
      $skippedMapel = [];
      $totalPd = 0;

      foreach($pembelajarans as $pb){
         $res = $this->generateSinglePklPembelajaran($pb);
         if($res['generated']){
            $generatedCount++;
            $totalPd += $res['pd_count'];
         } else {
            $skippedCount++;
            $skippedMapel[] = $pb->nama_mata_pelajaran;
         }
      }

      if($generatedCount > 0 && $skippedCount === 0){
         $color = 'success';
         $title = 'Berhasil!';
         $text = "Nilai PKL berhasil digenerate untuk {$generatedCount} mata pelajaran ({$totalPd} siswa).";
      } elseif($generatedCount > 0 && $skippedCount > 0){
         $color = 'warning';
         $title = 'Sebagian Berhasil!';
         $text = "Berhasil generate {$generatedCount} mata pelajaran ({$totalPd} siswa). {$skippedCount} mata pelajaran dilewati karena nilai PKL belum diinput (" . implode(', ', $skippedMapel) . ').';
      } else {
         $color = 'warning';
         $title = 'Perhatian!';
         $text = 'Nilai PKL belum diinput oleh Pembimbing PKL pada menu Praktik Kerja Lapangan.';
      }

      return response()->json([
         'color' => $color,
         'title' => $title,
         'text' => $text,
         'generated_count' => $generatedCount,
         'skipped_count' => $skippedCount,
         'skipped_mapel' => $skippedMapel,
         'total_pd' => $totalPd,
      ]);
    }

    public function generate_nilai(){
      $pembelajaran = Pembelajaran::when(request()->user()?->sekolah_id, function ($query, $sekolahId) {
         $query->where('sekolah_id', $sekolahId);
      })->find(request()->pembelajaran_id);
      if(!$pembelajaran){
         return response()->json([
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Data pembelajaran tidak ditemukan.',
         ], 404);
      }
      if($pembelajaran->mata_pelajaran_id == '800001000'){
         $res = $this->generateSinglePklPembelajaran($pembelajaran);
         if(!$res['generated']){
            return response()->json([
               'color' => 'warning',
               'title' => 'Perhatian!',
               'text' => 'Nilai PKL belum diinput oleh Pembimbing PKL pada menu Praktik Kerja Lapangan.',
               'pd' => [],
               'nilai' => [],
               'desc' => [],
            ]);
         }
         $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Nilai Praktik Kerja Lapangan berhasil digenerate',
            'pd' => $res['pd_pkl'],
            'nilai' => $res['nilai'],
            'desc' => $res['desc'],
         ];
      } else {
         $this->generateSingleSubMapelPembelajaran($pembelajaran);
         $data = [
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Nilai Sub Mapel berhasil digenerate',
         ];
      }
      return response()->json($data);
   }

   public function generate_nilai_sub_mapel_bulk(){
      request()->validate([
         'rombongan_belajar_id' => 'required|string',
      ]);

      $pembelajaranList = Pembelajaran::where('rombongan_belajar_id', request()->rombongan_belajar_id)
         ->where('mata_pelajaran_id', '!=', '800001000')
         ->whereNull('induk_pembelajaran_id')
         ->whereNotNull('kelompok_id')
         ->whereNotNull('no_urut')
         ->whereHas('tema', function($query){
            $query->where('mata_pelajaran_id', '!=', '800001000');
         })
         ->orderBy('no_urut')
         ->get();

      if($pembelajaranList->isEmpty()){
         return response()->json([
            'color' => 'warning',
            'title' => 'Perhatian!',
            'text' => 'Tidak ada mata pelajaran yang memiliki sub-mapel di rombongan belajar ini.',
            'generated_count' => 0,
            'skipped_count' => 0,
            'skipped_mapel' => [],
         ]);
      }

      $generatedCount = 0;
      $skippedMapel = [];

      foreach($pembelajaranList as $item){
         $res = $this->generateSingleSubMapelPembelajaran($item);
         if($res['generated']){
            $generatedCount++;
         } else {
            $skippedMapel[] = $item->nama_mata_pelajaran;
         }
      }

      if($generatedCount === 0){
         return response()->json([
            'color' => 'warning',
            'title' => 'Perhatian!',
            'text' => 'Belum ada nilai akhir pada sub-mapel yang dapat digenerate.',
            'generated_count' => 0,
            'skipped_count' => count($skippedMapel),
            'skipped_mapel' => $skippedMapel,
         ]);
      }

      $text = "Nilai Sub-Mapel berhasil digenerate untuk {$generatedCount} mata pelajaran.";
      $color = 'success';
      $title = 'Berhasil!';
      if(count($skippedMapel) > 0){
         $color = 'warning';
         $title = 'Sebagian Berhasil!';
         $text .= ' Dilewati (' . count($skippedMapel) . ' mapel belum ada nilai sub-mapel): ' . implode(', ', $skippedMapel) . '.';
      }

      return response()->json([
         'color' => $color,
         'title' => $title,
         'text' => $text,
         'generated_count' => $generatedCount,
         'skipped_count' => count($skippedMapel),
         'skipped_mapel' => $skippedMapel,
      ]);
   }

   private function generateSingleSubMapelPembelajaran(Pembelajaran $pembelajaran): array
   {
      $pembelajaranId = $pembelajaran->pembelajaran_id;
      $rombonganBelajarId = $pembelajaran->rombongan_belajar_id;

      $sub_mapel = Pembelajaran::has('all_nilai_akhir_kurmer')
         ->where('induk_pembelajaran_id', $pembelajaranId)
         ->where('mata_pelajaran_id', '!=', '800001000')
         ->get();

      if($sub_mapel->isEmpty()){
         return ['generated' => false];
      }

      $pembelajaran->load([
         'rombongan_belajar' => function($query) use ($pembelajaranId){
            $query->with(['pd' => function($query) use ($pembelajaranId){
               $query->orderBy('nama');
               $query->with([
                  'nilai_akhir' => function($query) use ($pembelajaranId){
                     $query->where('pembelajaran_id', $pembelajaranId);
                     $query->where('kompetensi_id', 99);
                  },
                  'nilai_akhir_induk' => function($query) use ($pembelajaranId){
                     $query->where('pembelajaran_id', $pembelajaranId);
                  },
                  'nilai_akhir_kurmer' => function($query) use ($pembelajaranId){
                     $query->where('pembelajaran_id', $pembelajaranId);
                  },
                  'nilai_akhir_pengetahuan' => function($query) use ($pembelajaranId){
                     $query->where('pembelajaran_id', $pembelajaranId);
                  },
                  'deskripsi_mapel' => function($query) use ($pembelajaranId){
                     $query->where('pembelajaran_id', $pembelajaranId);
                     $query->where('asal', 0);
                  },
               ]);
            }]);
         },
      ]);

      $nilai_akhir_induk = [];
      $deskripsi_pengetahuan_induk = [];
      $deskripsi_keterampilan_induk = [];
      foreach($pembelajaran->rombongan_belajar->pd as $pd){
         if($pd->nilai_akhir){
            $nilai_akhir_induk[$pd->peserta_didik_id] = $pd->nilai_akhir->nilai;
         } elseif($pd->nilai_akhir_induk) {
            $anggotaInduk = AnggotaRombel::where('peserta_didik_id', $pd->peserta_didik_id)
               ->where('rombongan_belajar_id', $rombonganBelajarId)
               ->first();
            if($anggotaInduk){
               NilaiAkhir::updateOrCreate(
                  [
                     'sekolah_id' => $anggotaInduk->sekolah_id,
                     'pembelajaran_id' => $pembelajaranId,
                     'anggota_rombel_id' => $anggotaInduk->anggota_rombel_id,
                     'kompetensi_id' => 99,
                  ],
                  [
                     'nilai' => $pd->nilai_akhir_induk->nilai,
                     'last_sync' => now()->subDays(30),
                  ]
               );
            }
            $nilai_akhir_induk[$pd->peserta_didik_id] = $pd->nilai_akhir_induk->nilai;
         } else {
            $nilai_akhir_induk[$pd->peserta_didik_id] = NULL;
         }

         $deskripsi_pengetahuan_induk[$pd->peserta_didik_id] = NULL;
         $deskripsi_keterampilan_induk[$pd->peserta_didik_id] = NULL;
         if($pd->deskripsi_mapel){
            $anggota = AnggotaRombel::where('peserta_didik_id', $pd->peserta_didik_id)
               ->where('rombongan_belajar_id', $rombonganBelajarId)
               ->first();
            if($anggota){
               $existingAsal1 = DeskripsiMataPelajaran::where('anggota_rombel_id', $anggota->anggota_rombel_id)
                  ->where('pembelajaran_id', $pembelajaranId)
                  ->where('asal', 1)
                  ->first();
               if(!$existingAsal1){
                  $this->save_desk(1, $anggota, [
                     'pengetahuan' => $pd->deskripsi_mapel->deskripsi_pengetahuan,
                     'keterampilan' => $pd->deskripsi_mapel->deskripsi_keterampilan,
                  ], $pembelajaranId);
                  $deskripsi_pengetahuan_induk[$pd->peserta_didik_id] = $pd->deskripsi_mapel->deskripsi_pengetahuan;
                  $deskripsi_keterampilan_induk[$pd->peserta_didik_id] = $pd->deskripsi_mapel->deskripsi_keterampilan;
               } else {
                  $deskripsi_pengetahuan_induk[$pd->peserta_didik_id] = $existingAsal1->deskripsi_pengetahuan;
                  $deskripsi_keterampilan_induk[$pd->peserta_didik_id] = $existingAsal1->deskripsi_keterampilan;
               }
            }
         }
      }

      $nilai_akhir_sub = [];
      foreach($sub_mapel as $sub){
         $data_pd = PesertaDidik::withWhereHas('anggota_rombel', function($query) use ($rombonganBelajarId){
               $query->where('rombongan_belajar_id', $rombonganBelajarId);
            })->with([
               'nilai_akhir_kurmer' => function($query) use ($sub){
                  $query->where('pembelajaran_id', $sub->pembelajaran_id);
               },
               'nilai_akhir_pengetahuan' => function($query) use ($sub){
                  $query->where('pembelajaran_id', $sub->pembelajaran_id);
               },
               'deskripsi_mapel' => function($query) use ($sub){
                  $query->where('pembelajaran_id', $sub->pembelajaran_id);
                  $query->where('asal', 0);
               },
         ])->orderByRaw('LOWER(nama) ASC')->get();
         foreach($data_pd as $pd){
            $nilai_akhir_sub[$pd->peserta_didik_id][] = [
               'pembelajaran_id' => $sub->pembelajaran_id,
               'peserta_didik_id' => $pd->peserta_didik_id,
               'nilai' => ($pd->nilai_akhir_kurmer) ? $pd->nilai_akhir_kurmer->nilai : 0,
               'deskripsi_pengetahuan' => ($pd->deskripsi_mapel) ? $pd->deskripsi_mapel->deskripsi_pengetahuan : NULL,
               'deskripsi_keterampilan' => ($pd->deskripsi_mapel) ? $pd->deskripsi_mapel->deskripsi_keterampilan : NULL,
            ];
         }
      }

      $nilai_sub = [];
      foreach($nilai_akhir_sub as $peserta_didik_id => $nilai_akhir){
         $arr_nilai = Str::of(collect($nilai_akhir)->implode('nilai', ','))->explode(',');
         $merged_nilai = $arr_nilai->merge([$nilai_akhir_induk[$peserta_didik_id] ?? null])
            ->filter(fn($val) => !is_null($val) && $val !== '');

         $filtered_pengetahuan = collect($nilai_akhir)->filter(function ($value) {
            return !is_null($value['deskripsi_pengetahuan']);
         });
         $filtered_keterampilan = collect($nilai_akhir)->filter(function ($value) {
            return !is_null($value['deskripsi_keterampilan']);
         });
         $deskripsi_pengetahuan = NULL;
         if($filtered_pengetahuan->count()){
            $deskripsi_pengetahuan = $filtered_pengetahuan->implode('deskripsi_pengetahuan', '. ');
         }
         $deskripsi_keterampilan = NULL;
         if($filtered_keterampilan->count()){
            $deskripsi_keterampilan = $filtered_keterampilan->implode('deskripsi_keterampilan', '. ');
         }

         $nilai_sub[$peserta_didik_id] = [
            'nilai' => $merged_nilai->count() ? number_format($merged_nilai->avg(), 0) : 0,
            'deskripsi_pengetahuan' => $deskripsi_pengetahuan,
            'deskripsi_keterampilan' => $deskripsi_keterampilan,
         ];
      }

      foreach($nilai_sub as $pd_id => $akhir){
         $anggota = AnggotaRombel::with(['nilai_akhir_mapel' => function($query) use ($pembelajaranId){
            $query->where('pembelajaran_id', $pembelajaranId);
         }])->where('peserta_didik_id', $pd_id)->where('rombongan_belajar_id', $rombonganBelajarId)->first();
         if($anggota){
            if($akhir['deskripsi_pengetahuan'] || $akhir['deskripsi_keterampilan']){
               $deskripsi_pengetahuan = $deskripsi_pengetahuan_induk[$pd_id] ?? NULL;
               if($deskripsi_pengetahuan){
                  if($akhir['deskripsi_pengetahuan']){
                     $deskripsi_pengetahuan = $deskripsi_pengetahuan.'. '.$akhir['deskripsi_pengetahuan'];
                  }
               } else {
                  $deskripsi_pengetahuan = $akhir['deskripsi_pengetahuan'];
               }
               $deskripsi_keterampilan = $deskripsi_keterampilan_induk[$pd_id] ?? NULL;
               if($deskripsi_keterampilan){
                  if($akhir['deskripsi_keterampilan']){
                     $deskripsi_keterampilan = $deskripsi_keterampilan.'. '.$akhir['deskripsi_keterampilan'];
                  }
               } else {
                  $deskripsi_keterampilan = $akhir['deskripsi_keterampilan'];
               }
               $this->save_desk(0, $anggota, [
                  'pengetahuan' => $deskripsi_pengetahuan,
                  'keterampilan' => $deskripsi_keterampilan,
               ], $pembelajaranId);
            }
            NilaiAkhir::updateOrCreate(
               [
                  'sekolah_id' => $anggota->sekolah_id,
                  'pembelajaran_id' => $pembelajaranId,
                  'anggota_rombel_id' => $anggota->anggota_rombel_id,
                  'kompetensi_id' => 4,
               ],
               [
                  'nilai' => number_format($akhir['nilai'], 0),
                  'last_sync' => now()->subDays(30),
               ]
            );
         }
      }

      return ['generated' => true];
   }

   private function save_desk($asal, $anggota, $deskripsi, $pembelajaranId = null){
      DeskripsiMataPelajaran::updateOrCreate(
         [
            'sekolah_id' => $anggota->sekolah_id,
            'anggota_rombel_id' => $anggota->anggota_rombel_id,
            'pembelajaran_id' => $pembelajaranId ?? request()->pembelajaran_id,
            'asal' => $asal,
         ],
         [
            'deskripsi_pengetahuan' => $deskripsi['pengetahuan'],
            'deskripsi_keterampilan' => $deskripsi['keterampilan'],
            'last_sync' => now()->subDays(30),
         ]
      );
   }
}
