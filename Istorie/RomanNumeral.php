<?php

declare(strict_types=1);

namespace App\Istorie;

use InvalidArgumentException;

/** Conversia cifrelor romane, necesară pentru secole („sec. XV”) și milenii. */
final class RomanNumeral
{
    private const array VALORI = [
        'M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400, 'C' => 100, 'XC' => 90,
        'L' => 50, 'XL' => 40, 'X' => 10, 'IX' => 9, 'V' => 5, 'IV' => 4, 'I' => 1,
    ];

    /** Întoarce null pentru orice șir care nu este un număr roman valid în forma standard. */
    public static function laInt(string $text): ?int
    {
        $text = strtoupper(trim($text));
        if ($text === '' || !preg_match('/^M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$/', $text)) {
            return null;
        }

        $total = 0;
        foreach (self::VALORI as $simbol => $valoare) {
            while (str_starts_with($text, $simbol)) {
                $total += $valoare;
                $text = substr($text, strlen($simbol));
            }
        }

        return $total;
    }

    public static function laRoman(int $numar): string
    {
        if ($numar < 1 || $numar > 3999) {
            throw new InvalidArgumentException('Numărul roman trebuie să fie între 1 și 3999.');
        }
        $rezultat = '';
        foreach (self::VALORI as $simbol => $valoare) {
            while ($numar >= $valoare) {
                $rezultat .= $simbol;
                $numar -= $valoare;
            }
        }

        return $rezultat;
    }
}
