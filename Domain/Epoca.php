<?php

declare(strict_types=1);

namespace App\Domain;

final class Epoca
{
    use AreId;

    public function __construct(
        public string $nume,
        public string $slug,
        public int $anStart,
        public int $anSfarsit,
        public ?string $descriere = null,
        ?int $id = null,
    ) {
        if ($id !== null) {
            $this->id = $id;
        }
    }
}
