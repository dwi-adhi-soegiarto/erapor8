<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class DapodikSnapshotService
{
    /**
     * Simpan snapshot nilai yang dikirim ke Dapodik secara fail-safe.
     * Kompatibel PostgreSQL 9.2+ (tanpa ON CONFLICT) dan SQLite.
     */
    public function recordBatch(
        string $sekolahId,
        string $semesterId,
        string $rombonganBelajarId,
        ?string $pembelajaranId,
        string $idEvaluasi,
        array $items,
        ?string $sentBy = null,
    ): void {
        if (empty($items)) {
            return;
        }

        try {
            if (!Schema::hasTable('dapodik_kirim_snapshot')) {
                return;
            }

            $now = Carbon::now();
            foreach ($items as $item) {
                $anggotaRombelId = $item['anggota_rombel_id'] ?? null;
                if (!$anggotaRombelId) {
                    continue;
                }

                $nilaiVal = isset($item['nilai_kognitif_angka']) && is_numeric($item['nilai_kognitif_angka'])
                    ? (float) $item['nilai_kognitif_angka']
                    : null;

                $existing = DB::table('dapodik_kirim_snapshot')
                    ->where('id_evaluasi', $idEvaluasi)
                    ->where('anggota_rombel_id', $anggotaRombelId)
                    ->first(['id']);

                $payload = [
                    'sekolah_id' => $sekolahId,
                    'semester_id' => $semesterId,
                    'rombongan_belajar_id' => $rombonganBelajarId,
                    'pembelajaran_id' => $pembelajaranId,
                    'nilai_akhir_id' => $item['nilai_id'] ?? null,
                    'nilai_terkirim' => $nilaiVal,
                    'sent_at' => $now,
                    'sent_by' => $sentBy,
                ];

                if ($existing) {
                    DB::table('dapodik_kirim_snapshot')
                        ->where('id', $existing->id)
                        ->update($payload);
                } else {
                    DB::table('dapodik_kirim_snapshot')->insert(array_merge($payload, [
                        'id_evaluasi' => $idEvaluasi,
                        'anggota_rombel_id' => $anggotaRombelId,
                    ]));
                }
            }
        } catch (\Throwable $e) {
            Log::warning('DapodikSnapshotService::recordBatch gagal', [
                'id_evaluasi' => $idEvaluasi,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Ringkasan perubahan nilai pasca-kirim per rombel pada semester aktif.
     */
    public function summaryByRombel(string $sekolahId, string $semesterId): array
    {
        if (!Schema::hasTable('dapodik_kirim_snapshot')) {
            return [
                'data' => [],
                'table_ready' => false,
            ];
        }

        $snapshots = DB::table('dapodik_kirim_snapshot')
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->get([
                'rombongan_belajar_id',
                'pembelajaran_id',
                'anggota_rombel_id',
                'nilai_akhir_id',
                'nilai_terkirim',
                'sent_at',
                'sent_by',
            ]);

        if ($snapshots->isEmpty()) {
            return [
                'data' => [],
                'table_ready' => true,
            ];
        }

        $rombelIds = $snapshots->pluck('rombongan_belajar_id')->filter()->unique()->values()->all();
        $rombelMap = !empty($rombelIds)
            ? DB::table('rombongan_belajar')
                ->whereIn('rombongan_belajar_id', $rombelIds)
                ->whereNull('deleted_at')
                ->pluck('nama', 'rombongan_belajar_id')
                ->all()
            : [];

        $snapshots = $snapshots->filter(fn ($snap) => array_key_exists($snap->rombongan_belajar_id, $rombelMap));
        if ($snapshots->isEmpty()) {
            return [
                'data' => [],
                'table_ready' => true,
            ];
        }

        $arIds = $snapshots->pluck('anggota_rombel_id')->unique()->values()->all();
        $pembIds = $snapshots->pluck('pembelajaran_id')->filter()->unique()->values()->all();

        $currentMap = [];
        if (!empty($arIds) && !empty($pembIds)) {
            $currentRows = DB::table('nilai_akhir')
                ->whereIn('anggota_rombel_id', $arIds)
                ->whereIn('pembelajaran_id', $pembIds)
                ->whereIn('kompetensi_id', [1, 4])
                ->whereNull('deleted_at')
                ->get(['nilai_akhir_id', 'pembelajaran_id', 'anggota_rombel_id', 'nilai']);

            foreach ($currentRows as $row) {
                $currentMap[$row->pembelajaran_id.'|'.$row->anggota_rombel_id] = is_numeric($row->nilai)
                    ? (float) $row->nilai
                    : null;
            }
        }

        $grouped = [];
        foreach ($snapshots as $snap) {
            $rid = $snap->rombongan_belajar_id;
            if (!isset($grouped[$rid])) {
                $grouped[$rid] = [
                    'rombongan_belajar_id' => $rid,
                    'nama_rombel' => $rombelMap[$rid],
                    'total_snapshot' => 0,
                    'jumlah_berubah' => 0,
                    'last_sent_at' => null,
                    'last_sent_by' => null,
                ];
            }

            $grouped[$rid]['total_snapshot']++;
            if (!$grouped[$rid]['last_sent_at'] || (string) $snap->sent_at > $grouped[$rid]['last_sent_at']) {
                $grouped[$rid]['last_sent_at'] = (string) $snap->sent_at;
                $grouped[$rid]['last_sent_by'] = $snap->sent_by;
            }

            $key = $snap->pembelajaran_id.'|'.$snap->anggota_rombel_id;
            if (array_key_exists($key, $currentMap)) {
                $sekarang = $currentMap[$key];
                $terkirim = $snap->nilai_terkirim !== null ? (float) $snap->nilai_terkirim : null;
                if ($sekarang !== $terkirim) {
                    $grouped[$rid]['jumlah_berubah']++;
                }
            }
        }

        $result = array_values($grouped);
        usort($result, function ($a, $b) {
            if ($b['jumlah_berubah'] !== $a['jumlah_berubah']) {
                return $b['jumlah_berubah'] <=> $a['jumlah_berubah'];
            }

            return strcmp((string) $a['nama_rombel'], (string) $b['nama_rombel']);
        });

        return [
            'data' => $result,
            'table_ready' => true,
        ];
    }

    /**
     * Rincian perubahan nilai (lama -> baru) untuk 1 rombel.
     */
    public function diffByRombel(string $sekolahId, string $semesterId, string $rombonganBelajarId): array
    {
        if (!Schema::hasTable('dapodik_kirim_snapshot')) {
            return [];
        }

        $snapshots = DB::table('dapodik_kirim_snapshot')
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->get([
                'pembelajaran_id',
                'anggota_rombel_id',
                'nilai_terkirim',
                'sent_at',
            ]);

        if ($snapshots->isEmpty()) {
            return [];
        }

        $arIds = $snapshots->pluck('anggota_rombel_id')->filter()->unique()->values()->all();
        $pembIds = $snapshots->pluck('pembelajaran_id')->filter()->unique()->values()->all();

        $mapelMap = !empty($pembIds)
            ? DB::table('pembelajaran')
                ->whereIn('pembelajaran_id', $pembIds)
                ->pluck('nama_mata_pelajaran', 'pembelajaran_id')
                ->all()
            : [];

        $siswaMap = [];
        if (!empty($arIds)) {
            $siswaRows = DB::table('anggota_rombel as a')
                ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'a.peserta_didik_id')
                ->whereIn('a.anggota_rombel_id', $arIds)
                ->get(['a.anggota_rombel_id', 'pd.nama as nama_siswa', 'pd.nisn']);

            foreach ($siswaRows as $row) {
                $siswaMap[$row->anggota_rombel_id] = [
                    'nama_siswa' => $row->nama_siswa,
                    'nisn' => $row->nisn,
                ];
            }
        }

        $currentMap = [];
        if (!empty($arIds) && !empty($pembIds)) {
            $currentRows = DB::table('nilai_akhir')
                ->whereIn('anggota_rombel_id', $arIds)
                ->whereIn('pembelajaran_id', $pembIds)
                ->whereIn('kompetensi_id', [1, 4])
                ->whereNull('deleted_at')
                ->get(['pembelajaran_id', 'anggota_rombel_id', 'nilai']);

            foreach ($currentRows as $row) {
                $currentMap[$row->pembelajaran_id.'|'.$row->anggota_rombel_id] = is_numeric($row->nilai)
                    ? (float) $row->nilai
                    : null;
            }
        }

        $diffs = [];
        foreach ($snapshots as $snap) {
            if (!array_key_exists($snap->anggota_rombel_id, $siswaMap)) {
                continue;
            }

            $key = $snap->pembelajaran_id.'|'.$snap->anggota_rombel_id;
            if (!array_key_exists($key, $currentMap)) {
                continue;
            }

            $sekarang = $currentMap[$key];
            $terkirim = $snap->nilai_terkirim !== null ? (float) $snap->nilai_terkirim : null;
            if ($sekarang !== $terkirim) {
                $siswa = $siswaMap[$snap->anggota_rombel_id];
                $diffs[] = [
                    'nama_siswa' => $siswa['nama_siswa'],
                    'nisn' => $siswa['nisn'],
                    'nama_mapel' => $mapelMap[$snap->pembelajaran_id] ?? '-',
                    'nilai_lama' => $terkirim,
                    'nilai_baru' => $sekarang,
                    'sent_at' => $snap->sent_at ? (string) $snap->sent_at : null,
                ];
            }
        }

        usort($diffs, function ($a, $b) {
            $cmp = strcmp((string) $a['nama_mapel'], (string) $b['nama_mapel']);
            if ($cmp !== 0) {
                return $cmp;
            }

            return strcmp((string) $a['nama_siswa'], (string) $b['nama_siswa']);
        });

        return $diffs;
    }
}
