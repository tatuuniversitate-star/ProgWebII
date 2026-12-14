<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Metadata;

interface MetadataRepository
{
    /** @return list<Metadata> */
    public function dinExponat(int $exponatId): array;

    /**
     * @param list<int> $ids
     * @return array<int,list<Metadata>> metadatele grupate pe exponat
     */
    public function dinExponate(array $ids): array;

    public function find(int $id): ?Metadata;

    public function save(Metadata $metadata): Metadata;

    public function update(Metadata $metadata): void;

    public function delete(int $id): void;
}
