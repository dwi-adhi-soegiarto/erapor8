<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Audit Anomali Nilai & Mapel Lintas Semester untuk persiapan rapor & PDSS/SNBP.
 * Deteksi aman (read-only) untuk 6 kategori + Auto-Fix aman khusus Administrator
 * pada kategori nilai_pkl_nyasar (dengan snapshot log JSON sebelum penghapusan).
 */
class AuditAnomaliService
{
    public const KATEGORI_FIXABLE = ['nilai_pkl_nyasar'];

    public function scan(string $sekolahId, string $semesterId): array
    {
        $mapelKodeAneh = $this->deteksiMapelKodeAneh($sekolahId);
        $mapelRename = $this->deteksiMapelRenameLintasSemester($sekolahId);
        $nilaiPklNyasar = $this->deteksiNilaiPklNyasar($sekolahId, $semesterId);
        $nilaiEkstrem = $this->deteksiNilaiEkstremAtauKosong($sekolahId, $semesterId);
        $pklBelumGen = $this->deteksiPklBelumGenerate($sekolahId, $semesterId);
        $duplikatPembelajaran = $this->deteksiDuplikatPembelajaran($sekolahId, $semesterId);

        $kategori = [
            [
                'kode' => 'mapel_kode_aneh',
                'label' => 'Mapel Non-PKL Berkode PKL (800001000)',
                'level' => 'tinggi',
                'fixable' => false,
                'deskripsi' => 'Mata pelajaran reguler/mulok (bukan PKL) yang tercatat dengan mata_pelajaran_id 800001000. Perbaiki mapping di Dapodik atau referensi pembelajaran.',
                'jumlah' => count($mapelKodeAneh),
                'items' => $mapelKodeAneh,
            ],
            [
                'kode' => 'nilai_pkl_nyasar',
                'label' => 'Nilai PKL Nyasar Lintas Rombel',
                'level' => 'tinggi',
                'fixable' => true,
                'deskripsi' => 'Baris nilai_pkl yang peserta_didik_id-nya bukan anggota aktif rombel tersebut (mis. siswa pindah kelas). Aman dibersihkan oleh Admin.',
                'jumlah' => count($nilaiPklNyasar),
                'items' => $nilaiPklNyasar,
            ],
            [
                'kode' => 'pkl_belum_generate',
                'label' => 'Nilai PKL Belum Di-Generate ke Rapor',
                'level' => 'tinggi',
                'fixable' => false,
                'deskripsi' => 'Siswa aktif sudah memiliki nilai_pkl tetapi belum punya nilai_akhir mapel 800001000. Ingatkan Wali Kelas untuk generate Nilai Akhir PKL.',
                'jumlah' => count($pklBelumGen),
                'items' => $pklBelumGen,
            ],
            [
                'kode' => 'duplikat_pembelajaran_rombel',
                'label' => 'Duplikat Pembelajaran dalam Rombel',
                'level' => 'tinggi',
                'fixable' => false,
                'deskripsi' => 'Terdapat lebih dari 1 pembelajaran induk aktif dengan kode & nama mapel identik dalam satu rombel. Berisiko menggandakan nilai.',
                'jumlah' => count($duplikatPembelajaran),
                'items' => $duplikatPembelajaran,
            ],
            [
                'kode' => 'nilai_ekstrem_atau_kosong',
                'label' => 'Nilai Akhir Kosong / 0 / Di Luar 0–100',
                'level' => 'sedang',
                'fixable' => false,
                'deskripsi' => 'Baris nilai_akhir aktif bernilai NULL, 0, negatif, atau > 100. Perlu konfirmasi guru mapel terkait sebelum pengisian PDSS.',
                'jumlah' => count($nilaiEkstrem),
                'items' => $nilaiEkstrem,
            ],
            [
                'kode' => 'mapel_rename_lintas_semester',
                'label' => 'Perubahan Nama / Kelompok Mapel Lintas Semester',
                'level' => 'info',
                'fixable' => false,
                'deskripsi' => 'Mapel dengan kode sama yang berubah nama atau kelompok (mis. Umum → Muatan Lokal) antar semester. LegerAkhirService memakai metadata semester terbaru.',
                'jumlah' => count($mapelRename),
                'items' => $mapelRename,
            ],
        ];

        $totalAnomali = array_sum(array_column($kategori, 'jumlah'));
        $totalTinggi = 0;
        $totalSedang = 0;
        $totalInfo = 0;
        $totalFixable = 0;
        foreach ($kategori as $k) {
            if ($k['level'] === 'tinggi') {
                $totalTinggi += $k['jumlah'];
            } elseif ($k['level'] === 'sedang') {
                $totalSedang += $k['jumlah'];
            } else {
                $totalInfo += $k['jumlah'];
            }
            if ($k['fixable']) {
                $totalFixable += $k['jumlah'];
            }
        }

        return [
            'semester_id' => $semesterId,
            'ringkasan' => [
                'total_anomali' => $totalAnomali,
                'tinggi' => $totalTinggi,
                'sedang' => $totalSedang,
                'info' => $totalInfo,
                'fixable' => $totalFixable,
            ],
            'kategori' => $kategori,
        ];
    }

    /**
     * Auto-fix aman khusus kategori dalam KATEGORI_FIXABLE.
     * Memverifikasi ulang kondisi nyasar di dalam transaksi dan mencatat snapshot lengkap ke Log.
     */
    public function fix(string $sekolahId, string $semesterId, string $kategori, array $ids = [], ?string $actorEmail = null): array
    {
        if (! in_array($kategori, self::KATEGORI_FIXABLE, true)) {
            throw new \InvalidArgumentException("Kategori '{$kategori}' tidak mendukung auto-fix otomatis.");
        }

        return DB::transaction(function () use ($sekolahId, $semesterId, $ids, $actorEmail) {
            $query = DB::table('nilai_pkl as np')
                ->join('praktik_kerja_lapangan as pkl', 'pkl.pkl_id', '=', 'np.pkl_id')
                ->where('pkl.sekolah_id', $sekolahId)
                ->where('pkl.semester_id', $semesterId)
                ->whereNotExists(function ($sub) {
                    $sub->select(DB::raw(1))
                        ->from('anggota_rombel as a')
                        ->whereColumn('a.rombongan_belajar_id', 'pkl.rombongan_belajar_id')
                        ->whereColumn('a.peserta_didik_id', 'np.peserta_didik_id')
                        ->whereNull('a.deleted_at');
                })
                ->select([
                    'np.nilai_pkl_id',
                    'np.peserta_didik_id',
                    'np.pkl_id',
                    'np.tp_id',
                    'np.nilai',
                    'np.deskripsi',
                    'pkl.rombongan_belajar_id',
                    'pkl.semester_id',
                ]);

            if (! empty($ids)) {
                $query->whereIn('np.nilai_pkl_id', $ids);
            }

            $rows = $query->get();
            if ($rows->isEmpty()) {
                return [
                    'dihapus' => 0,
                    'kategori' => 'nilai_pkl_nyasar',
                    'pesan' => 'Tidak ada baris nilai PKL nyasar yang cocok untuk dibersihkan.',
                ];
            }

            $targetIds = $rows->pluck('nilai_pkl_id')->all();

            Log::info('AuditAnomali auto-fix nilai_pkl_nyasar', [
                'actor' => $actorEmail,
                'sekolah_id' => $sekolahId,
                'semester_id' => $semesterId,
                'jumlah' => count($targetIds),
                'snapshot' => $rows->toArray(),
            ]);

            $deleted = DB::table('nilai_pkl')->whereIn('nilai_pkl_id', $targetIds)->delete();

            return [
                'dihapus' => $deleted,
                'kategori' => 'nilai_pkl_nyasar',
                'pesan' => "Berhasil membersihkan {$deleted} baris nilai PKL nyasar (snapshot tersimpan di log server).",
            ];
        });
    }

    private function deteksiMapelKodeAneh(string $sekolahId): array
    {
        $rows = DB::table('pembelajaran as p')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'p.guru_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('p.induk_pembelajaran_id')
            ->where('p.mata_pelajaran_id', 800001000)
            ->whereRaw("LOWER(p.nama_mata_pelajaran) NOT LIKE '%pkl%'")
            ->whereRaw("LOWER(p.nama_mata_pelajaran) NOT LIKE '%praktik kerja%'")
            ->orderByDesc('r.semester_id')
            ->orderBy('r.nama')
            ->get([
                'p.pembelajaran_id',
                'r.semester_id',
                'r.nama as rombel',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'p.kelompok_id',
                'g.nama as guru',
            ]);

        return $rows->map(fn ($x) => [
            'id' => $x->pembelajaran_id,
            'semester_id' => $x->semester_id,
            'rombel' => $x->rombel,
            'subjek' => $x->nama_mata_pelajaran,
            'keterangan' => "Kode mapel 800001000 (PKL) dipakai pada mapel non-PKL (kelompok_id: {$x->kelompok_id}, guru: " . ($x->guru ?: '-') . ')',
        ])->all();
    }

    private function deteksiMapelRenameLintasSemester(string $sekolahId): array
    {
        $rows = DB::table('pembelajaran as p')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('p.induk_pembelajaran_id')
            ->whereNotNull('p.kelompok_id')
            ->whereNotNull('p.mata_pelajaran_id')
            ->select([
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                'p.kelompok_id',
                'r.semester_id',
            ])
            ->distinct()
            ->orderBy('p.mata_pelajaran_id')
            ->orderBy('r.semester_id')
            ->get();

        $grouped = $rows->groupBy('mata_pelajaran_id');
        $hasil = [];
        foreach ($grouped as $mapelId => $items) {
            // Abaikan induk mapel pilihan (800000xxx) karena memang sengaja berbagi ID untuk banyak mapel berbeda
            if ((int) $mapelId >= 800000000 && (int) $mapelId < 800100000 && $items->pluck('nama_mata_pelajaran')->unique()->count() > 2) {
                continue;
            }
            $namaUnik = $items->pluck('nama_mata_pelajaran')->unique()->values()->all();
            $kelompokUnik = $items->pluck('kelompok_id')->unique()->values()->all();
            if (count($namaUnik) > 1 || count($kelompokUnik) > 1) {
                $semList = $items->pluck('semester_id')->unique()->sort()->values()->all();
                $hasil[] = [
                    'id' => (string) $mapelId,
                    'semester_id' => implode(', ', $semList),
                    'rombel' => '-',
                    'subjek' => implode(' / ', $namaUnik),
                    'keterangan' => 'Kode ' . $mapelId . ' berubah nama (' . implode(' → ', $namaUnik) . ') atau kelompok_id (' . implode(' → ', $kelompokUnik) . ').',
                ];
            }
        }

        return $hasil;
    }

    private function deteksiNilaiPklNyasar(string $sekolahId, string $semesterId): array
    {
        $rows = DB::table('nilai_pkl as np')
            ->join('praktik_kerja_lapangan as pkl', 'pkl.pkl_id', '=', 'np.pkl_id')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'pkl.rombongan_belajar_id')
            ->leftJoin('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'np.peserta_didik_id')
            ->where('pkl.sekolah_id', $sekolahId)
            ->where('pkl.semester_id', $semesterId)
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('anggota_rombel as a')
                    ->whereColumn('a.rombongan_belajar_id', 'pkl.rombongan_belajar_id')
                    ->whereColumn('a.peserta_didik_id', 'np.peserta_didik_id')
                    ->whereNull('a.deleted_at');
            })
            ->orderBy('r.nama')
            ->orderBy('pd.nama')
            ->get([
                'np.nilai_pkl_id',
                'np.nilai',
                'r.semester_id',
                'r.nama as rombel',
                'pd.nama as nama_siswa',
                'pd.nisn',
            ]);

        return $rows->map(fn ($x) => [
            'id' => $x->nilai_pkl_id,
            'semester_id' => $x->semester_id,
            'rombel' => $x->rombel,
            'subjek' => ($x->nama_siswa ?: 'Siswa tidak ditemukan') . ($x->nisn ? " ({$x->nisn})" : ''),
            'keterangan' => "Tercatat nilai_pkl ({$x->nilai}) di rombel {$x->rombel}, padahal bukan anggota aktif rombel tersebut.",
        ])->all();
    }

    private function deteksiNilaiEkstremAtauKosong(string $sekolahId, string $semesterId): array
    {
        $rows = DB::table('nilai_akhir as n')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 'n.anggota_rombel_id')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'a.rombongan_belajar_id')
            ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'n.pembelajaran_id')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'a.peserta_didik_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->whereIn('r.jenis_rombel', [1, 16])
            ->whereColumn('p.rombongan_belajar_id', 'a.rombongan_belajar_id')
            ->whereNull('r.deleted_at')
            ->whereNull('a.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('n.deleted_at')
            ->whereIn('n.kompetensi_id', [1, 2, 4])
            ->where(function ($q) {
                $q->whereNull('n.nilai')
                    ->orWhere('n.nilai', '<=', 0)
                    ->orWhere('n.nilai', '>', 100);
            })
            ->orderBy('r.nama')
            ->orderBy('p.nama_mata_pelajaran')
            ->orderBy('pd.nama')
            ->limit(200)
            ->get([
                'n.nilai_akhir_id',
                'n.nilai',
                'r.semester_id',
                'r.nama as rombel',
                'p.nama_mata_pelajaran',
                'pd.nama as nama_siswa',
                'pd.nisn',
            ]);

        return $rows->map(function ($x) {
            $val = $x->nilai === null ? 'NULL' : (string) $x->nilai;

            return [
                'id' => $x->nilai_akhir_id,
                'semester_id' => $x->semester_id,
                'rombel' => $x->rombel,
                'subjek' => "{$x->nama_siswa} — {$x->nama_mata_pelajaran}",
                'keterangan' => "Nilai akhir tercatat: {$val}.",
            ];
        })->all();
    }

    private function deteksiPklBelumGenerate(string $sekolahId, string $semesterId): array
    {
        $rows = DB::table('nilai_pkl as np')
            ->join('praktik_kerja_lapangan as pkl', 'pkl.pkl_id', '=', 'np.pkl_id')
            ->join('anggota_rombel as a', function ($join) {
                $join->on('a.rombongan_belajar_id', '=', 'pkl.rombongan_belajar_id')
                    ->on('a.peserta_didik_id', '=', 'np.peserta_didik_id')
                    ->whereNull('a.deleted_at');
            })
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'pkl.rombongan_belajar_id')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'np.peserta_didik_id')
            ->where('pkl.sekolah_id', $sekolahId)
            ->where('pkl.semester_id', $semesterId)
            ->whereNull('r.deleted_at')
            ->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('nilai_akhir as na')
                    ->join('pembelajaran as p', 'p.pembelajaran_id', '=', 'na.pembelajaran_id')
                    ->whereColumn('na.anggota_rombel_id', 'a.anggota_rombel_id')
                    ->where('p.mata_pelajaran_id', 800001000)
                    ->whereIn('na.kompetensi_id', [1, 2, 4])
                    ->whereNull('na.deleted_at')
                    ->whereNull('p.deleted_at');
            })
            ->select([
                'a.anggota_rombel_id',
                'r.semester_id',
                'r.nama as rombel',
                'pd.nama as nama_siswa',
                'pd.nisn',
            ])
            ->distinct()
            ->orderBy('r.nama')
            ->orderBy('pd.nama')
            ->get();

        return $rows->map(fn ($x) => [
            'id' => $x->anggota_rombel_id,
            'semester_id' => $x->semester_id,
            'rombel' => $x->rombel,
            'subjek' => $x->nama_siswa . ($x->nisn ? " ({$x->nisn})" : ''),
            'keterangan' => 'Sudah memiliki nilai_pkl tetapi belum di-generate ke Nilai Akhir PKL (800001000).',
        ])->all();
    }

    private function deteksiDuplikatPembelajaran(string $sekolahId, string $semesterId): array
    {
        $rows = DB::table('pembelajaran as p')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'p.rombongan_belajar_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('r.deleted_at')
            ->whereNull('p.deleted_at')
            ->whereNull('p.induk_pembelajaran_id')
            ->select([
                'r.rombongan_belajar_id',
                'r.semester_id',
                'r.nama as rombel',
                'p.mata_pelajaran_id',
                'p.nama_mata_pelajaran',
                DB::raw('COUNT(*) as jumlah'),
            ])
            ->groupBy('r.rombongan_belajar_id', 'r.semester_id', 'r.nama', 'p.mata_pelajaran_id', 'p.nama_mata_pelajaran')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('r.nama')
            ->orderBy('p.nama_mata_pelajaran')
            ->get();

        return $rows->map(fn ($x) => [
            'id' => "{$x->rombongan_belajar_id}:{$x->mata_pelajaran_id}",
            'semester_id' => $x->semester_id,
            'rombel' => $x->rombel,
            'subjek' => $x->nama_mata_pelajaran,
            'keterangan' => "Terdapat {$x->jumlah} baris pembelajaran aktif duplikat (kode {$x->mata_pelajaran_id}) di rombel {$x->rombel}.",
        ])->all();
    }
}
