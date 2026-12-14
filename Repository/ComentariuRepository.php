<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Comentariu;
use DateTimeImmutable;

interface ComentariuRepository
{
    /** @return list<Comentariu> cele mai noi primele */
    public function dinExponat(int $exponatId, int $limita = 100): array;

    public function find(int $id): ?Comentariu;

    public function save(Comentariu $comentariu): Comentariu;

    public function actualizeaza(int $id, string $text): void;

    public function delete(int $id): void;

    public function numaraDeLa(int $utilizatorId, DateTimeImmutable $de): int;
}
