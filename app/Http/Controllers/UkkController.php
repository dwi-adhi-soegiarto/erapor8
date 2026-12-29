<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use App\Models\RencanaUkk;
use App\Models\NilaiUkk;
use App\Models\PesertaDidik;

class UkkController extends Controller
{
    private function authorizeUkk(array $roles = ['admin', 'waka', 'kaprog', 'internal', 'asesor', 'tu', 'guru'])
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? \App\Models\Semester::find($semesterId) : \App\Models\Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole($roles, $semester->nama)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak memiliki hak akses UKK.',
            ], 403);
        }
        request()->merge(['sekolah_id' => (string) $user->sekolah_id]);
        return null;
    }

    private function isPrivilegedUkkUser(): bool
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? \App\Models\Semester::find($semesterId) : \App\Models\Semester::where('periode_aktif', 1)->first();
        return $user && $semester && $user->hasRole(['admin', 'waka', 'kaprog', 'asesor'], $semester->nama);
    }

    private function authorizeRencanaUkk($rencanaUkkId)
    {
        $user = request()->user();
        $sekolahId = (string) $user->sekolah_id;
        $rencana = RencanaUkk::where('sekolah_id', $sekolahId)
            ->where('rencana_ukk_id', $rencanaUkkId)
            ->first();
        if (!$rencana) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Perencanaan Penilaian UKK tidak ditemukan pada sekolah ini.',
            ], 404)];
        }
        if (!$this->isPrivilegedUkkUser() && (string) $rencana->internal !== (string) $user->guru_id) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda bukan penguji internal pada rencana UKK ini.',
            ], 403)];
        }
        return [$rencana, null];
    }

    public function index(){
        if ($denied = $this->authorizeUkk()) {
            return $denied;
        }
        if(request()->isMethod('POST')){
            $user = request()->user();
            $sekolahId = (string) $user->sekolah_id;
            $guruId = $this->isPrivilegedUkkUser() ? (request()->guru_id ?: $user->guru_id) : $user->guru_id;
            $data = [];
            if(request()->data == 'rencana'){
                $rencana_ukk = [];
                $get = RencanaUkk::where(function($query) use ($sekolahId, $guruId){
                    $query->where('sekolah_id', $sekolahId);
                    $query->where('semester_id', request()->semester_id);
                    $query->where('internal', $guruId);
                })->withWhereHas('paket_ukk')->get();
                foreach($get as $val){
                    $rencana_ukk[] = [
                        'rencana_ukk_id' => $val->rencana_ukk_id,
                        'nama' => $val->paket_ukk->nama_paket_id,
                    ];
                }
                $siswa = [];
                if (request()->rencana_ukk_id) {
                    [$rencana, $err] = $this->authorizeRencanaUkk(request()->rencana_ukk_id);
                    if ($err) {
                        return $err;
                    }
                    $siswa = PesertaDidik::where('sekolah_id', $sekolahId)
                        ->withWhereHas('nilai_ukk', function($query) use ($rencana, $sekolahId){
                            $query->where('sekolah_id', $sekolahId)
                                ->where('rencana_ukk_id', $rencana->rencana_ukk_id);
                        })->orderByRaw('LOWER(nama) ASC')->get();
                }
                $data = [
                    'rencana_ukk' => $rencana_ukk,
                    'data_siswa' => $siswa,
                ];
            }
            if(request()->data == 'siswa'){
                [$rencana, $err] = $this->authorizeRencanaUkk(request()->rencana_ukk_id);
                if ($err) {
                    return $err;
                }
                $data = [
                    'data_siswa' => PesertaDidik::where('sekolah_id', $sekolahId)
                        ->withWhereHas('nilai_ukk', function($query) use ($rencana, $sekolahId){
                            $query->where('sekolah_id', $sekolahId)
                                ->where('rencana_ukk_id', $rencana->rencana_ukk_id);
                        })->orderByRaw('LOWER(nama) ASC')->get(),
                ];
            }
            return response()->json($data);
        } else {
            $data = RencanaUkk::withWhereHas('paket_ukk')->where(function($query){
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('semester_id', request()->semester_id);
            })->with([
                'guru_internal' => function($query){
                    $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo', 'email');
                },
                'guru_eksternal' => function($query){
                    $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo', 'email');
                },
            ])->withCount('pd')
            ->orderBy(in_array(request()->sortby, ['tanggal_sertifikat', 'created_at', 'updated_at'], true) ? request()->sortby : 'created_at', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
            ->when(request()->q, function($query) {
                $needle = '%' . mb_strtolower((string) request()->q) . '%';
                $query->whereHas('paket_ukk', function($query) use ($needle){
                    $query->whereRaw('LOWER(nama_paket_id) LIKE ?', [$needle]);
                    $query->orWhereRaw('LOWER(nama_paket_en) LIKE ?', [$needle]);
                });
            })->paginate(request()->per_page);
            return response()->json(['status' => 'success', 'data' => $data]);
        }
    }
    public function save(){
        if(request()->data == 'rencana'){
            if ($denied = $this->authorizeUkk(['admin', 'waka', 'kaprog', 'asesor'])) {
                return $denied;
            }
        } else {
            if ($denied = $this->authorizeUkk(['admin', 'waka', 'kaprog', 'internal', 'asesor'])) {
                return $denied;
            }
        }
        $sekolahId = (string) request()->user()->sekolah_id;
        $insert = 0;
        $text = 'Unknow';
        if(request()->data == 'rencana'){
            $text = 'Perencanaan Penilaian UKK';
            request()->validate(
                [
                    'tingkat' => 'required',
                    'rombongan_belajar_id' => 'required',
                    'penguji_internal' => 'required',
                    'penguji_eksternal' => 'required',
                    'paket_ukk_id' => 'required',
                    'tanggal' => 'required',
                    'selected' => 'required|array|min:1',
                ],
                [
                    'tingkat.required' => 'Tingkat Kelas tidak boleh kosong!',
                    'rombongan_belajar_id.required' => 'Rombongan Belajar tidak boleh kosong!',
                    'penguji_internal.required' => 'Penguji Internal tidak boleh kosong!',
                    'penguji_eksternal.required' => 'Penguji Eksternal tidak boleh kosong!',
                    'paket_ukk_id.required' => 'Paket Kompetensi Kelas tidak boleh kosong!',
                    'tanggal.required' => 'Tanggal Sertifikat tidak boleh kosong!',
                    'selected.required' => 'Peserta didik tidak boleh kosong!',
                ]
            );
            $paketOk = \App\Models\PaketUkk::where('paket_ukk_id', request()->paket_ukk_id)
                ->where(function ($q) use ($sekolahId) {
                    $q->where('sekolah_id', $sekolahId)->orWhereNull('sekolah_id');
                })->exists();
            if (!$paketOk) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Paket UKK tidak valid untuk sekolah ini.',
                ], 404);
            }
            $rencana_ukk = RencanaUkk::create(
                [
                    'semester_id' => request()->semester_id,
                    'paket_ukk_id' => request()->paket_ukk_id,
                    'sekolah_id' => $sekolahId,
                    'internal' => request()->penguji_internal,
                    'eksternal' => request()->penguji_eksternal,
                    'tanggal_sertifikat' => request()->tanggal,
                    'last_sync' => now(), 
                ],
            );
            $deleted = [];
            $insert = 0;
            foreach(request()->selected as $uuid){
                $segments = Str::of((string) $uuid)->split('/[\s#]+/');
                $peserta_didik_id = $segments->first();
                $anggota_rombel_id = $segments->last();
                if(!$anggota_rombel_id || !$peserta_didik_id){
                    continue;
                }
                $validAnggota = \App\Models\AnggotaRombel::where('anggota_rombel_id', $anggota_rombel_id)
                    ->where('peserta_didik_id', $peserta_didik_id)
                    ->where('sekolah_id', $sekolahId)
                    ->exists();
                if(!$validAnggota){
                    continue;
                }
                $insert++;
                $deleted[] = $anggota_rombel_id;
                NilaiUkk::firstOrCreate(
                    [
                        'rencana_ukk_id'		=> $rencana_ukk->rencana_ukk_id,
                        'anggota_rombel_id'		=> $anggota_rombel_id,
                        'peserta_didik_id'		=> $peserta_didik_id,
                    ],
                    [
                        'sekolah_id' 			=> $sekolahId,
                        'nilai'					=> 0,
                        'last_sync' 			=> now(), 
                    ]
                );
            }
            if(array_filter($deleted)){
                NilaiUkk::where('sekolah_id', $sekolahId)
                    ->where('rencana_ukk_id', $rencana_ukk->rencana_ukk_id)
                    ->whereNotIn('anggota_rombel_id', array_filter($deleted))
                    ->delete();
            }
        }
        if(request()->data == 'nilai'){
            $text = 'Nilai UKK';
            request()->validate([
                'rencana_ukk_id' => 'required',
                'nilai' => 'required|array',
                'nilai.*' => 'nullable|numeric|min:0|max:100',
            ]);
            [$rencana, $err] = $this->authorizeRencanaUkk(request()->rencana_ukk_id);
            if ($err) {
                return $err;
            }
            foreach(request()->nilai as $uuid => $nilai_ukk){
                $segments = Str::of((string) $uuid)->split('/[\s#]+/');
                $peserta_didik_id = $segments->first();
                $anggota_rombel_id = $segments->last();
                if(!$anggota_rombel_id || !$peserta_didik_id){
                    continue;
                }
                $validAnggota = \App\Models\AnggotaRombel::where('anggota_rombel_id', $anggota_rombel_id)
                    ->where('peserta_didik_id', $peserta_didik_id)
                    ->where('sekolah_id', $sekolahId)
                    ->exists();
                if(!$validAnggota){
                    continue;
                }
                $insert++;
                NilaiUkk::updateOrCreate(
                    [
                        'sekolah_id' => $sekolahId,
                        'rencana_ukk_id' => $rencana->rencana_ukk_id,
                        'anggota_rombel_id' => $anggota_rombel_id,
                        'peserta_didik_id' => $peserta_didik_id,
                    ],
                    [
                        'nilai' => $nilai_ukk,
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
    public function hapus(){
        if ($denied = $this->authorizeUkk(['admin', 'waka', 'kaprog', 'asesor'])) {
            return $denied;
        }
        $insert = 0;
        $text = 'Unknow';
        if(request()->data == 'rencana'){
            $text = 'Perencanaan Penilaian UKK';
            [$rencana, $err] = $this->authorizeRencanaUkk(request()->rencana_ukk_id);
            if ($err) {
                return $err;
            }
            $insert = $rencana->delete();
        }
        if($insert){
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => $text.' berhasil dihapus',
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => $text.' gagal dihapus. Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }
    public function show(){
        if ($denied = $this->authorizeUkk()) {
            return $denied;
        }
        $sekolahId = (string) request()->user()->sekolah_id;
        [$rencana, $err] = $this->authorizeRencanaUkk(request()->rencana_ukk_id);
        if ($err) {
            return $err;
        }
        $data = [
            'rencana' => RencanaUkk::where('sekolah_id', $sekolahId)->with(['paket_ukk', 'guru_internal' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo', 'email');
            }, 'guru_eksternal' => function($query){
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo', 'email');
            }])->find($rencana->rencana_ukk_id),
            'data_siswa' => PesertaDidik::where('sekolah_id', $sekolahId)
                ->withWhereHas('nilai_ukk', function($query) use ($rencana, $sekolahId){
                    $query->where('sekolah_id', $sekolahId)
                        ->where('rencana_ukk_id', $rencana->rencana_ukk_id);
                })->orderByRaw('LOWER(nama) ASC')->get(),
        ];
        return response()->json($data);
    }
}
