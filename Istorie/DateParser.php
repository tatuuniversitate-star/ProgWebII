<?php

declare(strict_types=1);

namespace App\Istorie;

use App\Domain\Precizie;

/**
 * Interpretează date istorice scrise liber și le transformă în intervale de ani.
 *
 * Formate acceptate (diacriticele și majusculele sunt indiferente):
 *   an:          1453 · 44 î.Hr. · 1453-05-29 · 29.05.1453 · 29 mai 1453
 *   circa:       c. 1450 · circa 1450 · ca. 300 î.Hr.   (toleranță ±10 ani)
 *   deceniu:     anii 1930
 *   interval:    1450-1500 · între 1450 și 1500 · 300-200 î.Hr.
 *   secol:       sec. XV · secolul al XV-lea · sec. III î.Hr.
 *   secole:      sec. XV-XVI · secolele XV-XVI
 *   parte:       începutul / prima jumătate / mijlocul / a doua jumătate / sfârșitul sec. XV
 *   mileniu:     mil. II · mileniul al III-lea î.Hr.
 */
final class DateParser
{
    public const int TOLERANTA_CIRCA = 10;
    private const int AN_MAXIM = 2100;
    private const int SECOL_MAXIM_AD = 21;
    private const int SECOL_MAXIM_BC = 100;

    /** Poziția relativă în secol: [de la, până la) pe axa timpului, în fracțiuni din 100 de ani. */
    private const array PARTI = [
        'inceputul' => [0.0, 0.25],
        'primul sfert' => [0.0, 0.25],
        'prima jumatate' => [0.0, 0.5],
        'mijlocul' => [0.4, 0.6],
        'a doua jumatate' => [0.5, 1.0],
        'sfarsitul' => [0.75, 1.0],
        'ultimul sfert' => [0.75, 1.0],
    ];

    private const array LUNI = [
        'ianuarie', 'februarie', 'martie', 'aprilie', 'mai', 'iunie',
        'iulie', 'august', 'septembrie', 'octombrie', 'noiembrie', 'decembrie',
    ];

    public function parseaza(string $textOriginal): ?DataIstorica
    {
        $afisat = trim((string) preg_replace('/\s+/u', ' ', $textOriginal));
        if ($afisat === '' || mb_strlen($afisat) > 80) {
            return null;
        }

        $t = $this->normalizeaza($afisat);
        $circa = false;
        if (preg_match('/^(?:circa|cca\.?|ca\.|c\.|aprox(?:imativ)?\.?|~)\s*(.+)$/', $t, $m)) {
            $circa = true;
            $t = $m[1];
        }

        $bc = false;
        $eraRegex = '/\s*(i\.\s?hr\.?|i\.\s?e\.\s?n\.?|a\.?\s?chr\.?|b\.\s?c\.?|bc|d\.?\s?hr\.?|e\.?\s?n\.?|a\.\s?d\.?|ad)\s*$/';
        if (preg_match($eraRegex, $t, $m)) {
            $bc = (bool) preg_match('/^(i|a\.?\s?chr|b\.?\s?c)/', $m[1]);
            $t = trim((string) preg_replace($eraRegex, '', $t));
        }

        $interval = $this->dataExacta($t, $bc)
            ?? $this->secol($t, $bc)
            ?? $this->mileniu($t, $bc)
            ?? $this->deceniu($t, $bc)
            ?? $this->interval($t, $bc)
            ?? $this->an($t, $bc, $circa);

        if ($interval === null) {
            return null;
        }
        [$start, $sfarsit, $precizie] = $interval;

        return new DataIstorica($afisat, $start, $sfarsit, $precizie, $circa);
    }

    private function normalizeaza(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, [
            'ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't',
            '–' => '-', '—' => '-', '−' => '-',
        ]);

        return trim((string) preg_replace('/\s+/', ' ', $text), " ,;");
    }

    /** @return array{int,int,Precizie}|null */
    private function dataExacta(string $t, bool $bc): ?array
    {
        $an = null;
        if (preg_match('/^(\d{4})-(\d{2})(?:-(\d{2}))?$/', $t, $m)) {
            $an = (int) $m[1];
        } elseif (preg_match('/^(\d{1,2})[.\/](\d{1,2})[.\/](\d{3,4})$/', $t, $m)) {
            $an = (int) $m[3];
        } elseif (preg_match('/^\d{1,2} (' . implode('|', self::LUNI) . ') (\d{1,4})$/', $t, $m)) {
            $an = (int) $m[2];
        }

        return $an === null ? null : $this->anUnic($an, $bc);
    }

    /** @return array{int,int,Precizie}|null */
    private function secol(string $t, bool $bc): ?array
    {
        $parti = implode('|', array_keys(self::PARTI));
        $regex = '/^(?:(' . $parti . ') (?:a |al |ale )?)?(?:secolul(?:ui)?|secolele|sec\.?) ?(?:al )?([ivxlcdm]+)(?: ?-lea)?'
            . '(?: ?- ?(?:al )?([ivxlcdm]+)(?: ?-lea)?)?$/';
        if (!preg_match($regex, $t, $m)) {
            return null;
        }

        $primul = RomanNumeral::laInt($m[2]);
        $ultimul = isset($m[3]) ? RomanNumeral::laInt($m[3]) : $primul;
        $maxim = $bc ? self::SECOL_MAXIM_BC : self::SECOL_MAXIM_AD;
        if ($primul === null || $ultimul === null || $primul < 1 || $ultimul < 1 || $primul > $maxim || $ultimul > $maxim) {
            return null;
        }
        $esteInterval = $ultimul !== $primul;
        // Ordinea cronologică: AD crește, BC scade (sec. III î.Hr. este înaintea sec. II î.Hr.).
        if (($bc && $ultimul > $primul) || (!$bc && $ultimul < $primul)) {
            if ($bc) {
                [$primul, $ultimul] = [$ultimul, $primul];
            } else {
                return null;
            }
        }
        if ($esteInterval && $m[1] !== '') {
            return null; // „începutul sec. XV-XVI” nu are sens
        }

        $incepe = $this->limiteSecol($primul, $bc)[0];
        $sfarsit = $this->limiteSecol($ultimul, $bc)[1];
        if ($m[1] !== '') {
            [$de, $pana] = self::PARTI[$m[1]];
            $sfarsit = $incepe + (int) round($pana * 100) - 1;
            $incepe += (int) round($de * 100);
        }

        return [$incepe, $sfarsit, $esteInterval ? Precizie::Interval : Precizie::Secol];
    }

    /**
     * Limitele unui secol: secolul N d.Hr. = (N−1)·100+1 … N·100;
     * secolul N î.Hr. = −N·100 … −(N−1)·100−1.
     *
     * @return array{int,int}
     */
    private function limiteSecol(int $n, bool $bc): array
    {
        return $bc ? [-$n * 100, -($n - 1) * 100 - 1] : [($n - 1) * 100 + 1, $n * 100];
    }

    /** @return array{int,int,Precizie}|null */
    private function mileniu(string $t, bool $bc): ?array
    {
        if (!preg_match('/^(?:mileniul|mil\.?) ?(?:al )?([ivxlcdm]+)(?: ?-lea)?$/', $t, $m)) {
            return null;
        }
        $n = RomanNumeral::laInt($m[1]);
        if ($n === null || $n < 1 || $n > ($bc ? 10 : 3)) {
            return null;
        }

        return $bc
            ? [-$n * 1000, -($n - 1) * 1000 - 1, Precizie::Mileniu]
            : [($n - 1) * 1000 + 1, $n * 1000, Precizie::Mileniu];
    }

    /** @return array{int,int,Precizie}|null */
    private function deceniu(string $t, bool $bc): ?array
    {
        if (!preg_match('/^(?:anii|deceniul) (\d{2,4})$/', $t, $m)) {
            return null;
        }
        $an = (int) $m[1];
        if ($an < 10 || $an % 10 !== 0 || (!$bc && $an > self::AN_MAXIM)) {
            return null;
        }

        return $bc ? [-($an + 9), -$an, Precizie::Deceniu] : [$an, $an + 9, Precizie::Deceniu];
    }

    /** @return array{int,int,Precizie}|null */
    private function interval(string $t, bool $bc): ?array
    {
        if (preg_match('/^(?:intre (\d{1,4}) si (\d{1,4})|(\d{1,4}) ?- ?(\d{1,4}))$/', $t, $m)) {
            $a = (int) ($m[1] !== '' ? $m[1] : $m[3]);
            $b = (int) ($m[2] !== '' ? $m[2] : $m[4]);
            if ($a < 1 || $b < 1 || (!$bc && ($a > $b || $b > self::AN_MAXIM)) || ($bc && $a < $b)) {
                return null;
            }

            return $bc ? [-$a, -$b, Precizie::Interval] : [$a, $b, Precizie::Interval];
        }

        return null;
    }

    /** @return array{int,int,Precizie}|null */
    private function an(string $t, bool $bc, bool $circa): ?array
    {
        if (!preg_match('/^\d{1,4}$/', $t)) {
            return null;
        }

        return $this->anUnic((int) $t, $bc, $circa);
    }

    /** @return array{int,int,Precizie}|null */
    private function anUnic(int $an, bool $bc, bool $circa = false): ?array
    {
        if ($an < 1 || (!$bc && $an > self::AN_MAXIM)) {
            return null;
        }
        $an = $bc ? -$an : $an;
        $toleranta = $circa ? self::TOLERANTA_CIRCA : 0;

        return [$an - $toleranta, $an + $toleranta, Precizie::An];
    }
}
