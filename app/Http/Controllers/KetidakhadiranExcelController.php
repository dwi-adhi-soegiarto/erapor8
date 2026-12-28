<?php

namespace App\Http\Controllers;

use App\Exports\KetidakhadiranExport;
use App\Models\RombonganBelajar;
use App\Models\Semester;
use App\Services\KetidakhadiranExcelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class KetidakhadiranExcelController extends Controller
{
    public function __construct(
        private readonly KetidakhadiranExcelService $service,
    ) {}

    public function rombel(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }
        $semesterId = (string) ($request->query('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $sekolahId = (string) $user->sekolah_id;

        if (! $this->isAdminOrWaka($user, $semesterId)) {
            if (! $this->isWali($user, $semesterId)) {
                return response()->json(['message' => 'Akses ditolak.'], 403);
            }
            $list = $this->service->listRombel($sekolahId, $semesterId, $user?->guru_id);
        } else {
            $list = $this->service->listRombel($sekolahId, $semesterId);
        }

        return response()->json(['data' => $list]);
    }

    public function list(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }
        $semesterId = (string) ($request->query('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $sekolahId = (string) $user->sekolah_id;
        $rombonganBelajarId = (string) $request->query('rombongan_belajar_id');

        if (! $rombonganBelajarId || ! $this->canAccessRombel($user, $rombonganBelajarId, $sekolahId, $semesterId)) {
            return response()->json(['message' => 'Akses ditolak untuk rombel ini.'], 403);
        }

        return response()->json($this->service->listSiswa($rombonganBelajarId, $sekolahId, $semesterId));
    }

    public function import(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,xls', 'max:2048'],
            'rombongan_belajar_id' => ['required', 'string'],
            'semester_id' => ['nullable', 'string'],
            'sekolah_id' => ['nullable', 'string'],
            'preview' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();
        if (! $user || empty($user->sekolah_id)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }
        $semesterId = (string) ($request->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));
        $sekolahId = (string) $user->sekolah_id;
        $rombonganBelajarId = (string) $request->input('rombongan_belajar_id');

        if (! $this->canAccessRombel($user, $rombonganBelajarId, $sekolahId, $semesterId)) {
            return response()->json(['message' => 'Akses ditolak untuk rombel ini.'], 403);
        }

        $result = $this->service->parseAndImport(
            $request->file('file'),
            $rombonganBelajarId,
            $sekolahId,
            $semesterId,
            $request->boolean('preview')
        );

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function template(Request $request, string $rombongan_belajar_id, string $semester_id): BinaryFileResponse|JsonResponse
    {
        $rombel = RombonganBelajar::query()
            ->where('rombongan_belajar_id', $rombongan_belajar_id)
            ->where('semester_id', $semester_id)
            ->where('jenis_rombel', 1)
            ->first();

        if (! $rombel) {
            abort(404, 'Rombongan belajar tidak ditemukan.');
        }

        $data = $this->service->listSiswa($rombongan_belajar_id, $rombel->sekolah_id, $semester_id);
        $semesterNama = (string) (Semester::where('semester_id', $semester_id)->value('nama') ?? $semester_id);
        $safeNama = Str::slug($rombel->nama, '-') ?: 'rombel';
        $filename = "template-ketidakhadiran-{$safeNama}-{$semester_id}.xlsx";

        return Excel::download(
            new KetidakhadiranExport($data['rombel'], $data['siswa'], $semesterNama),
            $filename
        );
    }

    private function canAccessRombel($user, string $rombonganBelajarId, string $sekolahId, string $semesterId): bool
    {
        if (! $user || empty($user->sekolah_id)) {
            return false;
        }
        if ((string) $sekolahId !== (string) $user->sekolah_id) {
            return false;
        }
        if ($this->isAdminOrWaka($user, $semesterId)) {
            return true;
        }
        if (! $this->isWali($user, $semesterId) || ! $user->guru_id) {
            return false;
        }

        return RombonganBelajar::query()
            ->where('rombongan_belajar_id', $rombonganBelajarId)
            ->where('sekolah_id', $sekolahId)
            ->where('semester_id', $semesterId)
            ->where('jenis_rombel', 1)
            ->where('guru_id', $user->guru_id)
            ->exists();
    }

    private function isAdminOrWaka($user, string $semesterId): bool
    {
        if (! $user || empty($user->sekolah_id)) {
            return false;
        }
        $nama = Semester::where('semester_id', $semesterId)->value('nama');
        if ($nama && $user->hasRole(['admin', 'waka'], $nama)) {
            return true;
        }

        $aktif = Semester::where('periode_aktif', 1)->value('nama');
        return (bool) ($aktif && $user->hasRole(['admin', 'waka'], $aktif));
    }

    private function isWali($user, string $semesterId): bool
    {
        if (! $user || empty($user->sekolah_id)) {
            return false;
        }
        $nama = Semester::where('semester_id', $semesterId)->value('nama');
        if ($nama && $user->hasRole(['wali'], $nama)) {
            return true;
        }

        $aktif = Semester::where('periode_aktif', 1)->value('nama');
        return (bool) ($aktif && $user->hasRole(['wali'], $aktif));
    }
}
