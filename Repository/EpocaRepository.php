<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Epoca;

interface EpocaRepository
{
    /** @return list<Epoca> în ordine cronologică */
    public function toate(): array;

    public function find(int $id): ?Epoca;

    public function findBySlug(string $slug): ?Epoca;

    public function save(Epoca $epoca): Epoca;

    public function delete(int $id): void;

    public function numaraExponate(int $id): int;
}
