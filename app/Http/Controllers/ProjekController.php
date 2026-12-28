<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\RencanaBudayaKerja;
use App\Models\AspekBudayaKerja;
use App\Models\NilaiBudayaKerja;
use App\Models\CatatanBudayaKerja;

class ProjekController extends Controller
{
    private function authorizeProjek()
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? \App\Models\Semester::find($semesterId) : \App\Models\Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole(['admin', 'waka', 'guru-p5', 'guru', 'wali'], $semester->nama)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak memiliki hak akses P5/Projek.',
            ], 403);
        }
        request()->merge(['sekolah_id' => (string) $user->sekolah_id]);

        return null;
    }
    public function index(){
        if ($denied = $this->authorizeProjek()) {
            return $denied;
        }
        $sekolahId = (string) request()->user()->sekolah_id;
        $sortBy = in_array(request()->sortby, ['nama_penilaian', 'no_urut', 'created_at', 'updated_at'], true) ? request()->sortby : 'created_at';
        $sortDir = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = RencanaBudayaKerja::withWhereHas('pembelajaran', function($query) use ($sekolahId){
            $query->with(['rombongan_belajar' => function($query){
                $query->select('rombongan_belajar_id', 'nama');
            }]);
            $query->where('sekolah_id', $sekolahId);
			$query->where('semester_id', request()->semester_id);
            $query->whereHas('induk', function($query){
                $query->where('guru_id', request()->guru_id);
                $query->orWhere('guru_pengajar_id', request()->guru_id);
            });
        })
        ->withCount('aspek_budaya_kerja')
        ->orderBy($sortBy, $sortDir)
        ->when(request()->q, function($query) use ($sekolahId) {
            $needle = '%' . mb_strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle, $sekolahId){
                $search->whereRaw('LOWER(nama_penilaian) LIKE ?', [$needle]);
                $search->orWhereHas('pembelajaran', function($query) use ($needle, $sekolahId){
                    $query->whereNotNull('kelompok_id');
                    $query->whereNotNull('no_urut');
                    $query->where('sekolah_id', $sekolahId);
                    $query->whereRaw('LOWER(nama_mata_pelajaran) LIKE ?', [$needle]);
                });
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);
    }
    public function save(){
        if ($denied = $this->authorizeProjek()) {
            return $denied;
        }
        $insert = 0;
        $text = 'Unknow';
        if(request()->data == 'rencana'){
            request()->validate(
                [
                    'nama_projek' => 'required',
                    'deskripsi' => 'required',
                    'no_urut' => 'required|integer',
                ],
                [
                    'nama_projek.required' => 'Nama Projek tidak boleh kosong!!',
                    'deskripsi.required' => 'Deskripsi Projek tidak boleh kosong!!',
                    'no_urut.required' => 'Nomor Urut Projek tidak boleh kosong!!',
                    'no_urut.integer' => 'Nomor Urut Projek harus berupa angka!!',
                ]
            );
            $text = 'Rencana Penilaian P5';
            $rencana = RencanaBudayaKerja::create([
                'sekolah_id' => request()->sekolah_id,
                'rombongan_belajar_id' => request()->rombongan_belajar_id,
                'pembelajaran_id' => request()->pembelajaran_id,
                'nama' => request()->nama_projek,
                'deskripsi' => request()->deskripsi,
                'no_urut' => request()->no_urut,
                'last_sync' => now(),
            ]);
            foreach(request()->sub_elemen as $sub_elemen){
                $insert++;
                $segments = Str::of($sub_elemen)->split('/[\s#]+/');
                AspekBudayaKerja::create([
                    'sekolah_id' => request()->sekolah_id,
                    'rencana_budaya_kerja_id' => $rencana->rencana_budaya_kerja_id,
                    'budaya_kerja_id' => $segments->first(),
                    'elemen_id' => $segments->last(),
                    'last_sync' => now(),
                ]);
            }
        }
        if(request()->data == 'update-rencana'){
            $text = 'Rencana Penilaian P5';
            $insert = RencanaBudayaKerja::where('rencana_budaya_kerja_id', request()->rencana_budaya_kerja_id)->update([
                'nama' => request()->nama_projek,
                'deskripsi' => request()->deskripsi,
                'no_urut' => request()->no_urut,
            ]);
        }
        if(request()->data == 'nilai'){
            $text = 'Nilai Projek';
            foreach(request()->deskripsi as $uuid => $catatan_budaya_kerja){
                $segments = Str::of($uuid)->split('/[\s#]+/');
                if($catatan_budaya_kerja){
                    CatatanBudayaKerja::updateOrCreate(
                        [
                            'sekolah_id' => request()->sekolah_id,
                            'rencana_budaya_kerja_id' => $segments->first(),
                            'anggota_rombel_id' => $segments->last(),
                        ],
                        [
                            'catatan' => $catatan_budaya_kerja,
                            'last_sync' => now()
                        ]
                    );
                } else {
                    CatatanBudayaKerja::where('rencana_budaya_kerja_id', $segments->first())->where('anggota_rombel_id', $segments->last())->delete();
                }
            }
            foreach(request()->nilai as $uuid => $nilai_p5){
                $insert++;
                $segments = Str::of($uuid)->split('/[\s#]+/');
                $segment_nilai = Str::of($nilai_p5)->split('/[\s#]+/');
                NilaiBudayaKerja::updateOrCreate(
                    [
                        'sekolah_id' => request()->sekolah_id,
                        'anggota_rombel_id' => $segments->first(),
                        'aspek_budaya_kerja_id' => $segments->last(),
                        'elemen_id' => $segment_nilai->last(),
                    ],
                    [
                        'opsi_id' => $segment_nilai->first(),
                        'last_sync' => now(),
                    ]
                );
            }
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text.' berhasil disimpan',
                'request' => request()->all(),
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text.' gagal disimpan. Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }
    public function show(){
        if ($denied = $this->authorizeProjek()) {
            return $denied;
        }
        $data = RencanaBudayaKerja::where('sekolah_id', request()->user()->sekolah_id)
            ->with(['pembelajaran.rombongan_belajar', 'aspek_budaya_kerja'])
            ->find(request()->rencana_budaya_kerja_id);
        if (!$data) {
            return response()->json(['message' => 'Rencana projek tidak ditemukan pada sekolah ini.'], 404);
        }
        return response()->json($data);
    }
    public function hapus(){
        if ($denied = $this->authorizeProjek()) {
            return $denied;
        }
        $deleted = FALSE;
        $text = 'Unknow';
        if(request()->data == 'rencana'){
            $text = 'Rencana Penilaian P5';
            $find = RencanaBudayaKerja::where('sekolah_id', request()->user()->sekolah_id)->find(request()->rencana_budaya_kerja_id);
            if (!$find) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => $text.' tidak ditemukan pada sekolah ini.',
                ], 404);
            }
            $deleted = $find->delete();
        }
        if($deleted){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text.' berhasil di hapus',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text.' gagal di hapus. Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }
}
