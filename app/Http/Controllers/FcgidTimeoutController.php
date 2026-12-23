<?php

namespace App\Http\Controllers;

use App\Services\FcgidTimeoutService;
use Illuminate\Http\Request;

class FcgidTimeoutController extends Controller
{
    public function status()
    {
        $service = new FcgidTimeoutService();

        return response()->json($service->getStatus());
    }

    public function update(Request $request)
    {
        $restore = filter_var($request->input('restore', false), FILTER_VALIDATE_BOOLEAN);
        $service = new FcgidTimeoutService();

        return response()->json($service->apply($restore));
    }
}
