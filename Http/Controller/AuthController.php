<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;

final class AuthController extends Controller
{
    public function __construct(Context $ctx, private readonly AuthService $auth)
    {
        parent::__construct($ctx);
    }

    public function formularLogin(Request $cerere): Response
    {
        if ($cerere->utilizator !== null) {
            return $this->redirect('/');
        }
        $next = $cerere->query['next'] ?? '';

        return $this->randeaza($cerere, 'auth/login', ['titlu' => 'Autentificare', 'next' => is_string($next) ? $next : '']);
    }

    public function login(Request $cerere): Response
    {
        $email = is_string($cerere->post['email'] ?? null) ? $cerere->post['email'] : '';
        $parola = is_string($cerere->post['parola'] ?? null) ? $cerere->post['parola'] : '';

        // TooManyRequestsException se propagă: Kernel o transformă în 429 cu Retry-After.
        $utilizator = $this->auth->autentifica($email, $parola, $cerere->ip());
        if ($utilizator === null) {
            return $this->inapoiCuErori('/autentificare', ['general' => 'Adresa de e-mail sau parola sunt incorecte.'], ['email' => $email]);
        }

        $this->autentificaSesiunea((int) $utilizator->id);
        $next = is_string($cerere->post['next'] ?? null) ? $cerere->post['next'] : '';
        $destinatie = Response::caleLocala($next) && !str_starts_with($next, '/autentificare') ? $next : '/';
        $raspuns = $this->succes($destinatie, 'Bine ați venit, ' . $utilizator->nume . '!');

        if (!empty($cerere->post['tine_minte'])) {
            $raspuns = $raspuns->cuCookie($this->auth->emiteRemember($utilizator, $this->securizat($cerere)));
        }

        return $raspuns;
    }

    public function formularInregistrare(Request $cerere): Response
    {
        if ($cerere->utilizator !== null) {
            return $this->redirect('/');
        }

        return $this->randeaza($cerere, 'auth/register', ['titlu' => 'Cont nou']);
    }

    public function inregistreaza(Request $cerere): Response
    {
        try {
            $utilizator = $this->auth->inregistreaza($cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/inregistrare', $e->errors, $cerere->post);
        }
        $this->autentificaSesiunea((int) $utilizator->id);

        return $this->succes('/', 'Contul a fost creat. Bine ați venit, ' . $utilizator->nume . '!');
    }

    public function logout(Request $cerere): Response
    {
        $this->auth->uitaRemember($cerere->cookie[AuthService::COOKIE_REMEMBER] ?? null);
        $this->ctx->sesiune->distruge();
        $this->ctx->csrf->reinnoieste();

        return $this->succes('/', 'Ați fost deconectat.')
            ->cuCookie(\App\Http\Cookie::sters(AuthService::COOKIE_REMEMBER, $this->securizat($cerere)));
    }

    /** Sesiune nouă după autentificare: previne fixarea sesiunii (OWASP A07). */
    private function autentificaSesiunea(int $idUtilizator): void
    {
        $this->ctx->sesiune->regenereaza();
        $this->ctx->sesiune->set('utilizator_id', $idUtilizator);
        $this->ctx->csrf->reinnoieste();
    }

    private function securizat(Request $cerere): bool
    {
        return $cerere->esteSecurizat() || $this->ctx->config->bool('COOKIE_SECURE');
    }
}
