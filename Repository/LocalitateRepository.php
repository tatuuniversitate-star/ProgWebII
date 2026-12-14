<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Localitate;

interface LocalitateRepository
{
    /** @return list<Localitate> în ordine alfabetică */
    public function toate(): array;

    public function find(int $id): ?Localitate;

    public function save(Localitate $localitate): Localitate;

    public function delete(int $id): void;

    public function numaraExponate(int $id): int;
}
