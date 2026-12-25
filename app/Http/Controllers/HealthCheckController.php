<?php

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * Endpoint health check stateless (/health) untuk platform PaaS.
 * Menggunakan invokable controller (bukan closure) agar `route:cache` bisa aktif.
 */
class HealthCheckController extends Controller
{
    public function __invoke(): Response
    {
        return response('ok', 200);
    }
}
