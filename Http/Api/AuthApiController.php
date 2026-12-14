<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Core\Validator;
use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;
use App\Service\TokenService;

final class AuthApiController
{
    public function __construct(private readonly AuthService $auth, private readonly TokenService $tokenuri) {}

    /** Schimbă e-mailul și parola cu un token Bearer. Limitat la 5 încercări eșuate / 15 minute (429 + Retry-After). */
    public function autentificare(Request $cerere): Response
    {
        $date = $cerere->json();
        $v = new Validator($date);
        $email = $v->sir('email', 'E-mailul', 3, 190);
        $parola = is_string($date['parola'] ?? null) ? $date['parola'] : null;
        if ($parola === null || $parola === '') {
            $v->eroare('parola', 'Parola este obligatorie.');
        }
        $zile = $v->intreg('zile', 'Valabilitatea', 1, 365);
        $v->arunca();

        $utilizator = $this->auth->autentifica((string) $email, (string) $parola, $cerere->ip());
        if ($utilizator === null) {
            return Response::json(
                ['eroare' => ['cod' => 401, 'mesaj' => 'Adresa de e-mail sau parola sunt incorecte.']],
                401,
                ['WWW-Authenticate' => 'Bearer'],
            );
        }
        $token = $this->tokenuri->emite($utilizator, 'API ' . date('Y-m-d H:i'), $zile ?? 30);

        return Response::json([
            'token' => $token['token'],
            'tip' => 'Bearer',
            'expira_la' => $token['expira_la']->format('c'),
            'utilizator' => ['id' => $utilizator->id, 'nume' => $utilizator->nume, 'rol' => $utilizator->rol->value],
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
