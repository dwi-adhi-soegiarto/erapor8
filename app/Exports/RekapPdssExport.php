<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/**
 * Excel PDSS 3-in-1 siap tempel:
 *  1. "Ringkasan Eligible" — Peringkat, NISN, NIPD, status, rata-rata per semester terpilih.
 *  2. "Smt 1" .. "Smt N" — 1 baris per siswa × kolom mapel semester tersebut (mudah disalin ke portal PDSS).
 *  3. "Matriks Siswa x Mapel" — long format lintas semester.
 */
class RekapPdssExport implements WithMultipleSheets
{
    public function __construct(
        private readonly array $hasil,
        private readonly mixed $sekolah,
    ) {}

    public function sheets(): array
    {
        $params = [
            'hasil' => $this->hasil,
            'sekolah' => $this->sekolah,
        ];

        $sheets = [
            new RekapEligibleSheet('Ringkasan Eligible', 'laporan.rekap_eligible_peringkat', $params, ['C', 'D']),
        ];

        foreach ($this->hasil['kolom'] ?? [] as $k) {
            $label = substr((string) ($k['label'] ?? $k['kunci']), 0, 31);
            $sheets[] = new RekapEligibleSheet(
                $label,
                'laporan.rekap_pdss_semester',
                [
                    'hasil' => $this->hasil,
                    'sekolah' => $this->sekolah,
                    'semesterKolom' => $k,
                ],
                ['B', 'C']
            );
        }

        $sheets[] = new RekapEligibleSheet('Matriks Siswa x Mapel', 'laporan.rekap_eligible_rincian', $params, ['C', 'D']);

        return $sheets;
    }
}
