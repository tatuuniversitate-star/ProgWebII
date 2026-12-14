<?php

declare(strict_types=1);

namespace App\Http;

use InvalidArgumentException;

final class Response
{
    /** @var array<string,string> cheile sunt în litere mici */
    private array $antete = [];

    /** @var list<Cookie> */
    private array $cookie = [];

    /** @param array<string,string> $antete */
    public function __construct(
        public readonly int $status = 200,
        public readonly string $corp = '',
        array $antete = [],
        public readonly ?string $fisier = null,
    ) {
        foreach ($antete as $nume => $valoare) {
            $this->antete[strtolower($nume)] = self::verifica($valoare);
        }
    }

    public static function html(string $corp, int $status = 200): self
    {
        return new self($status, $corp, ['Content-Type' => 'text/html; charset=utf-8']);
    }

    public static function text(string $corp, int $status = 200, string $tip = 'text/plain'): self
    {
        return new self($status, $corp, ['Content-Type' => $tip . '; charset=utf-8']);
    }

    /**
     * @param array<string,string> $antete
     */
    public static function json(mixed $date, int $status = 200, array $antete = []): self
    {
        $corp = json_encode($date, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return new self($status, $corp, ['Content-Type' => 'application/json; charset=utf-8'] + $antete);
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /** Redirecționare doar către căi din aplicație (fără „open redirect”, OWASP A01). */
    public static function redirect(string $destinatie, int $status = 303): self
    {
        if (!self::caleLocala($destinatie)) {
            $destinatie = '/';
        }

        return new self($status, '', ['Location' => $destinatie]);
    }

    public static function caleLocala(string $cale): bool
    {
        return $cale !== ''
            && $cale[0] === '/'
            && !str_starts_with($cale, '//')
            && !str_starts_with($cale, '/\\')
            && preg_match('/[\x00-\x1F\x7F\\\\]/', $cale) !== 1;
    }

    public function cuAntet(string $nume, string $valoare): self
    {
        $copie = clone $this;
        $copie->antete[strtolower($nume)] = self::verifica($valoare);

        return $copie;
    }

    public function cuAntetImplicit(string $nume, string $valoare): self
    {
        return $this->antet($nume) === null ? $this->cuAntet($nume, $valoare) : $this;
    }

    public function cuCookie(Cookie $cookie): self
    {
        $copie = clone $this;
        $copie->cookie[] = $cookie;

        return $copie;
    }

    public function antet(string $nume): ?string
    {
        return $this->antete[strtolower($nume)] ?? null;
    }

    /** @return array<string,string> */
    public function antete(): array
    {
        return $this->antete;
    }

    /** @return list<Cookie> */
    public function cookie(): array
    {
        return $this->cookie;
    }

    public function trimite(bool $doarAntete = false): void
    {
        http_response_code($this->status);
        foreach ($this->antete as $nume => $valoare) {
            header(self::numeAntet($nume) . ': ' . $valoare, true);
        }
        foreach ($this->cookie as $c) {
            setcookie($c->nume, $c->valoare, [
                'expires' => $c->expira,
                'path' => $c->cale,
                'secure' => $c->securizat,
                'httponly' => $c->httpOnly,
                'samesite' => $c->sameSite,
            ]);
        }
        if ($doarAntete) {
            return;
        }
        if ($this->fisier !== null) {
            readfile($this->fisier);

            return;
        }
        echo $this->corp;
    }

    /** Numele canonic al antetului (nu contează pentru HTTP, dar arată corect în instrumente). */
    private static function numeAntet(string $nume): string
    {
        return strtr(ucwords($nume, '-'), ['Www-' => 'WWW-', 'Etag' => 'ETag', 'Dnt' => 'DNT']);
    }

    private static function verifica(string $valoare): string
    {
        if (preg_match('/[\r\n\0]/', $valoare) === 1) {
            throw new InvalidArgumentException('Valoare de antet HTTP invalidă (conține caractere de control).');
        }

        return $valoare;
    }
}
