<?php

declare(strict_types=1);

namespace App\Core;

use App\Exception\ConfigurationException;

final class Config
{
    /** @param array<string,string> $valori */
    public function __construct(private readonly array $valori, public readonly string $basePath) {}

    public function string(string $cheie, string $implicit = ''): string
    {
        return $this->valori[$cheie] ?? $implicit;
    }

    public function int(string $cheie, int $implicit): int
    {
        $v = filter_var($this->valori[$cheie] ?? null, FILTER_VALIDATE_INT);

        return $v === false ? $implicit : $v;
    }

    public function bool(string $cheie, bool $implicit = false): bool
    {
        if (!isset($this->valori[$cheie])) {
            return $implicit;
        }

        return in_array(strtolower($this->valori[$cheie]), ['1', 'true', 'on', 'yes', 'da'], true);
    }

    /** @return list<string> */
    public function lista(string $cheie): array
    {
        $brut = $this->string($cheie);
        $elemente = array_map('trim', explode(',', $brut));

        return array_values(array_filter($elemente, static fn(string $s): bool => $s !== ''));
    }

    public function esteProductie(): bool
    {
        return $this->string('APP_ENV', 'production') === 'production';
    }

    public function debug(): bool
    {
        return !$this->esteProductie() && $this->bool('APP_DEBUG');
    }

    /** Cale absolută pornind de la rădăcina proiectului (sau cale absolută păstrată ca atare). */
    public function cale(string $relativa): string
    {
        if (str_starts_with($relativa, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $relativa)) {
            return $relativa;
        }

        return $this->basePath . '/' . ltrim($relativa, '/');
    }

    /** @param list<string> $chei */
    public function cere(array $chei): void
    {
        $lipsa = array_filter($chei, fn(string $c): bool => $this->string($c) === '');
        if ($lipsa !== []) {
            throw new ConfigurationException('Variabile de mediu lipsă: ' . implode(', ', $lipsa) . '. Copiați .env.example în .env.');
        }
    }
}
