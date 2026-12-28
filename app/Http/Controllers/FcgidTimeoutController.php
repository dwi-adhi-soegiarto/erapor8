<?php

namespace App\Http\Controllers;

use App\Services\FcgidTimeoutService;
use Illuminate\Http\Request;

class FcgidTimeoutController extends Controller
{
    private function authorizeAdmin(Request $request)
    {
        $user = $request->user();
        $semester = \App\Models\Semester::where('periode_aktif', 1)->first();
        if (!$user || empty($user->sekolah_id) || !$semester || !$user->hasRole('admin', $semester->nama)) {
            return response()->json(['message' => 'Hanya Administrator yang dapat mengelola konfigurasi Apache fcgid.'], 403);
        }

        return null;
    }

    public function status()
    {
        if ($denied = $this->authorizeAdmin(request())) {
            return $denied;
        }
        $service = new FcgidTimeoutService();

        return response()->json($service->getStatus());
    }

    public function update(Request $request)
    {
        if ($denied = $this->authorizeAdmin($request)) {
            return $denied;
        }
        $restore = filter_var($request->input('restore', false), FILTER_VALIDATE_BOOLEAN);
        $service = new FcgidTimeoutService();

        return response()->json($service->apply($restore));
    }
}
