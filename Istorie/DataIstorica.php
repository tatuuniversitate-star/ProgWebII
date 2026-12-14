<?php

declare(strict_types=1);

namespace App\Istorie;

use App\Domain\Precizie;
use InvalidArgumentException;

/**
 * Data unui exponat, posibil aproximativă („sec. XV”, „c. 1450”, „anii 1930”).
 * Este reținută ca interval de ani [start, sfarsit]; anii înainte de Hristos
 * sunt negativi (1 î.Hr. = −1; nu există anul 0).
 */
final class DataIstorica
{
    /** Mijlocul intervalului, folosit la ordonarea și la încadrarea în epoci. */
    public int $mijloc {
        get => (int) floor(($this->start + $this->sfarsit) / 2);
    }

    public function __construct(
        public readonly string $text,
        public readonly int $start,
        public readonly int $sfarsit,
        public readonly Precizie $precizie,
        public readonly bool $circa = false,
    ) {
        if ($start > $sfarsit) {
            throw new InvalidArgumentException('Începutul intervalului nu poate depăși sfârșitul.');
        }
    }

    public function suprapune(int $deLa, int $panaLa): bool
    {
        return $this->sfarsit >= $deLa && $this->start <= $panaLa;
    }

    public function durata(): int
    {
        return $this->sfarsit - $this->start + 1;
    }
}
