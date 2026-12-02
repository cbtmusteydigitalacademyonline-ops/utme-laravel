<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

class ConfigController extends Controller
{
    // GET /api/config : public settings the app needs before login
    public function show(): JsonResponse
    {
        return response()->json([
            // only offered when the server can also check the answer
            'turnstileSiteKey' => config('security.turnstile_secret') ? config('security.turnstile_site_key') : null,
            // shown on the landing page
            'freeLimit' => (int) config('billing.free_daily_limit', 2),
            'plans' => collect(config('billing.plans', []))->map(fn ($p, $id) => [
                'id' => $id, 'name' => $p['name'], 'days' => $p['days'], 'amount' => $p['amount'],
            ])->values(),
        ]);
    }
}
