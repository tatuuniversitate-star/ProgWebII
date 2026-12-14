<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Pagina;
use App\Domain\Utilizator;

interface UtilizatorRepository
{
    public function find(int $id): ?Utilizator;

    public function findByEmail(string $email): ?Utilizator;

    public function save(Utilizator $utilizator): Utilizator;

    public function delete(int $id): void;

    /** @return Pagina<Utilizator> */
    public function pagina(int $pagina, int $perPagina): Pagina;

    public function numaraAdmini(): int;

    public function numaraExponate(int $id): int;
}
