<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\Exponat;
use App\Domain\Rol;
use App\Domain\Utilizator;

/** Reguli de acces la nivel de obiect (OWASP A01: BOLA / IDOR). */
final class ExponatPolicy
{
    public static function poateEdita(?Utilizator $utilizator, Exponat $exponat): bool
    {
        if ($utilizator === null) {
            return false;
        }

        return $utilizator->esteAdmin() || ($utilizator->poate(Rol::Curator) && $utilizator->id === $exponat->curatorId);
    }

    /** Ciornele sunt vizibile doar autorului și administratorilor. */
    public static function poateVedea(?Utilizator $utilizator, Exponat $exponat): bool
    {
        return $exponat->estePublicat || self::poateEdita($utilizator, $exponat);
    }
}
