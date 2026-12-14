<?php

declare(strict_types=1);

namespace App\Istorie;

use Closure;

/** Ordonarea cronologică și gruparea pe secole a elementelor cu date aproximative. */
final class Cronologie
{
    public const int LIMITA_PREISTORIE = -3000;

    /** Numărul secolului: 1450 → 15; −44 → 1 (î.Hr.). */
    public static function numarSecol(int $an): int
    {
        return $an > 0 ? intdiv($an - 1, 100) + 1 : intdiv(-$an - 1, 100) + 1;
    }

    public static function etichetaSecol(int $an): string
    {
        if ($an < self::LIMITA_PREISTORIE) {
            return 'înainte de 3000 î.Hr.';
        }
        $roman = RomanNumeral::laRoman(self::numarSecol($an));

        return $an > 0 ? "sec. {$roman}" : "sec. {$roman} î.Hr.";
    }

    public static function formateazaAn(int $an): string
    {
        return $an > 0 ? (string) $an : abs($an) . ' î.Hr.';
    }

    public static function formateazaInterval(int $start, int $sfarsit): string
    {
        if ($start === $sfarsit) {
            return self::formateazaAn($start);
        }
        if ($start < 0 && $sfarsit < 0) {
            return abs($start) . '–' . abs($sfarsit) . ' î.Hr.';
        }

        return self::formateazaAn($start) . '–' . self::formateazaAn($sfarsit);
    }

    public static function compara(DataIstorica $a, DataIstorica $b): int
    {
        return [$a->start, $a->sfarsit] <=> [$b->start, $b->sfarsit];
    }

    /**
     * @template T
     * @param list<T> $elemente
     * @param Closure(T): DataIstorica $data
     * @return list<T>
     */
    public static function sorteaza(array $elemente, Closure $data, bool $crescator = true): array
    {
        usort(
            $elemente,
            static fn($a, $b): int => $crescator
                ? self::compara($data($a), $data($b))
                : self::compara($data($b), $data($a)),
        );

        return $elemente;
    }

    /**
     * Grupează (păstrând ordinea primită) după secolul mijlocului intervalului.
     *
     * @template T
     * @param list<T> $elemente
     * @param Closure(T): DataIstorica $data
     * @return array<string,list<T>>
     */
    public static function grupeazaPeSecole(array $elemente, Closure $data): array
    {
        $grupuri = [];
        foreach ($elemente as $element) {
            $grupuri[self::etichetaSecol($data($element)->mijloc)][] = $element;
        }

        return $grupuri;
    }
}
