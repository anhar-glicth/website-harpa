<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class SuperAdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && Auth::user()->isAdmin()) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'status'  => 'ERROR',
                'message' => 'Akses ditolak: Hanya Super Admin yang berhak mengakses fitur ini.',
            ], 403);
        }

        return redirect()->route('admin.dashboard')->with('error', 'Akses ditolak: Hanya Super Admin yang berhak mengakses halaman tersebut.');
    }
}
