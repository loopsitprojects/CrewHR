<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Signs out anyone whose employee record was marked as resigned, including sessions that
 * were already open and sign-ins through Google.
 */
class EnsureEmployeeActive
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Auth::check() && Auth::user()->employee?->isResigned()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => 'This account has been deactivated.'], 403);
            }

            return redirect()->route('login')->withErrors(['login' => 'This account has been deactivated. Please contact HR.']);
        }

        return $next($request);
    }
}
