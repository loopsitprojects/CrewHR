<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks the appraisal pages while a Super Admin has Performance switched off,
 * so hiding the sidebar section also closes direct links and bookmarks.
 */
class EnsurePerformanceEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (!Setting::isPerformanceModuleEnabled()) {
            abort(404);
        }

        return $next($request);
    }
}
