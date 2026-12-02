<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class MenuAccessMiddleware
{
    public function handle(Request $request, Closure $next, string ...$menuKeys): Response
    {
        $user = Auth::user();
        if ($user) {
            foreach ($menuKeys as $menuKey) {
                if ($user->canAccessMenu($menuKey)) {
                    return $next($request);
                }
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Anda tidak memiliki izin untuk mengakses fitur ini.',
            ], 403);
        }

        return redirect()->route('admin.dashboard')
            ->with('error', 'Akses ditolak: Anda tidak memiliki izin untuk mengakses halaman tersebut.');
    }
}
