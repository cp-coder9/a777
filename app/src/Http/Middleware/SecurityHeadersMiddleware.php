<?php
declare(strict_types=1);

namespace Architex\Http\Middleware;

use Architex\Http\Middleware;
use Architex\Http\Request;
use Architex\Http\Response;
use Closure;

final class SecurityHeadersMiddleware implements Middleware
{
    public function process(Request $request, Closure $next): Response
    {
        return $next($request)->withHeaders([
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; frame-src 'self'; object-src 'none'; base-uri 'self'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
            'Cache-Control' => 'no-store',
            // Module 9: browsers only honour this over HTTPS, so it is harmless on local http.
            'Strict-Transport-Security' => 'max-age=31536000',
        ]);
    }
}
