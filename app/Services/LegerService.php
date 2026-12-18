<?php

namespace App\Services;

use App\Models\Pembelajaran;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;

class LegerService
{
    /**
     * Mengambil data leger semester (reguler + seluruh mapel pilihan siswa) beserta daftar mapel yang terlewati.
     */
    public function getLeggerSemester(?RombonganBelajar $rombel, string $sekolahId, string $semesterId, bool $pilihanOnly = false): array
    {
        if (! $rombel) {
            return [
                'merdeka' => false,
                'rombel' => null,
                'data_siswa' => collect(),
                'pembelajaran' => collect(),
                'mapel_terlewati' => [],
                'mapel_duplikat' => [],
                'is_ppa' => is_ppa($semesterId),
                'is_new_ppa' => is_new_ppa($semesterId),
            ];
        }

        $rombel->loadMissing('kurikulum');
        $rombonganBelajarId = $rombel->rombongan_belajar_id;

        $pilihanFilter = function ($query) use ($semesterId, $sekolahId) {
            $query->where('semester_id', $semesterId);
            $query->whereHas('rombongan_belajar', function ($q) use ($semesterId, $sekolahId) {
                $q->where('sekolah_id', $sekolahId)
                    ->where('semester_id', $semesterId)
                    ->where('jenis_rombel', 16);
            });
        };

        $dataSiswa = PesertaDidik::withWhereHas('anggota_rombel', function ($query) use ($rombonganBelajarId) {
            $query->where('rombongan_belajar_id', $rombonganBelajarId);
            $query->with(['absensi']);
        })->with([
            'anggota_pilihan' => $pilihanFilter,
            'all_anggota_pilihan' => $pilihanFilter,
        ])->orderByRaw('LOWER(nama) ASC')->get();

        $rombelIds = [$rombonganBelajarId];
        if (! $pilihanOnly) {
            $pilihanRombelIds = $dataSiswa->pluck('all_anggota_pilihan')
                ->flatten()
                ->pluck('rombongan_belajar_id')
                ->filter()
                ->unique()
                ->values()
                ->all();
            $rombelIds = array_values(array_unique(array_merge($rombelIds, $pilihanRombelIds)));
        }

        $pembelajaran = Pembelajaran::with([
            'rombongan_belajar',
            'all_nilai_akhir_pengetahuan',
            'all_nilai_akhir_keterampilan',
            'all_nilai_akhir_pk',
            'all_nilai_akhir_kurmer',
        ])
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->whereNull('induk_pembelajaran_id')
            ->whereNotNull('kelompok_id')
            ->whereNotNull('no_urut')
            ->orderBy('kelompok_id', 'asc')
            ->orderBy('no_urut', 'asc')
            ->get();

        $mapelTerlewati = Pembelajaran::with(['rombongan_belajar:rombongan_belajar_id,nama,jenis_rombel'])
            ->whereIn('rombongan_belajar_id', $rombelIds)
            ->whereNull('induk_pembelajaran_id')
            ->where(function ($query) {
                $query->whereNull('kelompok_id')
                    ->orWhereNull('no_urut');
            })
            ->orderBy('nama_mata_pelajaran', 'asc')
            ->get()
            ->map(function (Pembelajaran $item): array {
                return [
                    'pembelajaran_id' => $item->pembelajaran_id,
                    'nama_mata_pelajaran' => $item->nama_mata_pelajaran,
                    'nama_rombel' => $item->rombongan_belajar?->nama ?? '-',
                    'jenis_rombel' => $item->rombongan_belajar?->jenis_rombel,
                    'alasan' => $this->formatUnmappedReason($item->kelompok_id, $item->no_urut),
                ];
            })
            ->values()
            ->all();

        $mapelDuplikat = $this->detectDuplicateElectives($dataSiswa, $pembelajaran);

        return [
            'merdeka' => $rombel->kurikulum ? merdeka($rombel->kurikulum->nama_kurikulum) : false,
            'rombel' => $rombel,
            'data_siswa' => $dataSiswa,
            'pembelajaran' => $pembelajaran,
            'mapel_terlewati' => $mapelTerlewati,
            'mapel_duplikat' => $mapelDuplikat,
            'is_ppa' => is_ppa($rombel->semester_id),
            'is_new_ppa' => is_new_ppa($rombel->semester_id),
        ];
    }

    /**
     * Mendeteksi murid yang terdaftar di >1 rombel mapel pilihan (jenis_rombel 16)
     * untuk mata pelajaran yang sama dalam satu semester.
     */
    private function detectDuplicateElectives($dataSiswa, $pembelajaran): array
    {
        $pilihanByRombel = $pembelajaran
            ->filter(fn (Pembelajaran $item) => (int) ($item->rombongan_belajar?->jenis_rombel ?? 0) === 16)
            ->groupBy('rombongan_belajar_id');

        if ($pilihanByRombel->isEmpty()) {
            return [];
        }

        $duplicates = [];

        foreach ($dataSiswa as $siswa) {
            $rombelIds = $siswa->all_anggota_pilihan
                ->pluck('rombongan_belajar_id')
                ->filter()
                ->unique();

            if ($rombelIds->count() < 2) {
                continue;
            }

            $enrolledSubjects = $rombelIds
                ->flatMap(fn ($id) => $pilihanByRombel->get($id, collect()))
                ->groupBy(function (Pembelajaran $item): string {
                    $mapelId = trim((string) ($item->mata_pelajaran_id ?? ''));
                    if ($mapelId !== '') {
                        return 'id:' . $mapelId;
                    }

                    return 'name:' . mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $item->nama_mata_pelajaran)) ?? '');
                });

            foreach ($enrolledSubjects as $items) {
                if ($items->count() < 2) {
                    continue;
                }

                $first = $items->first();
                $duplicates[] = [
                    'peserta_didik_id' => $siswa->peserta_didik_id,
                    'nama_siswa' => $siswa->nama,
                    'mata_pelajaran_id' => $first->mata_pelajaran_id,
                    'nama_mata_pelajaran' => $first->nama_mata_pelajaran,
                    'rombongan_belajar' => $items->map(fn (Pembelajaran $p) => $p->rombongan_belajar?->nama ?? '-')->values()->all(),
                ];
            }
        }

        return $duplicates;
    }

    private function formatUnmappedReason($kelompokId, $noUrut): string
    {
        if (is_null($kelompokId) && is_null($noUrut)) {
            return 'Kelompok & No. Urut belum diisi';
        }
        if (is_null($kelompokId)) {
            return 'Kelompok belum diisi';
        }

        return 'No. Urut belum diisi';
    }
}
