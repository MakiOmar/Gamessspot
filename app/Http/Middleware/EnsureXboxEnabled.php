<?php

namespace App\Http\Middleware;

use App\Services\XboxOrderSaleService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureXboxEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! XboxOrderSaleService::enabled()) {
            abort(404);
        }

        return $next($request);
    }
}
