<?php

namespace App\Http\Controllers;

use App\Exports\PusatEkskulExport;
use App\Models\Semester;
use App\Services\PusatEkskulService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PusatEkskulController extends Controller
{
    public function __construct(
        private readonly PusatEkskulService $service,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $semesterId = (string) ($request->query('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));

        if (! $user || empty($user->sekolah_id) || ! $this->hasRole($user, ['admin', 'waka'], $semesterId)) {
            return response()->json(['message' => 'Akses ditolak.'], 403);
        }

        $sekolahId = (string) $user->sekolah_id;

        $data = $this->service->summaryAndData($sekolahId, $semesterId, [
            'ekstrakurikuler_id' => $request->query('ekstrakurikuler_id'),
            'rombongan_belajar_id' => $request->query('rombongan_belajar_id'),
            'status' => $request->query('status', 'semua'),
            'q' => $request->query('q'),
            'per_page' => $request->query('per_page', 25),
            'page' => $request->query('page', 1),
        ]);
        unset($data['all_items']);

        return response()->json($data);
    }

    public function simpan(Request $request): JsonResponse
    {
        $user = $request->user();
        $semesterId = (string) ($request->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));

        if (! $user || empty($user->sekolah_id) || ! $this->hasRole($user, ['admin'], $semesterId)) {
            return response()->json(['message' => 'Hanya Administrator yang dapat mengubah nilai ekstrakurikuler dari halaman ini.'], 403);
        }

        $validated = $request->validate([
            'ekstrakurikuler_id' => ['required', 'string'],
            'anggota_rombel_id' => ['required', 'string'],
            'nilai' => ['nullable'],
            'deskripsi_ekskul' => ['nullable', 'string', 'max:1000'],
            'sekolah_id' => ['nullable', 'string'],
        ]);

        $sekolahId = (string) $user->sekolah_id;
        $res = $this->service->simpanNilai(
            $sekolahId,
            $validated['ekstrakurikuler_id'],
            $validated['anggota_rombel_id'],
            $validated['nilai'] ?? null,
            $validated['deskripsi_ekskul'] ?? null,
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function simpanBulk(Request $request): JsonResponse
    {
        $user = $request->user();
        $semesterId = (string) ($request->input('semester_id') ?: Semester::where('periode_aktif', 1)->value('semester_id'));

        if (! $user || empty($user->sekolah_id) || ! $this->hasRole($user, ['admin'], $semesterId)) {
            return response()->json(['message' => 'Hanya Administrator yang dapat mengubah nilai ekstrakurikuler dari halaman ini.'], 403);
        }

        $validated = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.ekstrakurikuler_id' => ['required', 'string'],
            'items.*.anggota_rombel_id' => ['required', 'string'],
            'update_nilai' => ['required', 'boolean'],
            'nilai' => ['nullable'],
            'update_deskripsi' => ['required', 'boolean'],
            'deskripsi_ekskul' => ['nullable', 'string', 'max:1000'],
            'sekolah_id' => ['nullable', 'string'],
        ]);

        $sekolahId = (string) $user->sekolah_id;
        $res = $this->service->simpanNilaiBulk(
            $sekolahId,
            $validated['items'],
            (bool) $validated['update_nilai'],
            $validated['nilai'] ?? null,
            (bool) $validated['update_deskripsi'],
            $validated['deskripsi_ekskul'] ?? null,
        );

        return response()->json($res, $res['ok'] ? 200 : 422);
    }

    public function export(string $sekolah_id, string $semester_id): BinaryFileResponse
    {
        $data = $this->service->summaryAndData($sekolah_id, $semester_id);
        $semesterNama = (string) (Semester::where('semester_id', $semester_id)->value('nama') ?? $semester_id);

        return Excel::download(
            new PusatEkskulExport($data, $semesterNama),
            "pusat-nilai-ekskul-{$semester_id}.xlsx"
        );
    }

    private function hasRole($user, array $roles, string $semesterId): bool
    {
        if (! $user || empty($user->sekolah_id)) {
            return false;
        }
        $nama = Semester::where('semester_id', $semesterId)->value('nama');
        if ($nama && $user->hasRole($roles, $nama)) {
            return true;
        }

        $aktif = Semester::where('periode_aktif', 1)->value('nama');
        return (bool) ($aktif && $user->hasRole($roles, $aktif));
    }
}
