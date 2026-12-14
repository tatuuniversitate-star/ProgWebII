<?php

declare(strict_types=1);

namespace App\Domain;

/** Exponatul împreună cu datele afișate în liste (epocă, localitate, curator, imaginea principală). */
final readonly class ExponatVedere
{
    public function __construct(
        public Exponat $exponat,
        public string $epocaNume,
        public ?string $localitateNume,
        public string $curatorNume,
        public ?int $imagineId = null,
    ) {}
}
