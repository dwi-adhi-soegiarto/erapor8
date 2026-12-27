<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use App\Models\RombonganBelajar;
use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\AnggotaRombel;
use App\Models\Kelompok;
use App\Models\Ptk;
use App\Models\AnggotaAktPd;
use App\Models\NilaiAkhir;
use App\Models\NilaiSumatif;
use App\Models\Semester;
use Illuminate\Support\Facades\Log;

class RombelController extends Controller
{
    public function index(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses data rombongan belajar.',
            ], 403);
        }
        $allowedSorts = ['nama', 'tingkat', 'created_at', 'updated_at'];
        $sortBy = in_array(request()->sortby, $allowedSorts, true) ? request()->sortby : 'nama';
        $sortDir = strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc';
        $data = RombonganBelajar::where($this->kondisi())->with([
            'wali_kelas' => function($query){
                $query->select('guru_id', 'nama', 'email', 'gelar_depan', 'gelar_belakang', 'photo');
            },
            'jurusan_sp' => function($query){
                $query->select('jurusan_sp_id', 'nama_jurusan_sp');
            },
            'kurikulum' => function($query){
                $query->select('kurikulum_id', 'nama_kurikulum');
            },
        ])
        ->orderBy($sortBy, $sortDir)
        ->orderBy('nama')
        ->when(request()->q, function($query){
            $needle = '%' . strtolower((string) request()->q) . '%';
            $query->where(function($search) use ($needle){
                $search->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                $search->orWhereHas('wali_kelas', function($query) use ($needle){
                    $query->whereRaw('LOWER(nama) LIKE ?', [$needle]);
                });
                $search->orWhereHas('jurusan_sp', function($query) use ($needle){
                    $query->whereRaw('LOWER(nama_jurusan_sp) LIKE ?', [$needle]);
                });
                $search->orWhereHas('kurikulum', function($query) use ($needle){
                    $query->whereRaw('LOWER(nama_kurikulum) LIKE ?', [$needle]);
                });
            });
        })->paginate(request()->per_page);
        return response()->json(['status' => 'success', 'data' => $data]);
    }
    private function kondisi(){
        return function($query){
            $sekolahId = request()->user()?->sekolah_id;
            $query->where('jenis_rombel', request()->jenis_rombel);
            $query->where('semester_id', request()->semester_id);
            $query->where('sekolah_id', $sekolahId);
        };
    }
    public function pembelajaran(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses pembelajaran rombel.',
            ], 403);
        }
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->find(request()->rombongan_belajar_id);
        if(!$rombel){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombongan belajar tidak ditemukan.',
            ], 404);
        }
        $merdeka = Str::of((string) $rombel->kurikulum?->nama_kurikulum)->contains('Merdeka');
        if($merdeka){
            $kurikulum = 2022;
        } else {
            $kurikulum = 2017;
        }
        $data = Pembelajaran::with(['guru', 'pengajar', 'pengajarTambahan'])->where(function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })->orderBy('kelompok_id')->orderBy('no_urut')->orderBy('mata_pelajaran_id')->get();
        return response()->json([
            'data' => $data,
            'guru' => Ptk::where(function($query) use ($sekolahId){
                $query->where('sekolah_id', $sekolahId);
                $query->whereDoesntHave('ptk_keluar', function($query){
                    $query->where('semester_id', request()->semester_id);
                });
                $query->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang', 'photo');
            })->orderBy('nama')->get(),
            'kelompok' => Kelompok::where(function($query) use ($kurikulum){
                $query->where('kurikulum', $kurikulum);
                //if($kurikulum != 2022){
                    $query->orWhere('kurikulum', 0);
                //}
            })->orderBy('kelompok_id')->get(),
            'rombel' => $rombel,
        ]);
    }
    public function simpan_pembelajaran(){
        $user = request()->user();
        if (!$user) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengubah pembelajaran rombel.',
            ], 403);
        }
        $ids = collect(Arr::wrap(request()->pembelajaran_id))
            ->filter(fn ($id) => is_string($id) && $id !== '')
            ->unique()
            ->values()
            ->all();
        if (empty($ids)) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Daftar pembelajaran tidak boleh kosong.',
            ], 422);
        }
        $forbidden = false;
        \Illuminate\Support\Facades\DB::transaction(function () use ($ids, $user, &$forbidden) {
            $rows = Pembelajaran::whereIn('pembelajaran_id', $ids)
                ->where('sekolah_id', $user->sekolah_id)
                ->lockForUpdate()
                ->get();
            if ($rows->count() !== count($ids)) {
                $forbidden = true;
                return;
            }
            $semesterIds = $rows->pluck('semester_id')->filter()->unique()->values()->all();
            if (empty($semesterIds)) {
                $semester = Semester::find(request()->semester_id);
                if (!$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)) {
                    $forbidden = true;
                    return;
                }
            } else {
                $semesters = Semester::whereIn('semester_id', $semesterIds)->get()->keyBy('semester_id');
                foreach ($semesterIds as $semesterId) {
                    $semester = $semesters->get($semesterId);
                    if (!$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)) {
                        $forbidden = true;
                        return;
                    }
                }
            }
            $namaInput = Arr::wrap(request()->nama);
            $guruInput = Arr::wrap(request()->guru_pengajar_id);
            $kelompokInput = Arr::wrap(request()->kelompok_id);
            $noUrutInput = Arr::wrap(request()->no_urut);
            foreach ($rows as $row) {
                $id = $row->getKey();
                $hasGuruInput = array_key_exists($id, $guruInput);
                $pilihan = $hasGuruInput ? $guruInput[$id] : null;
                $pkl = (string) $row->mata_pelajaran_id === Pembelajaran::MAPEL_PKL;
                abort_if(!$pkl && is_array($pilihan), 422, 'Hanya PKL yang dapat memiliki beberapa guru.');
                $payload = [
                    'nama_mata_pelajaran' => array_key_exists($id, $namaInput) && $namaInput[$id] !== null
                        ? $namaInput[$id]
                        : $row->nama_mata_pelajaran,
                    'kelompok_id' => array_key_exists($id, $kelompokInput) ? $kelompokInput[$id] : $row->kelompok_id,
                    'no_urut' => array_key_exists($id, $noUrutInput) ? $noUrutInput[$id] : $row->no_urut,
                ];
                $guru = [];
                if ($hasGuruInput) {
                    $guru = collect(Arr::wrap($pilihan))
                        ->filter(fn ($g) => is_string($g) && Str::isUuid($g))
                        ->unique()
                        ->values()
                        ->all();
                    if (!empty($guru)) {
                        $validGuruCount = Ptk::where('sekolah_id', $user->sekolah_id)
                            ->whereIn('guru_id', $guru)
                            ->count();
                        abort_if($validGuruCount !== count($guru), 422, 'Guru pengajar tidak ditemukan pada sekolah ini.');
                    }
                    $payload['guru_pengajar_id'] = array_shift($guru);
                }
                $row->update($payload);
                if ($pkl && $hasGuruInput) {
                    $row->pengajarTambahan()->sync($guru);
                }
            }
        });
        if ($forbidden) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengubah pembelajaran rombel.',
            ], 403);
        }
        $data = [
            'request' => request()->all(),
        ];
        return response()->json($data);
    }
    public function hapus_pembelajaran(){
        $user = request()->user();
        if (!$user) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mereset pembelajaran rombel.',
            ], 403);
        }
        $forbidden = false;
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, &$forbidden) {
            $row = Pembelajaran::where('sekolah_id', $user->sekolah_id)
                ->lockForUpdate()
                ->findOrFail(request()->pembelajaran_id);
            $semester = Semester::find($row->semester_id);
            if (!$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)) {
                $forbidden = true;
                return;
            }
            $row->update([
                'guru_pengajar_id' => NULL,
                'kelompok_id' => NULL,
                'no_urut' => NULL,
            ]);
            $row->pengajarTambahan()->detach();
        });
        if ($forbidden) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mereset pembelajaran rombel.',
            ], 403);
        }
    }
    /**
     * Hapus rombel MATPEL PILIHAN (jenis_rombel 16) — mis. rombel ganda karena dibuat ulang di Dapodik.
     * Hanya Administrator periode aktif, rombel sekolahnya sendiri, dan DITOLAK bila sudah ada nilai
     * (nilai akhir / sumatif) supaya nilai guru tidak ikut hilang. Soft delete: bila rombel masih ada di
     * Dapodik, sinkron berikutnya memunculkannya lagi.
     */
    public function hapus(){
        $semester = Semester::find(request()->semester_id);
        $admin = request()->user();
        if(!$semester || !$admin->hasRole('admin', $semester->nama)){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang boleh menghapus rombel.',
            ], 403);
        }
        $rombel = RombonganBelajar::where('rombongan_belajar_id', request()->rombongan_belajar_id)
            ->where('sekolah_id', $admin->sekolah_id)
            ->first();
        if(!$rombel){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombel tidak ditemukan.',
            ], 404);
        }
        if((int) $rombel->jenis_rombel !== 16){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya rombel Matpel Pilihan yang bisa dihapus dari sini.',
            ], 422);
        }
        $pembelajaranId = Pembelajaran::where('rombongan_belajar_id', $rombel->rombongan_belajar_id)->pluck('pembelajaran_id');
        $adaNilai = $pembelajaranId->isNotEmpty() && (
            NilaiAkhir::whereIn('pembelajaran_id', $pembelajaranId)->exists()
            || NilaiSumatif::whereIn('pembelajaran_id', $pembelajaranId)->exists()
        );
        if($adaNilai){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombel '.$rombel->nama.' sudah memiliki nilai, tidak bisa dihapus.',
            ], 422);
        }
        $rombel->delete();
        Log::info('Rombel matpel pilihan dihapus', [
            'admin' => $admin->email,
            'rombel' => $rombel->rombongan_belajar_id,
            'nama' => $rombel->nama,
            'semester_id' => $rombel->semester_id,
        ]);
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => 'Rombel '.$rombel->nama.' berhasil dihapus.',
        ]);
    }
    /**
     * Daftar anggota sebuah rombel. Untuk rombel selain reguler (mis. Matpel Pilihan, yang berisi siswa dari
     * banyak kelas) tiap siswa diberi `kelas` = rombel reguler-nya di semester yang sama, lalu diurutkan per
     * kelas → nama, supaya admin tahu siswa itu berasal dari XII AKL 1, XII BD, dst.
     */
    public function anggota_rombel(){
        $sekolahId = request()->user()?->sekolah_id;
        if (!$sekolahId) {
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak berhak mengakses anggota rombel.',
            ], 403);
        }
        $rombel = RombonganBelajar::where('sekolah_id', $sekolahId)
            ->find(request()->rombongan_belajar_id);
        if(!$rombel){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Rombongan belajar tidak ditemukan.',
            ], 404);
        }
        $data = PesertaDidik::with(['agama'])->withWhereHas('anggota_rombel', function($query){
            $query->where('rombongan_belajar_id', request()->rombongan_belajar_id);
        })->when($rombel, function($query) use ($rombel){
            // Kolom Rombel di dialog anggota (semua jenis rombel): rombel reguler siswa di semester yang sama.
            $query->with(['kelas' => function($query) use ($rombel){
                $query->where('rombongan_belajar.semester_id', $rombel->semester_id);
                $query->where('rombongan_belajar.jenis_rombel', 1);
            }]);
        })->orderByRaw('LOWER(nama) ASC')->get();
        if($rombel && (int) $rombel->jenis_rombel !== 1){
            $data = $data->sort(function($a, $b){
                return strnatcasecmp($a->kelas?->nama ?? '~', $b->kelas?->nama ?? '~') ?: strnatcasecmp($a->nama, $b->nama);
            })->values();
        }
        return response()->json([
            'data' => $data,
            'rombel' => $rombel,
        ]);
    }
    /**
     * Keluarkan anggota rombel. `anggota_rombel_id` boleh satu ID atau array (pilihan centang).
     * Hanya baris anggota_rombel di rombel itu yang di-soft delete: rombel reguler siswa tidak tersentuh, dan
     * nilai di rombel ini ikut tidak tampil (tersimpan, kembali bila anggotanya dikembalikan sinkron Dapodik).
     */
    public function hapus_anggota_rombel(){
        $data = [
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Permintaan tidak ditemukan!',
        ];
        if(request()->data == 'rombel'){
            $semester = Semester::find(request()->semester_id);
            $user = request()->user();
            if(!$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)){
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anda tidak berhak mengeluarkan anggota rombel.',
                ], 403);
            }
            $ids = collect(Arr::wrap(request()->anggota_rombel_id))
                ->filter(fn($id) => is_string($id) && Str::isUuid($id))
                ->unique()->values();
            $anggota = $ids->isEmpty() ? collect() : AnggotaRombel::with(['peserta_didik:peserta_didik_id,nama', 'rombongan_belajar:rombongan_belajar_id,nama'])
                ->whereIn('anggota_rombel_id', $ids)
                ->where('sekolah_id', $user->sekolah_id)
                ->get();
            if($anggota->isEmpty()){
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anggota Rombel tidak ditemukan. Silahkan muat ulang aplikasi!',
                ], 404);
            }
            $jumlah = AnggotaRombel::whereIn('anggota_rombel_id', $anggota->pluck('anggota_rombel_id'))->delete();
            Log::info('Anggota rombel dikeluarkan', [
                'user' => $user->email,
                'jumlah' => $jumlah,
                'rombel' => $anggota->pluck('rombongan_belajar.nama')->unique()->values()->all(),
                'siswa' => $anggota->pluck('peserta_didik.nama')->all(),
            ]);
            $sisa = $ids->count() - $anggota->count();
            return response()->json([
                'color' => 'success',
                'title' => 'Berhasil',
                'text' => $jumlah.' siswa berhasil dikeluarkan dari rombel.'.($sisa > 0 ? ' '.$sisa.' data tidak ditemukan.' : ''),
            ]);
        }
        if(request()->data == 'prakerin'){
            $semester = Semester::find(request()->semester_id);
            $user = request()->user();
            if(!$user || !$semester || !$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)){
                return response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Anda tidak berhak mengeluarkan peserta prakerin.',
                ], 403);
            }
            $find = AnggotaAktPd::where('sekolah_id', $user->sekolah_id)->find(request()->anggota_rombel_id);
            if($find){
                if($find->delete()){
                    $data = [
                        'color' => 'success',
                        'title' => 'Berhasil!',
                        'text' => 'Data Peserta Prakerin berhasil di hapus',
                    ];
                } else {
                    $data = [
                        'color' => 'error',
                        'title' => 'Gagal!',
                        'text' => 'Data Peserta Prakerin tidak ditemukan. Silahkan coba beberapa saat lagi!',
                    ];
                }
            } else {
                $data = [
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Data Peserta Prakerin di hapus. Silahkan coba beberapa saat lagi!',
                ];
            }
        }
        return response()->json($data);
    }
}
