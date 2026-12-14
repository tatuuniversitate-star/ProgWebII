<?php

declare(strict_types=1);

namespace App\Http;

interface SessionInterface
{
    public function get(string $cheie, mixed $implicit = null): mixed;

    public function set(string $cheie, mixed $valoare): void;

    public function remove(string $cheie): void;

    public function has(string $cheie): bool;

    /** Noul identificator de sesiune, după autentificare (previne fixarea sesiunii, A07). */
    public function regenereaza(): void;

    public function distruge(): void;

    /** Mesaj vizibil o singură dată, la următoarea cerere. */
    public function flash(string $cheie, mixed $valoare): void;

    public function pullFlash(string $cheie, mixed $implicit = null): mixed;
}
