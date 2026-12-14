<?php

declare(strict_types=1);

namespace App\Istorie;

use App\Domain\Epoca;

/** Încadrează un exponat în epoca istorică potrivită, pe baza datei lui. */
final class EpocaClassifier
{
    /**
     * Epoca ce conține mijlocul intervalului de date al exponatului.
     * Dacă mijlocul cade într-un gol între epoci, se alege epoca cu cea mai
     * mare suprapunere cu intervalul.
     *
     * @param list<Epoca> $epoci
     */
    public static function pentru(DataIstorica $data, array $epoci): ?Epoca
    {
        $mijloc = $data->mijloc;
        $gasita = array_find(
            $epoci,
            static fn(Epoca $e): bool => $e->anStart <= $mijloc && $mijloc <= $e->anSfarsit,
        );
        if ($gasita !== null) {
            return $gasita;
        }

        $cea = null;
        $maxim = 0;
        foreach ($epoci as $epoca) {
            $suprapunere = min($data->sfarsit, $epoca->anSfarsit) - max($data->start, $epoca->anStart) + 1;
            if ($suprapunere > $maxim) {
                $maxim = $suprapunere;
                $cea = $epoca;
            }
        }

        return $cea;
    }

    public static function seSuprapune(Epoca $epoca, DataIstorica $data): bool
    {
        return $data->suprapune($epoca->anStart, $epoca->anSfarsit);
    }

    /**
     * Verifică dacă o dată este compatibilă cu cel puțin una din epocile date.
     *
     * @param list<Epoca> $epoci
     */
    public static function areEpoca(DataIstorica $data, array $epoci): bool
    {
        return array_any($epoci, static fn(Epoca $e): bool => self::seSuprapune($e, $data));
    }
}
