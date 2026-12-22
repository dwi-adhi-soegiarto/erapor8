<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;

class PusatEkskulExport implements WithMultipleSheets
{
    public function __construct(
        private readonly array $payload,
        private readonly string $semesterNama,
    ) {}

    public function sheets(): array
    {
        return [
            new class($this->payload['ringkasan_ekskul'] ?? [], $this->payload['summary'] ?? [], $this->semesterNama) implements FromView, WithTitle, ShouldAutoSize
            {
                public function __construct(
                    private readonly array $ringkasan,
                    private readonly array $summary,
                    private readonly string $semesterNama,
                ) {}

                public function view(): View
                {
                    return view('laporan.pusat_ekskul_ringkasan', [
                        'ringkasan' => $this->ringkasan,
                        'summary' => $this->summary,
                        'semesterNama' => $this->semesterNama,
                    ]);
                }

                public function title(): string
                {
                    return 'Ringkasan';
                }
            },
            new class($this->payload['all_items'] ?? [], $this->semesterNama) implements FromView, WithTitle, ShouldAutoSize
            {
                public function __construct(
                    private readonly array $items,
                    private readonly string $semesterNama,
                ) {}

                public function view(): View
                {
                    return view('laporan.pusat_ekskul_detail', [
                        'items' => $this->items,
                        'semesterNama' => $this->semesterNama,
                    ]);
                }

                public function title(): string
                {
                    return 'Detail Siswa';
                }
            },
        ];
    }
}
