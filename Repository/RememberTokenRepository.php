<?php

declare(strict_types=1);

namespace App\Repository;

use DateTimeImmutable;

final class RememberTokenRepository extends PdoRepository
{
    public function salveaza(string $selector, string $validatorHash, int $utilizatorId, DateTimeImmutable $expira): void
    {
        $this->ruleaza(
            'INSERT INTO sesiuni_persistente (selector, validator_hash, utilizator_id, expira_la) VALUES (:s, :v, :u, :e)',
            ['s' => $selector, 'v' => $validatorHash, 'u' => $utilizatorId, 'e' => $this->dataSql($expira)],
        );
    }

    /** @return array{validator_hash:string,utilizator_id:int,expira_la:string}|null */
    public function gaseste(string $selector): ?array
    {
        $r = $this->ruleaza('SELECT validator_hash, utilizator_id, expira_la FROM sesiuni_persistente WHERE selector = :s', ['s' => $selector])->fetch();
        if (!$r) {
            return null;
        }

        return ['validator_hash' => (string) $r['validator_hash'], 'utilizator_id' => (int) $r['utilizator_id'], 'expira_la' => (string) $r['expira_la']];
    }

    public function sterge(string $selector): void
    {
        $this->ruleaza('DELETE FROM sesiuni_persistente WHERE selector = :s', ['s' => $selector]);
    }

    public function stergeToate(int $utilizatorId): void
    {
        $this->ruleaza('DELETE FROM sesiuni_persistente WHERE utilizator_id = :u', ['u' => $utilizatorId]);
    }

    public function curataExpirate(DateTimeImmutable $acum): void
    {
        $this->ruleaza('DELETE FROM sesiuni_persistente WHERE expira_la < :acum', ['acum' => $this->dataSql($acum)]);
    }
}
