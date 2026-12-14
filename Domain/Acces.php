<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Nivelul de acces cerut explicit pentru fiecare rută (OWASP A01: nicio rută
 * nu poate fi înregistrată fără să declare cine are voie la ea).
 */
enum Acces
{
    case Public;
    case Autentificat;
    case Curator;
    case Admin;

    public function rolMinim(): ?Rol
    {
        return match ($this) {
            self::Public => null,
            self::Autentificat => Rol::Vizitator,
            self::Curator => Rol::Curator,
            self::Admin => Rol::Admin,
        };
    }
}
