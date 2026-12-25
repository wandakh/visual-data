<?php

namespace App\Http\Middleware;

use App\Services\AccessWindow;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * User biasa cuma boleh akses web ini di jam operasional (config/access.php).
 * Di luar jam itu, kecuali punya "akses lembur" aktif, mereka diarahkan ke
 * halaman /lembur agar tetap bisa mengajukan akses lembur. Admin bebas 24 jam.
 */
class RestrictAccessHours
{
    public function __construct(private readonly AccessWindow $accessWindow)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (!$user || $this->accessWindow->canAccessNow($user)) {
            return $next($request);
        }

        return redirect()->route('overtime.blocked');
    }
}
