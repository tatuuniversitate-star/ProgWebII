<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PDOStatement;

/** Baza comună a repository-urilor: interogări pregătite cu parametri tipați (OWASP A05). */
abstract class PdoRepository
{
    public function __construct(protected readonly PDO $pdo) {}

    /** @param array<int|string,mixed> $parametri */
    protected function ruleaza(string $sql, array $parametri = []): PDOStatement
    {
        $st = $this->pdo->prepare($sql);
        foreach ($parametri as $cheie => $valoare) {
            $nume = is_int($cheie) ? $cheie + 1 : ':' . ltrim($cheie, ':');
            if (is_bool($valoare)) {
                $valoare = (int) $valoare;
            }
            $st->bindValue($nume, $valoare, match (true) {
                is_int($valoare) => PDO::PARAM_INT,
                $valoare === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }
        $st->execute();

        return $st;
    }

    protected function ultimulId(): int
    {
        return (int) $this->pdo->lastInsertId();
    }

    protected function dataSql(DateTimeImmutable $data): string
    {
        return $data->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    protected function dinSql(string $data): DateTimeImmutable
    {
        return new DateTimeImmutable($data, new DateTimeZone('UTC'));
    }

    /** Pentru LIKE ... ESCAPE '!': caracterele speciale ale utilizatorului nu devin metacaractere. */
    protected function modelLike(string $text): string
    {
        return '%' . strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
    }
}
