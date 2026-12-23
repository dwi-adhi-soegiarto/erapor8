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

        $snapshots = DB::table('dapodik_kirim_snapshot as s')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 's.rombongan_belajar_id')
            ->where('s.sekolah_id', $sekolahId)
            ->where('s.semester_id', $semesterId)
            ->whereNull('r.deleted_at')
            ->get([
                's.rombongan_belajar_id',
                'r.nama as nama_rombel',
                's.pembelajaran_id',
                's.anggota_rombel_id',
                's.nilai_akhir_id',
                's.nilai_terkirim',
                's.sent_at',
                's.sent_by',
            ]);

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
                    'nama_rombel' => $snap->nama_rombel,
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

        $snapshots = DB::table('dapodik_kirim_snapshot as s')
            ->leftJoin('pembelajaran as p', 'p.pembelajaran_id', '=', 's.pembelajaran_id')
            ->join('anggota_rombel as a', 'a.anggota_rombel_id', '=', 's.anggota_rombel_id')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'a.peserta_didik_id')
            ->where('s.sekolah_id', $sekolahId)
            ->where('s.semester_id', $semesterId)
            ->where('s.rombongan_belajar_id', $rombonganBelajarId)
            ->get([
                's.pembelajaran_id',
                'p.nama_mata_pelajaran',
                's.anggota_rombel_id',
                'pd.nama as nama_siswa',
                'pd.nisn',
                's.nilai_terkirim',
                's.sent_at',
            ]);

        if ($snapshots->isEmpty()) {
            return [];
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
                ->get(['pembelajaran_id', 'anggota_rombel_id', 'nilai']);

            foreach ($currentRows as $row) {
                $currentMap[$row->pembelajaran_id.'|'.$row->anggota_rombel_id] = is_numeric($row->nilai)
                    ? (float) $row->nilai
                    : null;
            }
        }

        $diffs = [];
        foreach ($snapshots as $snap) {
            $key = $snap->pembelajaran_id.'|'.$snap->anggota_rombel_id;
            if (!array_key_exists($key, $currentMap)) {
                continue;
            }

            $sekarang = $currentMap[$key];
            $terkirim = $snap->nilai_terkirim !== null ? (float) $snap->nilai_terkirim : null;
            if ($sekarang !== $terkirim) {
                $diffs[] = [
                    'nama_siswa' => $snap->nama_siswa,
                    'nisn' => $snap->nisn,
                    'nama_mapel' => $snap->nama_mata_pelajaran ?? '-',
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
