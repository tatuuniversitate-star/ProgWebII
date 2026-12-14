<?php

declare(strict_types=1);

namespace App\Domain;

final readonly class CriteriiCautare
{
    public function __construct(
        public ?string $q = null,
        public ?int $epocaId = null,
        public ?int $localitateId = null,
        public ?int $deLa = null,
        public ?int $panaLa = null,
        public ?string $eticheta = null,
        public ?StareExponat $stare = StareExponat::Publicat,
        public ?int $curatorId = null,
        public Sortare $sortare = Sortare::Cronologic,
    ) {}

    /**
     * Construiește criteriile din parametrii URL-ului. Orice valoare invalidă
     * este ignorată, nu provoacă eroare (parametrii vin de la utilizator).
     *
     * @param array<string,mixed> $query
     */
    public static function dinCerere(array $query, ?StareExponat $stare = StareExponat::Publicat, ?int $curatorId = null): self
    {
        $text = static function (mixed $v, int $max): ?string {
            if (!is_string($v)) {
                return null;
            }
            $v = trim($v);

            return $v === '' ? null : mb_substr($v, 0, $max);
        };
        $intreg = static function (mixed $v): ?int {
            $r = filter_var($v, FILTER_VALIDATE_INT);

            return $r === false ? null : $r;
        };

        return new self(
            q: $text($query['q'] ?? null, 100),
            epocaId: $intreg($query['epoca'] ?? null),
            localitateId: $intreg($query['localitate'] ?? null),
            deLa: $intreg($query['de_la'] ?? null),
            panaLa: $intreg($query['pana_la'] ?? null),
            eticheta: $text($query['eticheta'] ?? null, 60),
            stare: $stare,
            curatorId: $curatorId,
            sortare: Sortare::dinText(is_string($query['sortare'] ?? null) ? $query['sortare'] : null),
        );
    }
}
