<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

class AuditAnomaliExport implements FromView, WithTitle, ShouldAutoSize
{
    public function __construct(
        private readonly array $hasil,
        private readonly mixed $sekolah,
    ) {}

    public function view(): View
    {
        return view('laporan.audit_anomali', [
            'hasil' => $this->hasil,
            'sekolah' => $this->sekolah,
        ]);
    }

    public function title(): string
    {
        return 'Audit Anomali';
    }
}
