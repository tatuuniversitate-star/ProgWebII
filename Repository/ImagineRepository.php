<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Imagine;

interface ImagineRepository
{
    public function find(int $id): ?Imagine;

    /** @return list<Imagine> */
    public function dinExponat(int $exponatId): array;

    /**
     * @param list<int> $ids
     * @return array<int,list<string>> tipurile MIME distincte ale imaginilor fiecărui exponat
     */
    public function tipuriMime(array $ids): array;

    public function save(Imagine $imagine): Imagine;

    public function actualizeazaTextAlternativ(int $id, string $text): void;

    public function delete(int $id): void;

    public function numara(int $exponatId): int;

    /** Marchează o singură imagine ca principală pentru exponat. */
    public function seteazaPrincipala(int $exponatId, int $imagineId): void;
}
