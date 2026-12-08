<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();
        $nonce = Vite::cspNonce();
        $devScript = '';
        $devConnect = '';

        if (app()->isLocal() && Vite::isRunningHot()) {
            $url = parse_url(trim(file_get_contents(Vite::hotFile())));
            if (isset($url['scheme'], $url['host']) && in_array($url['scheme'], ['http', 'https'], true)) {
                $host = $url['host'].(isset($url['port']) ? ':'.$url['port'] : '');
                $origin = $url['scheme'].'://'.$host;
                $socket = ($url['scheme'] === 'https' ? 'wss' : 'ws').'://'.$host;
                $devScript = ' '.$origin;
                $devConnect = ' '.$origin.' '.$socket;
            }
        }

        $response = $next($request);
        $response->headers->set('Content-Security-Policy', implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'{$devScript}",
            "style-src 'self' 'unsafe-inline' https://fonts.bunny.net{$devScript}",
            "font-src 'self' data: https://fonts.bunny.net{$devScript}",
            "img-src 'self' data: blob:{$devScript}",
            "connect-src 'self'{$devConnect}",
            "object-src 'none'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]));
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if (app()->isProduction()) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        return $response;
    }
}
