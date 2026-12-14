<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;

final class ApiTokenRepository extends PdoRepository
{
    public function salveaza(int $utilizatorId, string $nume, string $hash, DateTimeImmutable $creat, DateTimeImmutable $expira): int
    {
        $this->ruleaza(
            'INSERT INTO tokenuri_api (utilizator_id, nume, token_hash, creat_la, expira_la) VALUES (:u, :nume, :hash, :creat, :expira)',
            ['u' => $utilizatorId, 'nume' => $nume, 'hash' => $hash, 'creat' => $this->dataSql($creat), 'expira' => $this->dataSql($expira)],
        );

        return $this->ultimulId();
    }

    /** @return array{id:int,utilizator_id:int,expira_la:string,ultima_folosire:?string}|null */
    public function dupaHash(string $hash): ?array
    {
        $r = $this->ruleaza('SELECT id, utilizator_id, expira_la, ultima_folosire FROM tokenuri_api WHERE token_hash = :hash', ['hash' => $hash])->fetch();
        if (!$r) {
            return null;
        }

        return [
            'id' => (int) $r['id'],
            'utilizator_id' => (int) $r['utilizator_id'],
            'expira_la' => (string) $r['expira_la'],
            'ultima_folosire' => $r['ultima_folosire'] !== null ? (string) $r['ultima_folosire'] : null,
        ];
    }

    public function marcheazaFolosit(int $id, DateTimeImmutable $acum): void
    {
        $this->ruleaza('UPDATE tokenuri_api SET ultima_folosire = :acum WHERE id = :id', ['acum' => $this->dataSql($acum), 'id' => $id]);
    }

    /** @return list<array{id:int,nume:string,creat_la:string,expira_la:string,ultima_folosire:?string}> */
    public function dinUtilizator(int $utilizatorId): array
    {
        $randuri = $this->ruleaza(
            'SELECT id, nume, creat_la, expira_la, ultima_folosire FROM tokenuri_api WHERE utilizator_id = :u ORDER BY id DESC',
            ['u' => $utilizatorId],
        )->fetchAll();

        return array_map(static fn(array $r): array => [
            'id' => (int) $r['id'],
            'nume' => (string) $r['nume'],
            'creat_la' => (string) $r['creat_la'],
            'expira_la' => (string) $r['expira_la'],
            'ultima_folosire' => $r['ultima_folosire'] !== null ? (string) $r['ultima_folosire'] : null,
        ], $randuri);
    }

    /** Șterge doar tokenul care aparține utilizatorului (fără acces la tokenurile altora, A01). */
    public function sterge(int $id, int $utilizatorId): bool
    {
        return $this->ruleaza('DELETE FROM tokenuri_api WHERE id = :id AND utilizator_id = :u', ['id' => $id, 'u' => $utilizatorId])->rowCount() > 0;
    }
}
