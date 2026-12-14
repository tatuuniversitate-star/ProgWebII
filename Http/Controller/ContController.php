<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Service\AuthService;
use App\Service\TokenService;

/** Contul utilizatorului: gestionarea tokenurilor pentru API. */
final class ContController extends Controller
{
    public function __construct(Context $ctx, private readonly TokenService $tokenuri, private readonly AuthService $auth)
    {
        parent::__construct($ctx);
    }

    public function index(Request $cerere): Response
    {
        $actor = $cerere->utilizator ?? throw new \LogicException();

        return $this->randeaza($cerere, 'cont/index', [
            'titlu' => 'Contul meu',
            'tokenuri' => $this->tokenuri->lista($actor),
            'tokenNou' => $this->ctx->sesiune->pullFlash('token_nou'),
        ]);
    }

    public function actualizeazaProfil(Request $cerere): Response
    {
        try {
            $this->auth->actualizeazaProfil($cerere->utilizator ?? throw new \LogicException(), $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/cont', $e->errors, $cerere->post);
        }

        return $this->succes('/cont', 'Profilul a fost actualizat.');
    }

    public function schimbaParola(Request $cerere): Response
    {
        try {
            $this->auth->schimbaParola($cerere->utilizator ?? throw new \LogicException(), $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/cont', $e->errors, $cerere->post);
        }
        // Sesiune nouă și token CSRF nou după o schimbare sensibilă.
        $this->ctx->sesiune->regenereaza();
        $this->ctx->csrf->reinnoieste();

        return $this->succes('/cont', 'Parola a fost schimbată. Celelalte dispozitive au fost deconectate.');
    }

    public function creeazaToken(Request $cerere): Response
    {
        try {
            $rezultat = $this->tokenuri->emiteDinFormular($cerere->utilizator ?? throw new \LogicException(), $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/cont', $e->errors, $cerere->post);
        }
        // Tokenul în clar se afișează o singură dată, apoi dispare din sesiune.
        $this->ctx->sesiune->flash('token_nou', ['token' => $rezultat['token'], 'expira' => $rezultat['expira_la']->format('d.m.Y')]);

        return $this->redirect('/cont');
    }

    public function revoca(Request $cerere, int $id): Response
    {
        $reusit = $this->tokenuri->revoca($cerere->utilizator ?? throw new \LogicException(), $id);

        return $reusit ? $this->succes('/cont', 'Tokenul a fost revocat.') : $this->esec('/cont', 'Tokenul nu există.');
    }
}
