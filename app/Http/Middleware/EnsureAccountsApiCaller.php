<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Accounts /api is for POS and the storefront server only.
 * A shared header is used instead of client IPs: Cloudflare and Traefik
 * both rewrite the peer address, and POS calls this API on the Docker network
 * where there is no Cloudflare header to trust.
 */
class EnsureAccountsApiCaller
{
    public function handle(Request $request, Closure $next)
    {
        $secret = trim((string) config('api.caller_secret', ''));
        $enforced = $secret !== '' || app()->environment('production');

        if (! $enforced) {
            return $next($request);
        }

        $given = trim((string) $request->header('X-Accounts-Caller', ''));
        if ($secret === '' || $given === '' || ! hash_equals($secret, $given)) {
            abort(403, 'Forbidden');
        }

        return $next($request);
    }
}
