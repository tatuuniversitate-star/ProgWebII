<?php

declare(strict_types=1);

namespace App\Http;

use App\Core\Config;
use App\Core\Container;
use App\Core\Csrf;
use App\Core\LoggerInterface;
use App\Core\View;
use App\Domain\Utilizator;
use App\Exception\AppException;
use App\Exception\CsrfException;
use App\Exception\ForbiddenException;
use App\Exception\MethodNotAllowedException;
use App\Exception\TooManyRequestsException;
use App\Exception\UnauthorizedException;
use App\Exception\ValidationException;
use App\Repository\UtilizatorRepository;
use App\Service\AuthService;
use App\Service\TokenService;
use Throwable;

/**
 * Nucleul aplicației: pentru fiecare cerere stabilește utilizatorul (sesiune sau token Bearer),
 * verifică accesul rutei (refuz implicit), tokenul CSRF, apelează controllerul și transformă
 * orice excepție într-un răspuns sigur (OWASP A01, A02, A07, A10).
 */
final class Kernel
{
    public function __construct(
        private readonly Router $router,
        private readonly Container $container,
        private readonly Config $config,
        private readonly SessionInterface $sesiune,
        private readonly SecurityHeaders $antete,
        private readonly Csrf $csrf,
        private readonly AuthService $auth,
        private readonly TokenService $tokenuri,
        private readonly UtilizatorRepository $utilizatori,
        private readonly LoggerInterface $log,
        private readonly View $view,
    ) {}

    public function trateaza(Request $cerere): Response
    {
        $cookieNou = null;
        try {
            if ($redirectare = $this->forteazaHttps($cerere)) {
                return $redirectare;
            }
            if ($cerere->metoda === 'OPTIONS' && $cerere->esteApi()) {
                return $this->antete->aplica($this->antete->cors(new Response(204), $cerere), $cerere);
            }

            [$ruta, $parametri] = $this->router->potriveste($cerere->metoda, $cerere->cale);

            if ($cerere->esteApi()) {
                $utilizator = $this->utilizatorDinToken($cerere);
            } else {
                if ($this->sesiune instanceof NativeSession) {
                    $this->sesiune->seteazaSecurizat($cerere->esteSecurizat() || $this->config->bool('COOKIE_SECURE'));
                }
                [$utilizator, $cookieNou] = $this->utilizatorDinSesiune($cerere);
            }
            $cerere = $cerere->cuUtilizator($utilizator);

            $raspuns = $this->verificaAcces($ruta, $cerere);
            if ($raspuns === null) {
                if (!$cerere->esteApi() && !in_array($cerere->metoda, ['GET', 'HEAD', 'OPTIONS'], true)) {
                    $this->verificaCsrf($cerere);
                }

                [$clasa, $metoda] = $ruta->handler;
                $controller = $this->container->get($clasa);
                $raspuns = $controller->$metoda($cerere, ...$parametri);
            }
        } catch (Throwable $e) {
            $raspuns = $this->raspunsEroare($e, $cerere);
        }

        if ($cookieNou !== null) {
            $raspuns = $raspuns->cuCookie($cookieNou);
        }
        if ($cerere->esteApi()) {
            $raspuns = $this->antete->cors($raspuns, $cerere);
        }

        return $this->antete->aplica($raspuns, $cerere);
    }

    private function forteazaHttps(Request $cerere): ?Response
    {
        if (!$this->config->bool('FORCE_HTTPS') || $cerere->esteSecurizat()) {
            return null;
        }
        // Gazda vine din configurație, nu din antetul Host (care poate fi falsificat).
        $gazda = (string) parse_url($this->config->string('APP_URL'), PHP_URL_HOST);
        if ($gazda === '') {
            return null;
        }
        $uri = (string) ($cerere->server['REQUEST_URI'] ?? '/');

        return new Response(301, '', ['Location' => 'https://' . $gazda . (str_starts_with($uri, '/') ? $uri : '/')]);
    }

    private function utilizatorDinToken(Request $cerere): ?Utilizator
    {
        $token = $cerere->bearer();
        if ($token === null) {
            return null;
        }
        $utilizator = $this->tokenuri->autentifica($token);
        if ($utilizator === null) {
            $this->log->securitate('token_invalid', ['ip' => $cerere->ip()]);
            throw new UnauthorizedException('Token invalid sau expirat.');
        }

        return $utilizator;
    }

    /** @return array{0:?Utilizator,1:?Cookie} */
    private function utilizatorDinSesiune(Request $cerere): array
    {
        $securizat = $cerere->esteSecurizat() || $this->config->bool('COOKIE_SECURE');
        $id = $this->sesiune->get('utilizator_id');
        if (is_int($id)) {
            $utilizator = $this->utilizatori->find($id);
            if ($utilizator !== null) {
                return [$utilizator, null];
            }
            $this->sesiune->remove('utilizator_id'); // contul a fost șters între timp
        }

        $cookie = $cerere->cookie[AuthService::COOKIE_REMEMBER] ?? null;
        if (is_string($cookie)) {
            $rezultat = $this->auth->dinCookieRemember($cookie, $securizat);
            if ($rezultat === null) {
                return [null, Cookie::sters(AuthService::COOKIE_REMEMBER, $securizat)];
            }
            [$utilizator, $cookieNou] = $rezultat;
            $this->sesiune->regenereaza();
            $this->sesiune->set('utilizator_id', $utilizator->id);
            $this->csrf->reinnoieste();

            return [$utilizator, $cookieNou];
        }

        return [null, null];
    }

    private function verificaAcces(Route $ruta, Request $cerere): ?Response
    {
        $minim = $ruta->acces->rolMinim();
        if ($minim === null) {
            return null;
        }
        if ($cerere->utilizator === null) {
            if ($cerere->esteApi()) {
                throw new UnauthorizedException('Autentificarea este necesară. Trimiteți antetul Authorization: Bearer <token>.');
            }
            $this->sesiune->flash('mesaj', ['tip' => 'eroare', 'text' => 'Autentificați-vă pentru a continua.']);
            $destinatie = '/autentificare' . ($cerere->metoda === 'GET' ? '?next=' . rawurlencode($cerere->cale) : '');

            return Response::redirect($destinatie);
        }
        if (!$cerere->utilizator->poate($minim)) {
            $this->log->securitate('acces_refuzat', ['utilizator' => $cerere->utilizator->id, 'cale' => $cerere->cale, 'metoda' => $cerere->metoda]);
            throw new ForbiddenException();
        }

        return null;
    }

    private function verificaCsrf(Request $cerere): void
    {
        $primit = $cerere->post[Csrf::CAMP] ?? $cerere->antet(Csrf::ANTET);
        if (!$this->csrf->valid(is_string($primit) ? $primit : null)) {
            $this->log->securitate('csrf_invalid', ['cale' => $cerere->cale, 'ip' => $cerere->ip()]);
            throw new CsrfException();
        }
    }

    private function raspunsEroare(Throwable $e, Request $cerere): Response
    {
        $referinta = null;
        $detalii = null;
        $antete = [];
        if ($e instanceof AppException) {
            $status = $e->status();
            $mesaj = $e->getMessage();
            if ($e instanceof ValidationException) {
                $detalii = $e->errors;
            } elseif ($e instanceof TooManyRequestsException) {
                $antete['Retry-After'] = (string) $e->retryAfter;
            } elseif ($e instanceof MethodNotAllowedException) {
                $antete['Allow'] = implode(', ', $e->allowed);
            } elseif ($e instanceof UnauthorizedException && $cerere->esteApi()) {
                $antete['WWW-Authenticate'] = 'Bearer';
            }
            if ($status >= 500) {
                $referinta = bin2hex(random_bytes(4));
                $this->log->error('eroare_externa', ['ref' => $referinta, 'exceptie' => $e, 'cale' => $cerere->cale]);
            }
        } else {
            // OWASP A10: la o excepție neașteptată refuzăm cererea (fail closed), jurnalizăm detaliile și arătăm doar un cod de referință.
            $status = 500;
            $referinta = bin2hex(random_bytes(4));
            $mesaj = 'A apărut o eroare internă. Încercați din nou mai târziu.';
            $this->log->error('exceptie_neprinsa', ['ref' => $referinta, 'exceptie' => $e, 'cale' => $cerere->cale, 'metoda' => $cerere->metoda]);
        }
        if ($this->config->debug() && !$e instanceof AppException) {
            $mesaj .= ' [' . $e::class . ': ' . $e->getMessage() . ']';
        }

        if ($cerere->vreaJson()) {
            $corp = ['eroare' => ['cod' => $status, 'mesaj' => $mesaj]];
            if ($detalii !== null) {
                $corp['eroare']['detalii'] = $detalii;
            }
            if ($referinta !== null) {
                $corp['eroare']['referinta'] = $referinta;
            }

            return Response::json($corp, $status, $antete);
        }

        return $this->paginaEroare($status, $mesaj, $referinta, $antete, $cerere);
    }

    /** @param array<string,string> $antete */
    private function paginaEroare(int $status, string $mesaj, ?string $referinta, array $antete, Request $cerere): Response
    {
        $titluri = [403 => 'Acces interzis', 404 => 'Pagina nu a fost găsită', 405 => 'Metodă nepermisă', 422 => 'Date invalide', 429 => 'Prea multe cereri'];
        try {
            $html = $this->view->render('erori/pagina', [
                'cod' => $status,
                'titlu' => $titluri[$status] ?? ($status >= 500 ? 'Eroare internă' : 'Eroare'),
                'mesaj' => $mesaj,
                'referinta' => $referinta,
                'utilizator' => $cerere->utilizator,
                'numeApp' => $this->config->string('APP_NAME', 'Muzeul Virtual'),
                'csrf' => $this->csrf->token(),
                'mesajFlash' => null,
            ]);
        } catch (Throwable $e) {
            $this->log->error('randare_eroare_esuata', ['exceptie' => $e]);
            $html = '<!doctype html><meta charset="utf-8"><title>Eroare</title><h1>Eroare ' . $status . '</h1><p>' . e($mesaj) . '</p>';
        }

        return new Response($status, $html, ['Content-Type' => 'text/html; charset=utf-8'] + $antete);
    }
}
