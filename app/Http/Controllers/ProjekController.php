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
    private function isPrivilegedProjekUser(): bool
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? \App\Models\Semester::find($semesterId) : \App\Models\Semester::where('periode_aktif', 1)->first();
        return $user && $semester && $user->hasRole(['admin', 'waka'], $semester->nama);
    }

    private function authorizeRencanaProjek($rencanaId)
    {
        $user = request()->user();
        $sekolahId = (string) $user->sekolah_id;
        $rencana = RencanaBudayaKerja::where('sekolah_id', $sekolahId)
            ->with(['pembelajaran.induk'])
            ->find($rencanaId);
        if (!$rencana) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rencana projek tidak ditemukan pada sekolah ini.',
            ], 404)];
        }
        if (!$this->isPrivilegedProjekUser()) {
            $induk = $rencana->pembelajaran?->induk;
            $pb = $rencana->pembelajaran;
            $guruId = (string) $user->guru_id;
            $owns = $guruId !== '' && (
                (string) ($induk?->guru_id ?? '') === $guruId
                || (string) ($induk?->guru_pengajar_id ?? '') === $guruId
                || (string) ($pb?->guru_id ?? '') === $guruId
                || (string) ($pb?->guru_pengajar_id ?? '') === $guruId
            );
            if (!$owns) {
                return [null, response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anda tidak memiliki hak akses pada rencana projek ini.',
                ], 403)];
            }
        }
        return [$rencana, null];
    }

    public function index(){
        if ($denied = $this->authorizeProjek()) {
            return $denied;
        }
        $user = request()->user();
        $sekolahId = (string) $user->sekolah_id;
        $guruId = $this->isPrivilegedProjekUser() ? (request()->guru_id ?: $user->guru_id) : $user->guru_id;
        $sortBy = in_array(request()->sortby, ['nama_penilaian', 'no_urut', 'created_at', 'updated_at'], true) ? request()->sortby : 'created_at';
        $sortDir = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = RencanaBudayaKerja::withWhereHas('pembelajaran', function($query) use ($sekolahId, $guruId){
            $query->with(['rombongan_belajar' => function($query){
                $query->select('rombongan_belajar_id', 'nama');
            }]);
            $query->where('sekolah_id', $sekolahId);
			$query->where('semester_id', request()->semester_id);
            $query->whereHas('induk', function($query) use ($guruId){
                $query->where('guru_id', $guruId);
                $query->orWhere('guru_pengajar_id', $guruId);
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
        $user = request()->user();
        $sekolahId = (string) $user->sekolah_id;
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
            $pb = \App\Models\Pembelajaran::where('sekolah_id', $sekolahId)
                ->with('induk')
                ->find(request()->pembelajaran_id);
            if (!$pb) {
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Pembelajaran tidak ditemukan pada sekolah ini.',
                ], 404);
            }
            if (!$this->isPrivilegedProjekUser()) {
                $guruId = (string) $user->guru_id;
                $induk = $pb->induk;
                $owns = $guruId !== '' && (
                    (string) ($induk?->guru_id ?? '') === $guruId
                    || (string) ($induk?->guru_pengajar_id ?? '') === $guruId
                    || (string) ($pb->guru_id ?? '') === $guruId
                    || (string) ($pb->guru_pengajar_id ?? '') === $guruId
                );
                if (!$owns) {
                    return response()->json([
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Anda tidak memiliki hak akses pada pembelajaran ini.',
                    ], 403);
                }
            }
            $text = 'Rencana Penilaian P5';
            $rencana = RencanaBudayaKerja::create([
                'sekolah_id' => $sekolahId,
                'rombongan_belajar_id' => $pb->rombongan_belajar_id,
                'pembelajaran_id' => $pb->pembelajaran_id,
                'nama' => request()->nama_projek,
                'deskripsi' => request()->deskripsi,
                'no_urut' => request()->no_urut,
                'last_sync' => now(),
            ]);
            foreach((array) request()->sub_elemen as $sub_elemen){
                $insert++;
                $segments = Str::of((string) $sub_elemen)->split('/[\s#]+/');
                AspekBudayaKerja::create([
                    'sekolah_id' => $sekolahId,
                    'rencana_budaya_kerja_id' => $rencana->rencana_budaya_kerja_id,
                    'budaya_kerja_id' => $segments->first(),
                    'elemen_id' => $segments->last(),
                    'last_sync' => now(),
                ]);
            }
        }
        if(request()->data == 'update-rencana'){
            $text = 'Rencana Penilaian P5';
            [$rencana, $err] = $this->authorizeRencanaProjek(request()->rencana_budaya_kerja_id);
            if ($err) {
                return $err;
            }
            $insert = RencanaBudayaKerja::where('sekolah_id', $sekolahId)
                ->where('rencana_budaya_kerja_id', $rencana->rencana_budaya_kerja_id)
                ->update([
                    'nama' => request()->nama_projek,
                    'deskripsi' => request()->deskripsi,
                    'no_urut' => request()->no_urut,
                ]);
        }
        if(request()->data == 'nilai'){
            $text = 'Nilai Projek';
            foreach((array) request()->deskripsi as $uuid => $catatan_budaya_kerja){
                $segments = Str::of((string) $uuid)->split('/[\s#]+/');
                $rencanaId = $segments->first();
                $anggotaRombelId = $segments->last();
                [$rencana, $err] = $this->authorizeRencanaProjek($rencanaId);
                if ($err) {
                    return $err;
                }
                $validAnggota = \App\Models\AnggotaRombel::where('sekolah_id', $sekolahId)
                    ->where('anggota_rombel_id', $anggotaRombelId)
                    ->exists();
                if (!$validAnggota) {
                    return response()->json([
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Anggota rombel tidak ditemukan pada sekolah ini.',
                    ], 404);
                }
                if($catatan_budaya_kerja){
                    CatatanBudayaKerja::updateOrCreate(
                        [
                            'sekolah_id' => $sekolahId,
                            'rencana_budaya_kerja_id' => $rencana->rencana_budaya_kerja_id,
                            'anggota_rombel_id' => $anggotaRombelId,
                        ],
                        [
                            'catatan' => $catatan_budaya_kerja,
                            'last_sync' => now()
                        ]
                    );
                } else {
                    CatatanBudayaKerja::where('sekolah_id', $sekolahId)
                        ->where('rencana_budaya_kerja_id', $rencana->rencana_budaya_kerja_id)
                        ->where('anggota_rombel_id', $anggotaRombelId)
                        ->delete();
                }
            }
            foreach((array) request()->nilai as $uuid => $nilai_p5){
                $segments = Str::of((string) $uuid)->split('/[\s#]+/');
                $anggotaRombelId = $segments->first();
                $aspekId = $segments->last();
                $aspek = AspekBudayaKerja::where('sekolah_id', $sekolahId)
                    ->find($aspekId);
                if (!$aspek) {
                    return response()->json([
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Aspek projek tidak ditemukan pada sekolah ini.',
                    ], 404);
                }
                [, $err] = $this->authorizeRencanaProjek($aspek->rencana_budaya_kerja_id);
                if ($err) {
                    return $err;
                }
                $validAnggota = \App\Models\AnggotaRombel::where('sekolah_id', $sekolahId)
                    ->where('anggota_rombel_id', $anggotaRombelId)
                    ->exists();
                if (!$validAnggota) {
                    return response()->json([
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Anggota rombel tidak ditemukan pada sekolah ini.',
                    ], 404);
                }
                $insert++;
                $segment_nilai = Str::of((string) $nilai_p5)->split('/[\s#]+/');
                NilaiBudayaKerja::updateOrCreate(
                    [
                        'sekolah_id' => $sekolahId,
                        'anggota_rombel_id' => $anggotaRombelId,
                        'aspek_budaya_kerja_id' => $aspek->aspek_budaya_kerja_id,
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
        [$rencana, $err] = $this->authorizeRencanaProjek(request()->rencana_budaya_kerja_id);
        if ($err) {
            return $err;
        }
        $data = RencanaBudayaKerja::where('sekolah_id', request()->user()->sekolah_id)
            ->with(['pembelajaran.rombongan_belajar', 'aspek_budaya_kerja'])
            ->find($rencana->rencana_budaya_kerja_id);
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
            [$find, $err] = $this->authorizeRencanaProjek(request()->rencana_budaya_kerja_id);
            if ($err) {
                return $err;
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
