<?php

declare(strict_types=1);

namespace App\Core;

use App\Exception\ValidationException;

/**
 * Validare pe câmpuri cu filter_var. Fiecare metodă întoarce valoarea curățată
 * (sau null dacă este invalidă / lipsă) și notează eroarea câmpului.
 */
final class Validator
{
    /** @var array<string,string> */
    private array $erori = [];

    /** @param array<string,mixed> $date */
    public function __construct(private readonly array $date) {}

    public function sir(string $camp, string $eticheta, int $min = 0, int $max = 255, bool $obligatoriu = true, bool $multiLinie = false): ?string
    {
        $valoare = $this->date[$camp] ?? null;
        if ($valoare === null || (is_string($valoare) && trim($valoare) === '')) {
            if ($obligatoriu) {
                $this->erori[$camp] = "{$eticheta} este obligatoriu.";
            }

            return null;
        }
        if (!is_string($valoare)) {
            $this->erori[$camp] = "{$eticheta} trebuie să fie text.";

            return null;
        }
        $valoare = $multiLinie ? str_replace("\r\n", "\n", trim($valoare)) : trim((string) preg_replace('/\s+/u', ' ', $valoare));
        $interzis = $multiLinie ? '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/' : '/[\x00-\x1F\x7F]/';
        if (preg_match($interzis, $valoare) === 1 || !mb_check_encoding($valoare, 'UTF-8')) {
            $this->erori[$camp] = "{$eticheta} conține caractere nepermise.";

            return null;
        }
        $lungime = mb_strlen($valoare);
        if ($lungime < $min) {
            $this->erori[$camp] = "{$eticheta} trebuie să aibă cel puțin {$min} caractere.";

            return null;
        }
        if ($lungime > $max) {
            $this->erori[$camp] = "{$eticheta} poate avea cel mult {$max} caractere.";

            return null;
        }

        return $valoare;
    }

    public function email(string $camp = 'email', bool $obligatoriu = true): ?string
    {
        $valoare = $this->sir($camp, 'Adresa de e-mail', 3, 190, $obligatoriu);
        if ($valoare === null) {
            return null;
        }
        $valoare = mb_strtolower($valoare);
        if (filter_var($valoare, FILTER_VALIDATE_EMAIL) === false) {
            $this->erori[$camp] = 'Adresa de e-mail nu este validă.';

            return null;
        }

        return $valoare;
    }

    public function intreg(string $camp, string $eticheta, ?int $min = null, ?int $max = null, bool $obligatoriu = false): ?int
    {
        $valoare = $this->date[$camp] ?? null;
        if ($valoare === null || $valoare === '') {
            if ($obligatoriu) {
                $this->erori[$camp] = "{$eticheta} este obligatoriu.";
            }

            return null;
        }
        $optiuni = [];
        if ($min !== null) {
            $optiuni['min_range'] = $min;
        }
        if ($max !== null) {
            $optiuni['max_range'] = $max;
        }
        $rezultat = is_int($valoare) ? $valoare : filter_var($valoare, FILTER_VALIDATE_INT, ['options' => $optiuni]);
        if (!is_int($rezultat) || ($min !== null && $rezultat < $min) || ($max !== null && $rezultat > $max)) {
            $this->erori[$camp] = "{$eticheta} nu este valid.";

            return null;
        }

        return $rezultat;
    }

    /** @param list<string> $permise */
    public function alegere(string $camp, string $eticheta, array $permise, bool $obligatoriu = true): ?string
    {
        $valoare = $this->date[$camp] ?? null;
        if ($valoare === null || $valoare === '') {
            if ($obligatoriu) {
                $this->erori[$camp] = "{$eticheta} este obligatoriu.";
            }

            return null;
        }
        if (!is_string($valoare) || !in_array($valoare, $permise, true)) {
            $this->erori[$camp] = "{$eticheta} nu este una dintre valorile permise.";

            return null;
        }

        return $valoare;
    }

    public function eroare(string $camp, string $mesaj): void
    {
        $this->erori[$camp] ??= $mesaj;
    }

    public function esuat(): bool
    {
        return $this->erori !== [];
    }

    /** @return array<string,string> */
    public function erori(): array
    {
        return $this->erori;
    }

    public function arunca(): void
    {
        if ($this->erori !== []) {
            throw new ValidationException($this->erori);
        }
    }
}
