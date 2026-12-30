<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class UsiaSiswaService
{
    public const BATAS_USIA_TAHUN = 20;

    /**
     * Hitung daftar usia peserta didik aktif pada rombel reguler (jenis_rombel = 1).
     */
    public function hitung(
        string $sekolahId,
        string $semesterId,
        ?CarbonImmutable $refDate = null,
        array $filters = []
    ): array {
        $ref = ($refDate ?? CarbonImmutable::today())->startOfDay();
        $cutoff = $ref->subYears(self::BATAS_USIA_TAHUN)->format('Y-m-d');

        $rombelList = DB::table('rombongan_belajar')
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->whereNull('deleted_at')
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get(['rombongan_belajar_id', 'nama', 'tingkat']);

        $baseRows = $this->baseQuery($sekolahId, $semesterId)
            ->select([
                'pd.peserta_didik_id',
                'pd.nama',
                'pd.nisn',
                'pd.no_induk',
                'pd.jenis_kelamin',
                'pd.tempat_lahir',
                'pd.tanggal_lahir',
                'rb.rombongan_belajar_id',
                'rb.nama as nama_kelas',
                'rb.tingkat',
            ])
            ->get();

        $allMapped = $baseRows->map(fn ($row) => $this->mapRow($row, $ref, $cutoff));

        $totalSiswa = $allMapped->count();
        $totalOver20 = $allMapped->where('is_over_20', true)->count();
        $totalMissingDob = $allMapped->where('status', 'missing_dob')->count();
        $totalNormal = $totalSiswa - $totalOver20 - $totalMissingDob;

        $filtered = $this->applyFilters($allMapped, $filters);
        $sorted = $this->applySort($filtered, (string) ($filters['sort'] ?? 'usia_desc'));

        $perPage = max(1, min(200, (int) ($filters['per_page'] ?? 25)));
        $page = max(1, (int) ($filters['page'] ?? 1));
        $totalFiltered = $sorted->count();
        $lastPage = max(1, (int) ceil($totalFiltered / $perPage));
        $page = min($page, $lastPage);
        $items = $sorted->slice(($page - 1) * $perPage, $perPage)->values()->all();

        return [
            'summary' => [
                'total_siswa' => $totalSiswa,
                'total_over_20' => $totalOver20,
                'total_missing_dob' => $totalMissingDob,
                'total_normal' => $totalNormal,
                'batas_usia' => self::BATAS_USIA_TAHUN,
                'ref_date' => $ref->format('Y-m-d'),
                'cutoff_date' => $cutoff,
            ],
            'rombel' => $rombelList,
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalFiltered,
                'last_page' => $lastPage,
                'from' => $totalFiltered > 0 ? (($page - 1) * $perPage) + 1 : 0,
                'to' => min($totalFiltered, $page * $perPage),
            ],
        ];
    }

    /**
     * Hitung cepat jumlah peserta didik aktif dengan usia strictly > 20 tahun (untuk badge sidebar).
     */
    public function countOver20(
        string $sekolahId,
        string $semesterId,
        ?CarbonImmutable $refDate = null
    ): int {
        $ref = ($refDate ?? CarbonImmutable::today())->startOfDay();
        $cutoff = $ref->subYears(self::BATAS_USIA_TAHUN)->format('Y-m-d');

        return $this->baseQuery($sekolahId, $semesterId)
            ->whereNotNull('pd.tanggal_lahir')
            ->whereDate('pd.tanggal_lahir', '<', $cutoff)
            ->count();
    }

    private function baseQuery(string $sekolahId, string $semesterId)
    {
        return DB::table('anggota_rombel as ar')
            ->join('rombongan_belajar as rb', 'rb.rombongan_belajar_id', '=', 'ar.rombongan_belajar_id')
            ->join('peserta_didik as pd', 'pd.peserta_didik_id', '=', 'ar.peserta_didik_id')
            ->where('rb.sekolah_id', $sekolahId)
            ->where('rb.semester_id', $semesterId)
            ->where('rb.jenis_rombel', 1)
            ->whereNull('rb.deleted_at')
            ->whereNull('ar.deleted_at')
            ->whereNull('pd.deleted_at')
            ->whereNotExists(function ($query) use ($semesterId) {
                $query->select(DB::raw(1))
                    ->from('pd_keluar as pk')
                    ->whereColumn('pk.peserta_didik_id', 'pd.peserta_didik_id')
                    ->where('pk.semester_id', $semesterId);
            });
    }

    private function mapRow(object $row, CarbonImmutable $ref, string $cutoff): array
    {
        $rawDob = $row->tanggal_lahir ? substr((string) $row->tanggal_lahir, 0, 10) : null;
        $status = 'normal';
        $isOver20 = false;
        $usiaTahun = null;
        $usiaBulan = null;
        $usiaHariSisa = null;
        $usiaHariTotal = null;
        $usiaLabel = 'Tanggal lahir kosong';
        $tanggalLahirIndo = '-';

        if ($rawDob) {
            try {
                $dob = CarbonImmutable::createFromFormat('Y-m-d', $rawDob)->startOfDay();
                $tanggalLahirIndo = $dob->locale('id')->translatedFormat('d F Y');
                $diff = $dob->diff($ref);

                if ($dob->greaterThan($ref)) {
                    $usiaTahun = 0;
                    $usiaBulan = 0;
                    $usiaHariSisa = 0;
                    $usiaHariTotal = -1;
                    $usiaLabel = 'Tanggal lahir melebihi tanggal acuan';
                } else {
                    $usiaTahun = $diff->y;
                    $usiaBulan = $diff->m;
                    $usiaHariSisa = $diff->d;
                    $usiaHariTotal = (int) $dob->diffInDays($ref);
                    $usiaLabel = "{$usiaTahun} thn {$usiaBulan} bln {$usiaHariSisa} hr";
                    $isOver20 = $rawDob < $cutoff;
                    $status = $isOver20 ? 'over20' : 'normal';
                }
            } catch (\Throwable) {
                $status = 'missing_dob';
                $rawDob = null;
            }
        } else {
            $status = 'missing_dob';
        }

        $tempat = trim((string) ($row->tempat_lahir ?? ''));
        $ttl = $tempat !== '' && $tanggalLahirIndo !== '-'
            ? strtoupper($tempat) . ', ' . $tanggalLahirIndo
            : $tanggalLahirIndo;

        return [
            'peserta_didik_id' => (string) $row->peserta_didik_id,
            'nama' => strtoupper((string) $row->nama),
            'nisn' => $row->nisn ? (string) $row->nisn : '-',
            'no_induk' => $row->no_induk ? (string) $row->no_induk : '-',
            'jenis_kelamin' => $row->jenis_kelamin ? (string) $row->jenis_kelamin : '-',
            'jenis_kelamin_str' => $row->jenis_kelamin === 'L' ? 'Laki-laki' : ($row->jenis_kelamin === 'P' ? 'Perempuan' : '-'),
            'tempat_lahir' => $tempat !== '' ? strtoupper($tempat) : '-',
            'tanggal_lahir' => $rawDob,
            'tanggal_lahir_indo' => $tanggalLahirIndo,
            'ttl' => $ttl,
            'rombongan_belajar_id' => (string) $row->rombongan_belajar_id,
            'kelas' => (string) $row->nama_kelas,
            'tingkat' => $row->tingkat !== null ? (int) $row->tingkat : null,
            'usia_tahun' => $usiaTahun,
            'usia_bulan' => $usiaBulan,
            'usia_hari_sisa' => $usiaHariSisa,
            'usia_hari_total' => $usiaHariTotal,
            'usia_label' => $usiaLabel,
            'is_over_20' => $isOver20,
            'status' => $status,
        ];
    }

    private function applyFilters(Collection $rows, array $filters): Collection
    {
        $status = (string) ($filters['status'] ?? 'all');
        $tingkat = isset($filters['tingkat']) && $filters['tingkat'] !== '' ? (int) $filters['tingkat'] : null;
        $rombelId = trim((string) ($filters['rombongan_belajar_id'] ?? ''));
        $search = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        return $rows->filter(function (array $item) use ($status, $tingkat, $rombelId, $search) {
            if ($status === 'over20' && !$item['is_over_20']) {
                return false;
            }
            if ($status === 'missing_dob' && $item['status'] !== 'missing_dob') {
                return false;
            }
            if ($status === 'normal' && $item['status'] !== 'normal') {
                return false;
            }
            if ($tingkat !== null && $item['tingkat'] !== $tingkat) {
                return false;
            }
            if ($rombelId !== '' && $item['rombongan_belajar_id'] !== $rombelId) {
                return false;
            }
            if ($search !== '') {
                $haystack = mb_strtolower(implode(' ', [
                    $item['nama'],
                    $item['nisn'],
                    $item['no_induk'],
                    $item['kelas'],
                ]));
                if (!str_contains($haystack, $search)) {
                    return false;
                }
            }

            return true;
        })->values();
    }

    private function applySort(Collection $rows, string $sort): Collection
    {
        return match ($sort) {
            'nama_asc' => $rows->sortBy('nama')->values(),
            'kelas_asc' => $rows->sortBy([
                ['tingkat', 'asc'],
                ['kelas', 'asc'],
                ['nama', 'asc'],
            ])->values(),
            default => $rows->sortBy([
                fn (array $a, array $b) => ($b['usia_hari_total'] ?? -999999) <=> ($a['usia_hari_total'] ?? -999999),
                fn (array $a, array $b) => strcmp($a['nama'], $b['nama']),
            ])->values(),
        };
    }
}
