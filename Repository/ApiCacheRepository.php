<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;

final class ApiCacheRepository extends PdoRepository
{
    public function get(string $cheie, DateTimeImmutable $acum): ?string
    {
        $valoare = $this->ruleaza(
            'SELECT continut FROM cache_api WHERE cheie = :c AND expira_la > :acum',
            ['c' => $cheie, 'acum' => $this->dataSql($acum)],
        )->fetchColumn();

        return is_string($valoare) ? $valoare : null;
    }

    public function put(string $cheie, string $continut, DateTimeImmutable $expira): void
    {
        $this->ruleaza('DELETE FROM cache_api WHERE cheie = :c', ['c' => $cheie]);
        $this->ruleaza(
            'INSERT INTO cache_api (cheie, continut, expira_la) VALUES (:c, :continut, :expira)',
            ['c' => $cheie, 'continut' => $continut, 'expira' => $this->dataSql($expira)],
        );
    }
}
