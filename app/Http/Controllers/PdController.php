<?php

namespace App\Http\Controllers;

use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use App\Models\PesertaDidik;
use App\Models\JurusanSp;
use App\Models\RombonganBelajar;
use App\Models\Pekerjaan;
use App\Models\User;
use App\Services\PasswordBawaan;
use App\Services\FotoSiswa;
use App\Models\Semester;
use App\Models\Setting;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class PdController extends Controller
{
    private function kondisi(){
        return function($query){
            if(request()->status == 'aktif' || request()->status == 'password'){
                $query->whereHas('anggota_rombel', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                    $query->whereHas('rombongan_belajar', function($query){
                        $query->where('sekolah_id', request()->sekolah_id);
                        $query->where('semester_id', request()->semester_id);
                        $query->where('jenis_rombel', 1);
                        if(auth()->user()->hasRole('wali', request()->periode_aktif)){
                            $query->where('guru_id', auth()->user()->guru_id);
                        }
                    });
                });
            } else {
                $query->whereHas('pd_keluar', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                });
            }
        };
    }
    public function index(){
        $user = request()->user();
        if (!$user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }
        request()->merge(['sekolah_id' => (string) $user->sekolah_id]);
        if(request()->status == 'keluar'){
            return $this->indexKeluar();
        }
        $data = PesertaDidik::where($this->kondisi())
        ->with([
            'agama', 
            'anggota_rombel' => function($query){
                $query->withWhereHas('rombongan_belajar', function($query){
                    $query->where('sekolah_id', request()->sekolah_id);
                    $query->where('semester_id', request()->semester_id);
                    $query->where('jenis_rombel', 1);
                });
            },
            'user' => function($query){
                $query->select('user_id', 'email', 'peserta_didik_id', 'password', 'default_password', 'last_login_at');
            }
        ])
        ->orderBy(in_array(request()->sortby, ['nama', 'nisn', 'no_induk', 'jenis_kelamin', 'tempat_lahir', 'created_at', 'updated_at'], true) ? request()->sortby : 'nama', strtolower((string) request()->sortbydesc) === 'desc' ? 'desc' : 'asc')
        ->when(request()->q, function($query) {
            // Dikelompokkan dalam satu kurung: dulu where/orWhere lepas membuat filter tingkat/jurusan/rombel
            // hanya berlaku pada cabang OR terakhir (hasil cari bocor ke rombel lain).
            $pola = '%' . request()->q . '%';
            $query->where(function($query) use ($pola){
                $query->where('nama', 'ILIKE', $pola)
                    ->orWhere('nisn', 'ILIKE', $pola)
                    ->orWhere('no_induk', 'ILIKE', $pola)
                    ->orWhere('tempat_lahir', 'ILIKE', $pola)
                    ->orWhereHas('agama', function($query) use ($pola){
                        $query->where('nama', 'ILIKE', $pola);
                    });
            });
        })->when(request()->tingkat || request()->jurusan_sp_id || request()->rombongan_belajar_id, function($query){
            // Tingkat, jurusan & rombel digabung dalam SATU syarat pada rombel reguler (jenis_rombel 1) sekolah+semester ini.
            // Dulu tiap filter berdiri sendiri & tanpa jenis_rombel → rombel mapel pilihan/ekskul ikut menyaring.
            $query->whereHas('anggota_rombel.rombongan_belajar', $this->saringRombel());
        })->paginate(request()->per_page);
        // Hash password tidak dikirim ke browser. Tab Password cukup tahu apakah masih password bawaan (dihitung
        // server + cache; dulu bcryptjs di browser per baris per render = halaman berat).
        $data->getCollection()->each(function($pd){
            if($pd->user){
                if(request()->status == 'password'){
                    $pd->user->password_bawaan = PasswordBawaan::cek($pd->user->password, $pd->user->default_password);
                }
                $pd->user->makeHidden('password');
            }
        });
        // Pilihan filter SELALU dikirim (dulu jurusan baru muncul setelah tingkat dipilih, rombel baru setelah tingkat
        // DAN jurusan → kotak Rombel tampak kosong). Jurusan menyempit mengikuti tingkat, rombel mengikuti tingkat+jurusan.
        $jurusan_sp = JurusanSp::select('jurusan_sp_id', 'nama_jurusan_sp')->whereHas('rombongan_belajar', function($query){
            $this->rombelSekolah($query);
            $query->when(request()->tingkat, fn($query) => $query->where('tingkat', request()->tingkat));
        })->orderBy('nama_jurusan_sp')->get();
        $rombel = RombonganBelajar::select('rombongan_belajar_id', 'nama', 'jurusan_sp_id', 'tingkat')->where(function($query){
            $this->rombelSekolah($query);
            $query->when(request()->tingkat, fn($query) => $query->where('tingkat', request()->tingkat));
            $query->when(request()->jurusan_sp_id, fn($query) => $query->where('jurusan_sp_id', request()->jurusan_sp_id));
        })->orderBy('tingkat')->orderBy('nama')->get();
        return response()->json(['status' => 'success', 'data' => $data, 'jurusan_sp' => $jurusan_sp, 'rombel' => $rombel]);
    }
    /**
     * Peserta Didik Keluar (/referensi/peserta-didik/keluar): SEMUA siswa yang tercatat keluar (tabel pd_keluar, dari
     * sinkron Dapodik) di sekolah ini sampai semester aktif — dulu hanya yang keluar DI semester aktif, sehingga halaman
     * kosong bila siswa keluar di semester sebelumnya. Filter tingkat/jurusan/rombel dulu memakai rombel
     * semester aktif, padahal siswa keluar tidak lagi tercatat di sana → kini memakai KELAS TERAKHIR siswa: rombel
     * reguler terakhir di sekolah ini (anggota_rombel ikut dihapus-lunak saat keluar, jadi dibaca tanpa scope).
     */
    private function indexKeluar(){
        $sekolahId = request()->sekolah_id;
        $kelasTerakhir = fn (string $kolom) => DB::table('anggota_rombel as a')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->whereColumn('a.peserta_didik_id', 'peserta_didik.peserta_didik_id')
            ->where('r.jenis_rombel', 1)->where('r.sekolah_id', $sekolahId)
            ->orderByDesc('r.semester_id')->limit(1)->select($kolom);
        $idKelas = $kelasTerakhir('r.rombongan_belajar_id');
        // Saring pada kelas terakhir: tingkat/jurusan/rombel tertentu
        $saringKelas = function ($query, bool $denganRombel = true) use ($idKelas) {
            $query->whereExists(function ($query) use ($idKelas, $denganRombel) {
                $query->from('rombongan_belajar as f')
                    ->whereRaw('f.rombongan_belajar_id = (' . $idKelas->toSql() . ')', $idKelas->getBindings())
                    ->when(request()->tingkat, fn ($q) => $q->where('f.tingkat', request()->tingkat))
                    ->when(request()->jurusan_sp_id, fn ($q) => $q->where('f.jurusan_sp_id', request()->jurusan_sp_id))
                    ->when($denganRombel && request()->rombongan_belajar_id, fn ($q) => $q->where('f.rombongan_belajar_id', request()->rombongan_belajar_id));
            });
        };
        $dasar = PesertaDidik::withTrashed()
            ->join('pd_keluar as k', 'k.peserta_didik_id', '=', 'peserta_didik.peserta_didik_id')
            ->where('k.sekolah_id', $sekolahId)
            ->where('k.semester_id', '<=', request()->semester_id)
            ->when(request()->semester_keluar, fn ($q) => $q->where('k.semester_id', request()->semester_keluar))
            ->when(request()->q, function ($query) {
                $pola = '%' . request()->q . '%';
                $query->where(fn ($q) => $q->where('peserta_didik.nama', 'ILIKE', $pola)->orWhere('peserta_didik.nisn', 'ILIKE', $pola)
                    ->orWhere('peserta_didik.no_induk', 'ILIKE', $pola)->orWhere('peserta_didik.nik', 'ILIKE', $pola));
            });
        $urut = in_array(request()->sortby, ['nama', 'nik', 'nisn', 'jenis_kelamin', 'semester_keluar'], true) ? request()->sortby : 'semester_keluar';
        $arah = strtolower((string) request()->sortbydesc) === 'asc' ? 'asc' : 'desc';
        $data = (clone $dasar)
            ->when(request()->tingkat || request()->jurusan_sp_id || request()->rombongan_belajar_id, fn ($q) => $saringKelas($q))
            ->leftJoin('ref.semester as s', 's.semester_id', '=', 'k.semester_id')
            ->select('peserta_didik.*', 'k.semester_id as semester_keluar', 's.nama as semester_keluar_nama')
            ->selectSub($kelasTerakhir('r.nama'), 'kelas_terakhir')
            ->with(['agama'])
            ->orderBy($urut === 'semester_keluar' ? 'k.semester_id' : 'peserta_didik.' . $urut, $arah)
            ->orderBy('peserta_didik.nama')
            ->paginate(request()->per_page);
        // Pilihan filter: semester keluar (+jumlah), jurusan & kelas terakhir yang memang dimiliki siswa keluar
        $semester = (clone $dasar)->leftJoin('ref.semester as s', 's.semester_id', '=', 'k.semester_id')
            ->selectRaw('k.semester_id, s.nama, count(*) as jumlah')->groupBy('k.semester_id', 's.nama')
            ->orderByDesc('k.semester_id')->get()
            ->map(fn ($r) => ['value' => $r->semester_id, 'title' => ($r->nama ?? $r->semester_id) . ' (' . $r->jumlah . ' siswa)']);
        $kelasIds = (clone $dasar)->when(request()->tingkat || request()->jurusan_sp_id, fn ($q) => $saringKelas($q, false))
            ->select(DB::raw('(' . $idKelas->toSql() . ') as kelas_id'))->addBinding($idKelas->getBindings(), 'select')
            ->pluck('kelas_id')->filter()->unique()->values();
        $rombel = RombonganBelajar::withTrashed()->whereIn('rombongan_belajar_id', $kelasIds)
            ->leftJoin('ref.semester as s', 's.semester_id', '=', 'rombongan_belajar.semester_id')
            ->orderByDesc('rombongan_belajar.semester_id')->orderBy('rombongan_belajar.nama')
            ->get(['rombongan_belajar.rombongan_belajar_id', 'rombongan_belajar.nama', 's.nama as semester'])
            ->map(fn ($r) => ['rombongan_belajar_id' => $r->rombongan_belajar_id, 'nama' => $r->nama . ' — ' . $r->semester]);
        $jurusan = JurusanSp::select('jurusan_sp_id', 'nama_jurusan_sp')
            ->whereHas('rombongan_belajar', fn ($q) => $q->where('sekolah_id', $sekolahId)->where('jenis_rombel', 1)
                ->when(request()->tingkat, fn ($q) => $q->where('tingkat', request()->tingkat)))
            ->orderBy('nama_jurusan_sp')->get();
        return response()->json(['status' => 'success', 'data' => $data, 'jurusan_sp' => $jurusan, 'rombel' => $rombel, 'semester_keluar' => $semester]);
    }
    /** Rombel reguler sekolah+semester ini; wali kelas hanya melihat rombelnya sendiri (sama dengan kondisi()). */
    private function rombelSekolah($query){
        $query->where('sekolah_id', request()->sekolah_id);
        $query->where('semester_id', request()->semester_id);
        $query->where('jenis_rombel', 1);
        if(auth()->user()->hasRole('wali', request()->periode_aktif)){
            $query->where('guru_id', auth()->user()->guru_id);
        }
    }
    private function saringRombel(){
        return function($query){
            $this->rombelSekolah($query);
            $query->when(request()->tingkat, fn($query) => $query->where('tingkat', request()->tingkat));
            $query->when(request()->jurusan_sp_id, fn($query) => $query->where('jurusan_sp_id', request()->jurusan_sp_id));
            $query->when(request()->rombongan_belajar_id, fn($query) => $query->where('rombongan_belajar.rombongan_belajar_id', request()->rombongan_belajar_id));
        };
    }
    private function authorizePdAccess(?string $pesertaDidikId = null): array
    {
        $user = request()->user();
        $semesterId = request()->input('semester_id');
        $semester = $semesterId ? Semester::find($semesterId) : Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole(['admin', 'waka', 'tu', 'wali'], $semester->nama)) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Anda tidak memiliki hak akses ke data peserta didik ini.',
            ], 403)];
        }
        if ($pesertaDidikId === null) {
            return [null, null];
        }
        $pd = PesertaDidik::where('sekolah_id', $user->sekolah_id)->find($pesertaDidikId);
        if (!$pd) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Peserta didik tidak ditemukan pada sekolah ini.',
            ], 404)];
        }
        if (!$user->hasRole(['admin', 'waka', 'tu'], $semester->nama)) {
            $isWaliOfPd = $user->guru_id && $pd->anggota_rombel()
                ->where('semester_id', $semester->semester_id)
                ->whereHas('rombongan_belajar', fn ($q) => $q->where('sekolah_id', $user->sekolah_id)->where('guru_id', $user->guru_id))
                ->exists();
            if (!$isWaliOfPd) {
                return [null, response()->json([
                    'color' => 'error',
                    'title' => 'Gagal!',
                    'text' => 'Akses ditolak: siswa bukan anggota rombel binaan Anda.',
                ], 403)];
            }
        }
        return [$pd, null];
    }
    public function show($id){
        [$pd, $denied] = $this->authorizePdAccess($id);
        if ($denied) {
            return $denied;
        }
        $data = [
            'pd' => $pd->load(['agama', 'pekerjaan_ayah', 'pekerjaan_ibu', 'pekerjaan_wali']),
            'pekerjaan' => Pekerjaan::orderBy('pekerjaan_id')->get(),
        ];
        return response()->json($data);
    }
    public function update(){
        [$pd, $denied] = $this->authorizePdAccess(request()->peserta_didik_id);
        if ($denied) {
            return $denied;
        }
        request()->validate(
            [
                'email' => [
                    'required', 
                    Rule::unique('peserta_didik')->ignore($pd->peserta_didik_id, 'peserta_didik_id'),
                    Rule::unique('users')->ignore($pd->peserta_didik_id, 'peserta_didik_id')
                ],
                'photo' => 'nullable|image|mimes:jpg,jpeg,png|max:10240',
            ],
            [
                'email.required' => 'Email tidak boleh kosong',
                'email.unique' => 'Email telah terdaftar',
                'photo.image' => 'Foto harus berupa berkas gambar',
                'photo.mimes' => 'Foto harus berekstensi (jpg, jpeg, png)',
                'photo.max' => 'Foto maksimal 10 MB.',
            ]
        );
        $pd->status = request()->status;
        $pd->anak_ke = request()->anak_ke;
        $pd->diterima_kelas = request()->diterima_kelas;
        $pd->email = request()->email;
        $pd->nama_wali = request()->nama_wali;
        $pd->alamat_wali = request()->alamat_wali;
        $pd->telp_wali = request()->telp_wali;
        $pd->kerja_wali = request()->kerja_wali;
        if($pd->save()){
            $user = User::where('peserta_didik_id', request()->peserta_didik_id)->first();
            if($user){
                $user->email = request()->email;
                $user->save();
            }
            // Foto diolah sama dengan unggah ZIP (potong 3:4, 450x600 JPEG) supaya pas di kotak foto rapor;
            // FotoSiswa::simpan juga menyalin path-nya ke users.profile_photo_path.
            if(request()->photo){
                app(FotoSiswa::class)->simpan($pd, request()->photo->get());
            }
            $data = [
                'color' => 'success',
                'title' => 'Berhasil!',
                'text' => 'Data '.$pd->nama.' berhasil diperbaharui',
                'getOriginal' => $pd->getOriginal('photo'),
                'photo' => $pd->photo,
                'asli' => $pd->getOriginal(),
            ];
        } else {
            $data = [
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Data '.$pd->nama.' Gagal diperbaharui. Silahkan coba beberapa saat lagi!',
            ];
        }
        return response()->json($data);
    }

    /** Admin periode aktif dari sekolahnya sendiri — syarat unggah foto ZIP & ubah setelan foto rapor. */
    private function bukanAdmin(){
        $semester = Semester::find(request()->semester_id);
        $user = request()->user();
        if(!$semester || !$user->hasRole('admin', $semester->nama) || $user->sekolah_id !== request()->sekolah_id){
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator yang boleh mengatur foto siswa.',
            ], 403);
        }
        return null;
    }
    /** Izin unggah/info foto: 'admin' (satu sekolah) atau 'wali' (hanya rombel binaannya). */
    private function scopeFoto(): array
    {
        $semester = Semester::find(request()->semester_id);
        $user = request()->user();
        if (!$semester || !$user || $user->sekolah_id !== request()->sekolah_id) {
            return [null, response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Hanya Administrator atau Wali Kelas yang boleh mengatur foto siswa.',
            ], 403)];
        }
        if ($user->hasRole('admin', $semester->nama)) {
            return ['admin', null];
        }
        if ($user->hasRole('wali', $semester->nama) && $user->guru_id) {
            return ['wali', null];
        }
        return [null, response()->json([
            'color' => 'error',
            'title' => 'Gagal!',
            'text' => 'Hanya Administrator atau Wali Kelas yang boleh mengatur foto siswa.',
        ], 403)];
    }
    /** Siswa aktif (anggota rombel reguler) sekolah di semester terpilih; dibatasi ke rombel walas bila mode = 'wali'. */
    private function siswaAktif(string $mode = 'admin'){
        return PesertaDidik::whereHas('anggota_rombel', function($query) use ($mode){
            $query->where('sekolah_id', request()->sekolah_id);
            $query->where('semester_id', request()->semester_id);
            $query->whereHas('rombongan_belajar', function($query) use ($mode){
                $query->where('sekolah_id', request()->sekolah_id);
                $query->where('semester_id', request()->semester_id);
                $query->where('jenis_rombel', 1);
                if ($mode === 'wali') {
                    $query->where('guru_id', request()->user()->guru_id);
                }
            });
        });
    }
    /** Ringkasan untuk panel foto: setelan tampil di rapor + berapa siswa aktif (atau siswa rombel walas) yang sudah punya foto. */
    public function foto_info(){
        [$mode, $tolak] = $this->scopeFoto();
        if ($tolak) {
            return $tolak;
        }
        $siswa = $this->siswaAktif($mode);
        return response()->json([
            'tampil_di_rapor' => FotoSiswa::tampilDiRapor(request()->sekolah_id),
            'jumlah_siswa' => (clone $siswa)->count(),
            'jumlah_berfoto' => (clone $siswa)->whereNotNull('photo')->where('photo', '<>', '')->count(),
            'can_toggle' => $mode === 'admin',
            'scope' => $mode,
        ]);
    }
    public function foto_setelan(){
        if($tolak = $this->bukanAdmin()){
            return $tolak;
        }
        $aktif = request()->boolean('tampil_di_rapor');
        Setting::updateOrCreate(['key' => 'foto_rapor', 'sekolah_id' => request()->sekolah_id], ['value' => $aktif ? '1' : '0']);
        return response()->json([
            'color' => 'success',
            'title' => 'Berhasil!',
            'text' => $aktif ? 'Foto siswa kini tampil di cover rapor.' : 'Foto siswa tidak ditampilkan di cover rapor.',
            'tampil_di_rapor' => $aktif,
        ]);
    }
    /**
     * Unggah ZIP pas foto: nama berkas = NISN atau NIS siswa (mis. 0081234567.jpg). Foto diganti namanya &
     * dipasang ke siswa yang cocok (seluruh sekolah untuk Admin, hanya rombel binaan untuk Wali Kelas).
     */
    public function upload_foto(){
        [$mode, $tolak] = $this->scopeFoto();
        if ($tolak) {
            return $tolak;
        }
        request()->validate(
            ['zip_file' => 'required|file|mimes:zip|max:10240'],
            [
                'zip_file.required' => 'Pilih berkas ZIP berisi foto.',
                'zip_file.mimes' => 'Berkas harus ZIP (.zip).',
                'zip_file.max' => 'Ukuran ZIP maksimal 10 MB. Bagi per kelas lalu unggah satu per satu.',
                'zip_file.uploaded' => 'Ukuran ZIP maksimal 10 MB. Bagi per kelas lalu unggah satu per satu.',
            ]
        );
        try {
            $siswa = $this->siswaAktif($mode)->get(['peserta_didik_id', 'nama', 'nisn', 'no_induk', 'nik', 'photo']);
            $hasil = app(FotoSiswa::class)->prosesZip(request()->file('zip_file')->getRealPath(), $siswa);
        } catch (\Throwable $e) {
            Log::warning('Unggah foto ZIP gagal', ['error' => $e->getMessage(), 'sekolah_id' => request()->sekolah_id]);
            return response()->json([
                'color' => 'error',
                'title' => 'Gagal!',
                'text' => 'Berkas ZIP tidak bisa dibaca. Pastikan berkas benar-benar ZIP (bukan RAR) lalu coba lagi.',
            ]);
        }
        Log::info('Unggah foto ZIP', ['user' => request()->user()->email, 'scope' => $mode, 'tersimpan' => $hasil['tersimpan'], 'tidak_cocok' => count($hasil['tidak_cocok']), 'ambigu' => count($hasil['ambigu'])]);
        $daftar = fn($isi) => implode(', ', array_slice($isi, 0, 10)).(count($isi) > 10 ? ', dst.' : '');
        $sasaran = $mode === 'wali' ? 'siswa aktif di kelas Anda' : 'siswa aktif';
        $pesan = $hasil['tersimpan'].' foto berhasil dipasang ke siswa.';
        if($hasil['tidak_cocok']){
            $pesan .= ' '.count($hasil['tidak_cocok']).' foto tidak cocok dengan NISN/NIS/NIK/Nama '.$sasaran.': '.$daftar($hasil['tidak_cocok']).'.';
        }
        if($hasil['ambigu']){
            $pesan .= ' '.count($hasil['ambigu']).' foto dilewati karena nama/nomor kembar (unggah manual lewat ikon mata): '.$daftar($hasil['ambigu']).'.';
        }
        if($hasil['ganda']){
            $pesan .= ' '.count($hasil['ganda']).' foto ganda untuk siswa yang sama dilewati: '.$daftar($hasil['ganda']).'.';
        }
        if($hasil['bukan_gambar']){
            $pesan .= ' '.count($hasil['bukan_gambar']).' berkas bukan foto JPG/PNG: '.$daftar($hasil['bukan_gambar']).'.';
        }
        if($hasil['dilewati']){
            $pesan .= ' '.$hasil['dilewati'].' berkas tidak diproses (maks. '.FotoSiswa::MAKS_BERKAS.' per unggahan).';
        }
        return response()->json([
            'color' => $hasil['tersimpan'] ? 'success' : 'error',
            'title' => $hasil['tersimpan'] ? 'Berhasil!' : 'Gagal!',
            'text' => $pesan,
            'hasil' => $hasil,
        ]);
    }
}
