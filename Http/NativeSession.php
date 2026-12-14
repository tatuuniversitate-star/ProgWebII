<?php

declare(strict_types=1);

namespace App\Http;

/** Sesiune PHP nativă, cu setări sigure pentru cookie (OWASP A07). */
final class NativeSession implements SessionInterface
{
    public const string NUME = 'MUZEU_SID';
    private const int INACTIVITATE_MAXIMA = 7200;

    private bool $securizat = false;

    public function seteazaSecurizat(bool $securizat): void
    {
        $this->securizat = $securizat;
    }

    private function porneste(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.cache_limiter', ''); // cache-ul îl controlează aplicația, nu PHP
        session_name(self::NUME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->securizat,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $ultima = $_SESSION['_activitate'] ?? null;
        if (is_int($ultima) && time() - $ultima > self::INACTIVITATE_MAXIMA) {
            $_SESSION = [];
            session_regenerate_id(true);
        }
        $_SESSION['_activitate'] = time();
    }

    public function get(string $cheie, mixed $implicit = null): mixed
    {
        $this->porneste();

        return $_SESSION[$cheie] ?? $implicit;
    }

    public function set(string $cheie, mixed $valoare): void
    {
        $this->porneste();
        $_SESSION[$cheie] = $valoare;
    }

    public function remove(string $cheie): void
    {
        $this->porneste();
        unset($_SESSION[$cheie]);
    }

    public function has(string $cheie): bool
    {
        $this->porneste();

        return array_key_exists($cheie, $_SESSION);
    }

    public function regenereaza(): void
    {
        $this->porneste();
        session_regenerate_id(true);
    }

    public function distruge(): void
    {
        $this->porneste();
        $_SESSION = [];
        session_regenerate_id(true);
        session_destroy();
    }

    public function flash(string $cheie, mixed $valoare): void
    {
        $this->porneste();
        $_SESSION['_flash'][$cheie] = $valoare;
    }

    public function pullFlash(string $cheie, mixed $implicit = null): mixed
    {
        $this->porneste();
        $valoare = $_SESSION['_flash'][$cheie] ?? $implicit;
        unset($_SESSION['_flash'][$cheie]);

        return $valoare;
    }
}
