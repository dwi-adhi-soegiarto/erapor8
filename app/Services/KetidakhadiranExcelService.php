<?php

namespace App\Services;

use App\Models\Absensi;
use App\Models\AnggotaRombel;
use App\Models\PesertaDidik;
use App\Models\RombonganBelajar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

class KetidakhadiranExcelService
{
    public function listRombel(string $sekolahId, string $semesterId, ?string $guruId = null): Collection
    {
        return RombonganBelajar::query()
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->when($guruId, fn ($q) => $q->where('guru_id', $guruId))
            ->with(['wali_kelas' => fn ($q) => $q->select('guru_id', 'nama', 'gelar_depan', 'gelar_belakang')])
            ->withCount('anggota_rombel')
            ->orderBy('tingkat')
            ->orderBy('nama')
            ->get()
            ->map(fn ($r) => [
                'rombongan_belajar_id' => $r->rombongan_belajar_id,
                'nama' => $r->nama,
                'tingkat' => $r->tingkat,
                'guru_id' => $r->guru_id,
                'wali_kelas' => $r->wali_kelas?->nama_lengkap ?? $r->wali_kelas?->nama ?? '-',
                'jumlah_siswa' => (int) ($r->anggota_rombel_count ?? 0),
            ])
            ->values();
    }

    public function listSiswa(string $rombonganBelajarId, string $sekolahId, string $semesterId): array
    {
        $rombel = RombonganBelajar::query()
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->first();

        if (! $rombel) {
            return ['rombel' => null, 'siswa' => []];
        }

        $siswa = PesertaDidik::query()
            ->withWhereHas('anggota_rombel', function ($query) use ($rombonganBelajarId) {
                $query->where('rombongan_belajar_id', $rombonganBelajarId)
                    ->with(['absensi']);
            })
            ->orderByRaw('LOWER(nama) ASC')
            ->get()
            ->map(fn ($pd) => [
                'peserta_didik_id' => $pd->peserta_didik_id,
                'anggota_rombel_id' => $pd->anggota_rombel?->anggota_rombel_id,
                'nisn' => $pd->nisn ?? '',
                'no_induk' => $pd->no_induk ?? '',
                'nama' => $pd->nama,
                'sakit' => (int) ($pd->anggota_rombel?->absensi?->sakit ?? 0),
                'izin' => (int) ($pd->anggota_rombel?->absensi?->izin ?? 0),
                'alpa' => (int) ($pd->anggota_rombel?->absensi?->alpa ?? 0),
                'terlambat' => (int) ($pd->anggota_rombel?->absensi?->terlambat ?? 0),
            ])
            ->values()
            ->all();

        return [
            'rombel' => [
                'rombongan_belajar_id' => $rombel->rombongan_belajar_id,
                'nama' => $rombel->nama,
                'tingkat' => $rombel->tingkat,
                'guru_id' => $rombel->guru_id,
                'semester_id' => $rombel->semester_id,
            ],
            'siswa' => $siswa,
        ];
    }

    public function parseAndImport(
        UploadedFile|string $file,
        string $rombonganBelajarId,
        string $sekolahId,
        string $semesterId,
        bool $preview = false
    ): array {
        $rombel = RombonganBelajar::query()
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->first();

        if (! $rombel) {
            return [
                'ok' => false,
                'message' => 'Rombongan belajar tidak ditemukan untuk sekolah dan semester ini.',
                'rows' => [],
                'errors' => [['row' => 0, 'message' => 'Rombongan belajar tidak valid.']],
                'total_valid' => 0,
                'saved' => 0,
            ];
        }

        $path = $file instanceof UploadedFile ? $file->getRealPath() : $file;
        try {
            $spreadsheet = IOFactory::load($path);
            $sheet = $spreadsheet->getActiveSheet();
            $sheetRows = $sheet->toArray(null, true, true, true);
        } catch (Throwable $e) {
            return [
                'ok' => false,
                'message' => 'Berkas Excel tidak dapat dibaca: '.$e->getMessage(),
                'rows' => [],
                'errors' => [['row' => 0, 'message' => 'Format berkas Excel tidak valid.']],
                'total_valid' => 0,
                'saved' => 0,
            ];
        }

        // Cari baris header (mengandung ANGGOTA_ROMBEL_ID atau SAKIT/IZIN/ALPA)
        $headerRowIndex = null;
        $colMap = [];
        foreach ($sheetRows as $rowIdx => $cols) {
            $normalized = [];
            foreach ($cols as $colLetter => $value) {
                $key = strtoupper(trim((string) $value));
                $key = preg_replace('/\s+/', '_', $key) ?? '';
                if ($key !== '') {
                    $normalized[$key] = $colLetter;
                }
            }
            if (isset($normalized['SAKIT']) && isset($normalized['IZIN']) && isset($normalized['ALPA']) && isset($normalized['ANGGOTA_ROMBEL_ID'])) {
                $headerRowIndex = $rowIdx;
                $colMap = $normalized;
                break;
            }
        }

        if ($headerRowIndex === null) {
            return [
                'ok' => false,
                'message' => 'Header template tidak dikenali. Gunakan berkas dari tombol Unduh Template Excel.',
                'rows' => [],
                'errors' => [['row' => 0, 'message' => 'Kolom wajib: SAKIT, IZIN, ALPA, ANGGOTA_ROMBEL_ID.']],
                'total_valid' => 0,
                'saved' => 0,
            ];
        }

        $validAnggota = AnggotaRombel::query()
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->pluck('peserta_didik_id', 'anggota_rombel_id')
            ->all();

        $hasTerlambatCol = isset($colMap['TERLAMBAT']);
        $parsedRows = [];
        $errors = [];

        foreach ($sheetRows as $rowIdx => $cols) {
            if ($rowIdx <= $headerRowIndex) {
                continue;
            }

            $anggotaId = trim((string) ($cols[$colMap['ANGGOTA_ROMBEL_ID']] ?? ''));
            $nama = trim((string) ($cols[$colMap['NAMA_PESERTA_DIDIK'] ?? ''] ?? ($cols[$colMap['NAMA'] ?? ''] ?? '')));
            $nisn = trim((string) ($cols[$colMap['NISN'] ?? ''] ?? ''));

            // Lewati baris kosong di akhir sheet
            if ($anggotaId === '' && $nama === '' && $nisn === '') {
                continue;
            }

            if (! Str::isUuid($anggotaId)) {
                $errors[] = [
                    'row' => $rowIdx,
                    'nama' => $nama,
                    'message' => "ANGGOTA_ROMBEL_ID tidak valid ({$anggotaId}).",
                ];
                continue;
            }

            if (! array_key_exists($anggotaId, $validAnggota)) {
                $errors[] = [
                    'row' => $rowIdx,
                    'nama' => $nama,
                    'message' => 'Siswa bukan anggota aktif rombel ini.',
                ];
                continue;
            }

            $sakit = $this->parseAngka($cols[$colMap['SAKIT']] ?? null);
            $izin = $this->parseAngka($cols[$colMap['IZIN']] ?? null);
            $alpa = $this->parseAngka($cols[$colMap['ALPA']] ?? null);
            $terlambat = $hasTerlambatCol ? $this->parseAngka($cols[$colMap['TERLAMBAT']] ?? null) : null;

            $rowErrors = [];
            if ($sakit === null) {
                $rowErrors[] = 'Sakit harus angka bulat 0-366';
            }
            if ($izin === null) {
                $rowErrors[] = 'Izin harus angka bulat 0-366';
            }
            if ($alpa === null) {
                $rowErrors[] = 'Alpa harus angka bulat 0-366';
            }
            if ($hasTerlambatCol && $terlambat === null) {
                $rowErrors[] = 'Terlambat harus angka bulat 0-366';
            }

            if ($rowErrors) {
                $errors[] = [
                    'row' => $rowIdx,
                    'nama' => $nama,
                    'message' => implode('; ', $rowErrors).'.',
                ];
                continue;
            }

            $parsedRows[] = [
                'row' => $rowIdx,
                'anggota_rombel_id' => $anggotaId,
                'nisn' => $nisn,
                'nama' => $nama,
                'sakit' => $sakit,
                'izin' => $izin,
                'alpa' => $alpa,
                'terlambat' => $hasTerlambatCol ? $terlambat : null,
            ];
        }

        if (! empty($errors)) {
            return [
                'ok' => false,
                'message' => count($errors).' baris tidak valid. Tidak ada data yang disimpan.',
                'rows' => $parsedRows,
                'errors' => $errors,
                'total_valid' => count($parsedRows),
                'saved' => 0,
            ];
        }

        if (empty($parsedRows)) {
            return [
                'ok' => false,
                'message' => 'Tidak ditemukan baris data siswa pada berkas Excel.',
                'rows' => [],
                'errors' => [['row' => 0, 'message' => 'Berkas kosong.']],
                'total_valid' => 0,
                'saved' => 0,
            ];
        }

        $saved = 0;
        if (! $preview) {
            DB::transaction(function () use ($parsedRows, $sekolahId, $hasTerlambatCol, &$saved) {
                foreach ($parsedRows as $row) {
                    $payload = [
                        'sekolah_id' => $sekolahId,
                        'sakit' => $row['sakit'],
                        'izin' => $row['izin'],
                        'alpa' => $row['alpa'],
                        'last_sync' => now(),
                    ];
                    if ($hasTerlambatCol) {
                        $payload['terlambat'] = $row['terlambat'];
                    }
                    Absensi::updateOrCreate(
                        ['anggota_rombel_id' => $row['anggota_rombel_id']],
                        $payload
                    );
                    $saved++;
                }
            });
        }

        return [
            'ok' => true,
            'message' => $preview
                ? count($parsedRows).' baris valid siap diimpor.'
                : $saved.' data ketidakhadiran berhasil disimpan.',
            'rows' => $parsedRows,
            'errors' => [],
            'total_valid' => count($parsedRows),
            'saved' => $saved,
            'preview' => $preview,
        ];
    }

    private function parseAngka(mixed $value): ?int
    {
        if (is_null($value) || trim((string) $value) === '') {
            return 0;
        }
        if (! is_numeric($value)) {
            return null;
        }
        $num = (float) $value;
        if ($num < 0 || $num > 366) {
            return null;
        }

        return (int) round($num);
    }
}
