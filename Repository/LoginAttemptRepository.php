<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;

final class LoginAttemptRepository extends PdoRepository
{
    public function inregistreaza(string $cheie, DateTimeImmutable $moment): void
    {
        $this->ruleaza('INSERT INTO incercari_login (cheie, creat_la) VALUES (:c, :la)', ['c' => $cheie, 'la' => $this->dataSql($moment)]);
    }

    public function numara(string $cheie, DateTimeImmutable $de): int
    {
        return (int) $this->ruleaza(
            'SELECT COUNT(*) FROM incercari_login WHERE cheie = :c AND creat_la >= :de',
            ['c' => $cheie, 'de' => $this->dataSql($de)],
        )->fetchColumn();
    }

    public function celMaiVechi(string $cheie, DateTimeImmutable $de): ?DateTimeImmutable
    {
        $valoare = $this->ruleaza(
            'SELECT MIN(creat_la) FROM incercari_login WHERE cheie = :c AND creat_la >= :de',
            ['c' => $cheie, 'de' => $this->dataSql($de)],
        )->fetchColumn();

        return is_string($valoare) ? $this->dinSql($valoare) : null;
    }

    public function sterge(string $cheie): void
    {
        $this->ruleaza('DELETE FROM incercari_login WHERE cheie = :c', ['c' => $cheie]);
    }

    public function curata(DateTimeImmutable $inainteDe): void
    {
        $this->ruleaza('DELETE FROM incercari_login WHERE creat_la < :de', ['de' => $this->dataSql($inainteDe)]);
    }
}
