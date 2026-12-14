<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Http\Request;
use App\Http\Response;

/** Baza controllerelor web: randare cu datele comune, redirecționări, mesaje flash (ciclul PRG). */
abstract class Controller
{
    private const array CAMPURI_SECRETE = ['parola', 'parola_confirmare', '_csrf'];

    public function __construct(protected readonly Context $ctx) {}

    /** @param array<string,mixed> $date */
    protected function randeaza(Request $cerere, string $sablon, array $date = [], int $status = 200): Response
    {
        $sesiune = $this->ctx->sesiune;
        $comune = [
            'utilizator' => $cerere->utilizator,
            'csrf' => $this->ctx->csrf->token(),
            'mesajFlash' => $sesiune->pullFlash('mesaj'),
            'erori' => $sesiune->pullFlash('erori', []),
            'vechi' => $sesiune->pullFlash('vechi', []),
            'numeApp' => $this->ctx->config->string('APP_NAME', 'Muzeul Virtual'),
            'cale' => $cerere->cale,
        ];

        return Response::html($this->ctx->view->render($sablon, $date + $comune), $status);
    }

    protected function redirect(string $destinatie): Response
    {
        return Response::redirect($destinatie);
    }

    protected function succes(string $destinatie, string $text): Response
    {
        $this->ctx->sesiune->flash('mesaj', ['tip' => 'ok', 'text' => $text]);

        return Response::redirect($destinatie);
    }

    protected function esec(string $destinatie, string $text): Response
    {
        $this->ctx->sesiune->flash('mesaj', ['tip' => 'eroare', 'text' => $text]);

        return Response::redirect($destinatie);
    }

    /**
     * Revine la formular cu erorile pe câmpuri și valorile introduse (parolele nu se repopulează).
     *
     * @param array<string,string> $erori
     * @param array<string,mixed> $vechi
     */
    protected function inapoiCuErori(string $destinatie, array $erori, array $vechi): Response
    {
        foreach (self::CAMPURI_SECRETE as $camp) {
            unset($vechi[$camp]);
        }
        $this->ctx->sesiune->flash('erori', $erori);
        $this->ctx->sesiune->flash('vechi', $vechi);

        return Response::redirect($destinatie);
    }
}
