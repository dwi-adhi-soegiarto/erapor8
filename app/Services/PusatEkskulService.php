<?php

namespace App\Services;

use App\Models\NilaiEkstrakurikuler;
use Illuminate\Support\Facades\DB;

class PusatEkskulService
{
    public function summaryAndData(string $sekolahId, string $semesterId, array $filters = []): array
    {
        $ekskulId = trim((string) ($filters['ekstrakurikuler_id'] ?? ''));
        $rombelId = trim((string) ($filters['rombongan_belajar_id'] ?? ''));
        $status = trim((string) ($filters['status'] ?? 'semua'));
        $q = trim((string) ($filters['q'] ?? ''));
        $perPage = max(10, min(200, (int) ($filters['per_page'] ?? 25)));
        $page = max(1, (int) ($filters['page'] ?? 1));

        // Opsi ekskul pada semester & sekolah aktif
        $ekskulList = DB::table('ekstrakurikuler as e')
            ->join('rombongan_belajar as re', 're.rombongan_belajar_id', '=', 'e.rombongan_belajar_id')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'e.guru_id')
            ->where('re.sekolah_id', $sekolahId)
            ->where('re.semester_id', $semesterId)
            ->whereNull('e.deleted_at')
            ->whereNull('re.deleted_at')
            ->select([
                'e.ekstrakurikuler_id',
                'e.nama_ekskul',
                'e.rombongan_belajar_id as ekskul_rombel_id',
                'g.nama as pembina_nama',
            ])
            ->orderBy('e.nama_ekskul')
            ->get();

        // Opsi kelas reguler pada semester & sekolah aktif
        $rombelList = DB::table('rombongan_belajar')
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->whereNull('deleted_at')
            ->select(['rombongan_belajar_id', 'nama', 'tingkat'])
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get();

        // Peta kelas reguler per peserta_didik_id
        $kelasRegulerMap = DB::table('anggota_rombel as ar')
            ->join('rombongan_belajar as r', 'r.rombongan_belajar_id', '=', 'ar.rombongan_belajar_id')
            ->where('r.sekolah_id', $sekolahId)
            ->where('r.semester_id', $semesterId)
            ->where('r.jenis_rombel', 1)
            ->whereNull('ar.deleted_at')
            ->whereNull('r.deleted_at')
            ->select(['ar.peserta_didik_id', 'r.rombongan_belajar_id', 'r.nama'])
            ->get()
            ->keyBy('peserta_didik_id');

        // Ambil seluruh baris keanggotaan ekskul pada semester & sekolah aktif
        $allRows = DB::table('ekstrakurikuler as e')
            ->join('rombongan_belajar as re', 're.rombongan_belajar_id', '=', 'e.rombongan_belajar_id')
            ->join('anggota_rombel as ae', 'ae.rombongan_belajar_id', '=', 'e.rombongan_belajar_id')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'ae.peserta_didik_id')
            ->leftJoin('guru as g', 'g.guru_id', '=', 'e.guru_id')
            ->leftJoin('nilai_ekstrakurikuler as ne', function ($join) {
                $join->on('ne.anggota_rombel_id', '=', 'ae.anggota_rombel_id')
                    ->on('ne.ekstrakurikuler_id', '=', 'e.ekstrakurikuler_id')
                    ->whereNull('ne.deleted_at');
            })
            ->where('re.sekolah_id', $sekolahId)
            ->where('re.semester_id', $semesterId)
            ->whereNull('e.deleted_at')
            ->whereNull('re.deleted_at')
            ->whereNull('ae.deleted_at')
            ->whereNull('pd.deleted_at')
            ->select([
                'e.ekstrakurikuler_id',
                'e.nama_ekskul',
                'g.nama as pembina_nama',
                'ae.anggota_rombel_id',
                'pd.peserta_didik_id',
                'pd.nama as siswa_nama',
                'pd.nisn',
                'ne.nilai_ekstrakurikuler_id',
                'ne.nilai',
                'ne.deskripsi_ekskul',
            ])
            ->orderBy('e.nama_ekskul')
            ->orderBy('pd.nama')
            ->get()
            ->map(function ($row) use ($kelasRegulerMap) {
                $kelas = $kelasRegulerMap->get($row->peserta_didik_id);
                $sudah = $row->nilai !== null && trim((string) $row->nilai) !== '';

                return [
                    'ekstrakurikuler_id' => $row->ekstrakurikuler_id,
                    'nama_ekskul' => $row->nama_ekskul,
                    'pembina_nama' => $row->pembina_nama ?? '-',
                    'anggota_rombel_id' => $row->anggota_rombel_id,
                    'peserta_didik_id' => $row->peserta_didik_id,
                    'siswa_nama' => $row->siswa_nama,
                    'nisn' => $row->nisn ?? '',
                    'rombongan_belajar_id' => $kelas->rombongan_belajar_id ?? null,
                    'kelas_nama' => $kelas->nama ?? '-',
                    'nilai_ekstrakurikuler_id' => $row->nilai_ekstrakurikuler_id,
                    'nilai' => $sudah ? (int) $row->nilai : null,
                    'deskripsi_ekskul' => $row->deskripsi_ekskul ?? '',
                    'sudah_dinilai' => $sudah,
                ];
            });

        // Ringkasan per ekskul (sebelum filter status/pencarian, supaya overview akurat)
        $ringkasanPerEkskul = $ekskulList->map(function ($e) use ($allRows) {
            $items = $allRows->where('ekstrakurikuler_id', $e->ekstrakurikuler_id);
            $total = $items->count();
            $sudah = $items->where('sudah_dinilai', true)->count();

            return [
                'ekstrakurikuler_id' => $e->ekstrakurikuler_id,
                'nama_ekskul' => $e->nama_ekskul,
                'pembina_nama' => $e->pembina_nama ?? '-',
                'total_anggota' => $total,
                'sudah_dinilai' => $sudah,
                'belum_dinilai' => max(0, $total - $sudah),
                'persen' => $total > 0 ? round(($sudah / $total) * 100, 1) : 0.0,
            ];
        })->values()->all();

        // Filter baris detail
        $filtered = $allRows->filter(function ($row) use ($ekskulId, $rombelId, $status, $q) {
            if ($ekskulId !== '' && $row['ekstrakurikuler_id'] !== $ekskulId) {
                return false;
            }
            if ($rombelId !== '' && $row['rombongan_belajar_id'] !== $rombelId) {
                return false;
            }
            if ($status === 'sudah' && ! $row['sudah_dinilai']) {
                return false;
            }
            if ($status === 'belum' && $row['sudah_dinilai']) {
                return false;
            }
            if ($q !== '') {
                $needle = mb_strtolower($q);
                $haystack = mb_strtolower($row['siswa_nama'].' '.$row['nisn'].' '.$row['nama_ekskul'].' '.$row['kelas_nama']);
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }

            return true;
        })->values();

        $totalFiltered = $filtered->count();
        $totalKeanggotaan = $allRows->count();
        $totalSudah = $allRows->where('sudah_dinilai', true)->count();

        return [
            'summary' => [
                'total_ekskul' => $ekskulList->count(),
                'total_anggota' => $totalKeanggotaan,
                'sudah_dinilai' => $totalSudah,
                'belum_dinilai' => max(0, $totalKeanggotaan - $totalSudah),
                'persen' => $totalKeanggotaan > 0 ? round(($totalSudah / $totalKeanggotaan) * 100, 1) : 0.0,
            ],
            'ringkasan_ekskul' => $ringkasanPerEkskul,
            'filters' => [
                'ekskul' => $ekskulList->map(fn ($e) => [
                    'ekstrakurikuler_id' => $e->ekstrakurikuler_id,
                    'nama_ekskul' => $e->nama_ekskul,
                ])->values()->all(),
                'rombel' => $rombelList->map(fn ($r) => [
                    'rombongan_belajar_id' => $r->rombongan_belajar_id,
                    'nama' => $r->nama,
                ])->values()->all(),
            ],
            'items' => $filtered->forPage($page, $perPage)->values()->all(),
            'all_items' => $filtered->all(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $totalFiltered,
                'last_page' => max(1, (int) ceil($totalFiltered / $perPage)),
            ],
        ];
    }

    public function simpanNilai(string $sekolahId, string $ekstrakurikulerId, string $anggotaRombelId, mixed $nilai, ?string $deskripsi): array
    {
        $hasNilai = $nilai !== null && trim((string) $nilai) !== '';
        if (! $hasNilai) {
            NilaiEkstrakurikuler::query()
                ->where('anggota_rombel_id', $anggotaRombelId)
                ->where('ekstrakurikuler_id', $ekstrakurikulerId)
                ->delete();

            return [
                'ok' => true,
                'message' => 'Nilai ekstrakurikuler dihapus.',
                'action' => 'deleted',
            ];
        }

        if (! is_numeric($nilai) || (int) $nilai < 1 || (int) $nilai > 4) {
            return [
                'ok' => false,
                'message' => 'Predikat nilai ekskul harus angka 1–4.',
                'action' => 'invalid',
            ];
        }

        $record = NilaiEkstrakurikuler::updateOrCreate(
            [
                'anggota_rombel_id' => $anggotaRombelId,
                'sekolah_id' => $sekolahId,
                'ekstrakurikuler_id' => $ekstrakurikulerId,
            ],
            [
                'nilai' => (int) $nilai,
                'deskripsi_ekskul' => trim((string) ($deskripsi ?? '')),
                'last_sync' => now(),
            ]
        );

        return [
            'ok' => true,
            'message' => 'Nilai ekstrakurikuler berhasil disimpan.',
            'action' => 'saved',
            'data' => $record,
        ];
    }

    public function simpanNilaiBulk(
        string $sekolahId,
        array $items,
        bool $updateNilai,
        mixed $nilai,
        bool $updateDeskripsi,
        ?string $deskripsi
    ): array {
        if (empty($items)) {
            return [
                'ok' => false,
                'message' => 'Tidak ada siswa yang dipilih.',
            ];
        }

        if (! $updateNilai && ! $updateDeskripsi) {
            return [
                'ok' => false,
                'message' => 'Pilih minimal satu field yang akan diubah (Predikat atau Deskripsi).',
            ];
        }

        $hasNilai = $nilai !== null && trim((string) $nilai) !== '';
        if ($updateNilai && $hasNilai && (! is_numeric($nilai) || (int) $nilai < 1 || (int) $nilai > 4)) {
            return [
                'ok' => false,
                'message' => 'Predikat nilai ekskul harus angka 1–4.',
            ];
        }

        $saved = 0;
        $deleted = 0;
        $skipped = 0;
        $trimmedDeskripsi = trim((string) ($deskripsi ?? ''));

        DB::transaction(function () use (
            $sekolahId,
            $items,
            $updateNilai,
            $hasNilai,
            $nilai,
            $updateDeskripsi,
            $trimmedDeskripsi,
            &$saved,
            &$deleted,
            &$skipped
        ) {
            foreach ($items as $item) {
                $ekskulId = (string) ($item['ekstrakurikuler_id'] ?? '');
                $anggotaId = (string) ($item['anggota_rombel_id'] ?? '');
                if ($ekskulId === '' || $anggotaId === '') {
                    $skipped++;
                    continue;
                }

                if ($updateNilai && ! $hasNilai) {
                    $count = NilaiEkstrakurikuler::query()
                        ->where('anggota_rombel_id', $anggotaId)
                        ->where('ekstrakurikuler_id', $ekskulId)
                        ->delete();
                    if ($count > 0) {
                        $deleted++;
                    } else {
                        $skipped++;
                    }
                    continue;
                }

                $existing = NilaiEkstrakurikuler::query()
                    ->where('anggota_rombel_id', $anggotaId)
                    ->where('sekolah_id', $sekolahId)
                    ->where('ekstrakurikuler_id', $ekskulId)
                    ->first();

                if ($updateNilai && $hasNilai) {
                    $payload = [
                        'nilai' => (int) $nilai,
                        'last_sync' => now(),
                    ];
                    if ($updateDeskripsi) {
                        $payload['deskripsi_ekskul'] = $trimmedDeskripsi;
                    } elseif (! $existing) {
                        $payload['deskripsi_ekskul'] = '';
                    }

                    NilaiEkstrakurikuler::updateOrCreate(
                        [
                            'anggota_rombel_id' => $anggotaId,
                            'sekolah_id' => $sekolahId,
                            'ekstrakurikuler_id' => $ekskulId,
                        ],
                        $payload
                    );
                    $saved++;
                } elseif ($updateDeskripsi) {
                    if (! $existing) {
                        $skipped++;
                        continue;
                    }
                    $existing->deskripsi_ekskul = $trimmedDeskripsi;
                    $existing->last_sync = now();
                    $existing->save();
                    $saved++;
                }
            }
        });

        $parts = [];
        if ($saved > 0) {
            $parts[] = "{$saved} diperbarui";
        }
        if ($deleted > 0) {
            $parts[] = "{$deleted} dihapus";
        }
        if ($skipped > 0) {
            $parts[] = "{$skipped} dilewati";
        }

        return [
            'ok' => true,
            'message' => 'Bulk update selesai: '.(implode(', ', $parts) ?: 'tidak ada perubahan').'.',
            'saved' => $saved,
            'deleted' => $deleted,
            'skipped' => $skipped,
        ];
    }
}
