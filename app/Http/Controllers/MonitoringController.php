<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\Pembelajaran;
use App\Models\AnggotaRombel;
use App\Models\RombonganBelajar;
use App\Models\RencanaUkk;
use App\Models\PraktikKerjaLapangan;
use App\Models\PesertaDidik;
use App\Services\LegerAkhirService;
use App\Services\LegerService;

class MonitoringController extends Controller
{
    private function authorizeMonitoring()
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? \App\Models\Semester::find($semesterId) : \App\Models\Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole(['admin', 'waka', 'tu', 'wali', 'pilihan'], $semester->nama)) {
            return response()->json(['message' => 'Anda tidak memiliki hak akses monitoring.'], 403);
        }
        request()->merge(['sekolah_id' => (string) $user->sekolah_id]);
        return null;
    }
    public function index(){
        if ($denied = $this->authorizeMonitoring()) {
            return $denied;
        }
        $aksi = str_replace('-', '_', (string) request()->data);
        $data = match ($aksi) {
            'nilai_akademik' => $this->nilai_akademik(),
            'nilai_projek' => $this->nilai_projek(),
            'nilai_ekskul' => $this->nilai_ekskul(),
            'nilai_ukk' => $this->nilai_ukk(),
            'nilai_pkl' => $this->nilai_pkl(),
            default => null,
        };
        if ($data === null) {
            return response()->json(['message' => 'Jenis monitoring tidak valid.'], 422);
        }
        return response()->json($data);
    }
    private function getRombel(){
        return RombonganBelajar::where(function($query){
            $query->whereIn('jenis_rombel', [1, 16]);
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('semester_id', request()->semester_id);
        })->orderBy('tingkat')->orderBy('nama')->get();
    }
    private function anggota_dinilai($pembelajaran_id, $rombongan_belajar_id){
        $data = AnggotaRombel::whereHas('nilai_akhir', function($query) use ($pembelajaran_id, $rombongan_belajar_id){
            $query->where('rombongan_belajar_id', $rombongan_belajar_id);
            $query->where('pembelajaran_id', $pembelajaran_id);
        })->count();
        return $data;
    }
    private function nilai_akademik(){
        $collection = Pembelajaran::where(function($query){
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })
        ->with(['rombongan_belajar'])
        ->withCount([
                'anggota_rombel',
        ])
        ->when(request()->rombongan_belajar_id, function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })
        ->when(request()->q, function($query) {
            $query->where('nama_mata_pelajaran', 'ILIKE', '%' . request()->q . '%');
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            $query->orWhereHas('rombongan_belajar', function($query){
                $query->whereIn('jenis_rombel', [1, 16]);
                $query->where('semester_id', request()->semester_id);
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            });
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            //$query->whereNull('induk_pembelajaran_id');
            $query->orWhereHas('guru', function($query){
                $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            });
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            //$query->whereNull('induk_pembelajaran_id');
            $query->orWhereHas('pengajar', function($query){
                $query->where('nama', 'ILIKE', '%' . request()->q . '%');
            });
            $query->whereNotNull('kelompok_id');
            $query->whereNotNull('no_urut');
            //$query->whereNull('induk_pembelajaran_id');
        })
        ->paginate(request()->per_page);
        $result = [];
        foreach($collection->sortBy('rombongan_belajar.tingkat')->sortBy('rombongan_belajar.nama') as $item){
            $result[] = [
                'pembelajaran_id' => $item->pembelajaran_id,
                'induk_pembelajaran_id' => $item->induk_pembelajaran_id,
                'rombel' => $item->rombongan_belajar->nama,
                'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
                'guru' => $item->guru_pengajar_id ? $item->pengajar->nama_lengkap : $item->guru->nama_lengkap,
                'pd_count' => $item->anggota_rombel_count,
                'pd_dinilai' => $this->anggota_dinilai($item->pembelajaran_id, $item->rombongan_belajar_id),
                'kkm' => $item->kkm,
                'kelompok_id' => $item->kelompok_id,
                'semester_id' => $item->semester_id,
                'rombongan_belajar_id' => $item->rombongan_belajar_id,
            ];
        }
        $data = [
            'current_page' => request()->page,
            'from' => $collection->firstItem(),
            'data' => $result,
            'per_page' => request()->per_page,
            'to' => $collection->firstItem() + $collection->count() - 1,
            'total' => $collection->total(),
            'rombel' => $this->getRombel(),
        ];
        return $data;
    }
    private function nilai_projek(){
        $data = RombonganBelajar::where(function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })
        ->withWhereHas('projek', function($query){
            $query->with([
                'guru' => function($query){
                    $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
                },
                'rencana_projek_count' => function($query){
                    $query->withCount(['aspek_budaya_kerja']);
                },
            ]);
            $query->withCount([
                'tema',
            ]);
        })
        ->orderBy(in_array(request()->sortby, ['nama', 'tingkat', 'created_at', 'updated_at'], true) ? request()->sortby : 'nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->orderBy('nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query){
            $query->where('nama', 'ILIKE', '%' . request()->q . '%');
        })->paginate(request()->per_page);
        return $data;
    }
    private function nilai_ekskul(){
      $data = RombonganBelajar::where(function($query){
         $query->where('semester_id', request()->semester_id);
         $query->where('sekolah_id', request()->sekolah_id);
      })
      ->with(['wali_kelas' => function($query){
         $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
      }])
      ->withWhereHas('kelas_ekskul')
      ->withCount([
         'anggota_rombel',
         'anggota_rombel as dinilai' => function($query){
            $query->has('nilai_ekstrakurikuler');
         }
      ])
      ->orderBy(in_array(request()->sortby, ['nama', 'tingkat', 'created_at', 'updated_at'], true) ? request()->sortby : 'nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
      ->orderBy('nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
      ->when(request()->q, function($query){
         $query->where('nama', 'ILIKE', '%' . request()->q . '%');
      })->paginate(request()->per_page);
      return $data;
    }
    private function nilai_ukk(){
        $data = RencanaUkk::where(function($query){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('semester_id', request()->semester_id);
        })->withWhereHas('paket_ukk', function($query){
            $query->with(['jurusan' => function($query){
                $query->select('jurusan_id', 'nama_jurusan');
            }]);
        })->with([
                'guru_internal' => function($query){
                    $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
                },
                'guru_eksternal' => function($query){
                    $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
                },
        ])->withCount('pd')
        ->orderBy(in_array(request()->sortby, ['tanggal_sertifikat', 'created_at', 'updated_at'], true) ? request()->sortby : 'created_at', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query) {
                $query->whereHas('paket_ukk', function($query){
                $query->where('nama_paket_id', 'ILIKE', '%' . request()->q . '%');
                $query->orWhere('nama_paket_en', 'ILIKE', '%' . request()->q . '%');
                });
        })->paginate(request()->per_page);
        return $data;
    }
    private function nilai_pkl(){
        $data = PraktikKerjaLapangan::where(function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
        })->with([
            'rombongan_belajar',
            'akt_pd.dudi'
        ])->withCount('pd_pkl')->orderBy(in_array(request()->sortby, ['tanggal_mulai', 'tanggal_selesai', 'created_at', 'updated_at'], true) ? request()->sortby : 'created_at', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query){
            $needle = '%' . mb_strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle){
                $search->whereHas('rombongan_belajar', function($q) use ($needle){
                    $q->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                })->orWhereHas('akt_pd', function($q) use ($needle){
                    $q->whereRaw('LOWER(judul_akt_pd) LIKE ?', [$needle]);
                });
            });
        })->paginate(request()->per_page);
        return $data;
    }
    public function get_data(){
        if ($denied = $this->authorizeMonitoring()) {
            return $denied;
        }
        $aksi = str_replace('-', '_', (string) request()->data);
        $data = match ($aksi) {
            'semua_rombel' => $this->get_semua_rombel(),
            'jurusan_sp' => $this->get_jurusan_sp(),
            'siswa_by_rombels' => $this->get_siswa_by_rombels(),
            'rombel' => $this->get_rombel(),
            'siswa' => $this->get_siswa(),
            'legger' => $this->get_legger(),
            'legger_akhir' => $this->get_legger_akhir(),
            default => null,
        };
        if ($data === null) {
            return response()->json(['message' => 'Jenis data monitoring tidak valid.'], 422);
        }
        return response()->json($data);
    }
    private function get_semua_rombel(){
        $data = RombonganBelajar::where(function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('jenis_rombel', 1);
        })->orderBy('nama')->get();
        return $data;
    }
    private function get_jurusan_sp(){
        $data = \App\Models\JurusanSp::where('sekolah_id', request()->sekolah_id)->orderBy('nama_jurusan_sp')->get();
        return $data;
    }
    private function get_siswa_by_rombels(){
        $rombels = request()->rombongan_belajar_ids;
        if(empty($rombels)){
            return ['data_siswa' => []];
        }
        $data = PesertaDidik::withWhereHas('anggota_rombel', function($query) use ($rombels){
            $query->whereIn('rombongan_belajar_id', $rombels);
        })->orderByRaw('LOWER(nama) ASC')->get();
        return [
            'data_siswa' => $data,
        ];
    }
    private function get_rombel(){
        $data = RombonganBelajar::where(function($query){
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('jenis_rombel', 1);
        })
        // Tanpa tingkat (halaman Admin "Cetak Rapor Kelas") = semua rombel reguler.
        ->when(request()->tingkat, fn($query) => $query->where('tingkat', request()->tingkat))
        ->orderBy('tingkat')->orderBy('nama')->get();
        return $data;
    }
    private function get_siswa(){
        $data = PesertaDidik::withWhereHas('anggota_rombel', function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })->orderByRaw('LOWER(nama) ASC')->get();
        //if(request()->aksi == 'cetak-rapor'){
        $rombel = RombonganBelajar::find(request()->rombongan_belajar_id);
        $merdeka = Str::of($rombel->kurikulum->nama_kurikulum)->contains('Merdeka');
        //}
        return [
            'data_siswa' => $data,
            'merdeka' => $merdeka,
            'rapor_pts' => config('erapor.rapor_pts'),
            'is_ppa' => ($rombel) ? is_ppa($rombel->semester_id) : false,
            'is_new_ppa' => ($rombel) ? is_new_ppa($rombel->semester_id) : false,
        ];
    }
    private function get_legger(){
        return app(LegerService::class)->getLeggerSemester(
            RombonganBelajar::find(request()->rombongan_belajar_id),
            (string) request()->sekolah_id,
            (string) request()->semester_id,
            false
        );
    }
    private function get_legger_akhir(){
        return app(LegerAkhirService::class)->getLeggerAkhir(
            request()->rombongan_belajar_id,
            request()->sekolah_id,
            request()->semester_id
        );
    }
}
