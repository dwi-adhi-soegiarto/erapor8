<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class KetidakhadiranExport implements FromView, WithTitle, ShouldAutoSize
{
    public function __construct(
        private readonly array $rombel,
        private readonly array $siswa,
        private readonly string $semesterNama,
    ) {}

    public function view(): View
    {
        return view('laporan.ketidakhadiran_template', [
            'rombel' => $this->rombel,
            'siswa' => $this->siswa,
            'semesterNama' => $this->semesterNama,
        ]);
    }

    public function title(): string
    {
        $clean = preg_replace('/[^A-Za-z0-9 _-]/', '', $this->rombel['nama'] ?? 'Ketidakhadiran') ?: 'Ketidakhadiran';

        return substr($clean, 0, 31);
    }
}
