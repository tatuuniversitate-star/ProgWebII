<?php

declare(strict_types=1);

namespace App\Domain;

use DateTimeImmutable;

final class Comentariu
{
    use AreId;

    public function __construct(
        public readonly int $exponatId,
        public readonly int $utilizatorId,
        public readonly string $text,
        public readonly DateTimeImmutable $creatLa,
        public readonly ?string $autorNume = null,
        ?int $id = null,
    ) {
        if ($id !== null) {
            $this->id = $id;
        }
    }
}
