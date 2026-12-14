<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Config;

/** Antete HTTP de securitate (OWASP A02/A05), aplicate tuturor răspunsurilor. */
final class SecurityHeaders
{
    public const string CSP = "default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; "
        . "connect-src 'self'; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'";

    public function __construct(private readonly Config $config) {}

    public function aplica(Response $raspuns, Request $cerere): Response
    {
        $raspuns = $raspuns
            ->cuAntetImplicit('Content-Security-Policy', self::CSP)
            ->cuAntetImplicit('X-Content-Type-Options', 'nosniff')
            ->cuAntetImplicit('X-Frame-Options', 'DENY')
            ->cuAntetImplicit('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->cuAntetImplicit('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()')
            ->cuAntetImplicit('Cross-Origin-Opener-Policy', 'same-origin')
            ->cuAntetImplicit('Cross-Origin-Resource-Policy', 'same-origin');

        if ($cerere->esteSecurizat() && $this->config->esteProductie()) {
            $raspuns = $raspuns->cuAntetImplicit('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        if ($cerere->utilizator !== null || $cerere->esteApi()) {
            $raspuns = $raspuns->cuAntetImplicit('Cache-Control', 'no-store');
        }

        return $raspuns;
    }

    /** CORS cu listă albă de origini (nu „*”). */
    public function cors(Response $raspuns, Request $cerere): Response
    {
        $origine = $cerere->antet('Origin');
        if ($origine === null || !in_array($origine, $this->config->lista('CORS_ORIGINS'), true)) {
            return $raspuns;
        }

        return $raspuns
            ->cuAntet('Access-Control-Allow-Origin', $origine)
            ->cuAntet('Vary', 'Origin')
            ->cuAntet('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS')
            ->cuAntet('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->cuAntet('Access-Control-Max-Age', '600');
    }
}
