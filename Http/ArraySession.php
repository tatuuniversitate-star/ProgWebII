<?php

declare(strict_types=1);

namespace App\Http;

/** Sesiune în memorie, folosită în teste (fără cookie-uri și antete). */
final class ArraySession implements SessionInterface
{
    /** @var array<string,mixed> */
    private array $date = [];

    /** @var array<string,mixed> */
    private array $flash = [];

    public int $regenerari = 0;

    public function get(string $cheie, mixed $implicit = null): mixed
    {
        return $this->date[$cheie] ?? $implicit;
    }

    public function set(string $cheie, mixed $valoare): void
    {
        $this->date[$cheie] = $valoare;
    }

    public function remove(string $cheie): void
    {
        unset($this->date[$cheie]);
    }

    public function has(string $cheie): bool
    {
        return array_key_exists($cheie, $this->date);
    }

    public function regenereaza(): void
    {
        ++$this->regenerari;
    }

    public function distruge(): void
    {
        $this->date = [];
        $this->flash = [];
    }

    public function flash(string $cheie, mixed $valoare): void
    {
        $this->flash[$cheie] = $valoare;
    }

    public function pullFlash(string $cheie, mixed $implicit = null): mixed
    {
        $valoare = $this->flash[$cheie] ?? $implicit;
        unset($this->flash[$cheie]);

        return $valoare;
    }
}
