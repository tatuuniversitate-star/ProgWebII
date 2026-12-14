<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Localitate;

final class PdoLocalitateRepository extends PdoRepository implements LocalitateRepository
{
    public function toate(): array
    {
        $randuri = $this->ruleaza('SELECT * FROM localitati ORDER BY nume ASC')->fetchAll();

        return array_map($this->hidrateaza(...), $randuri);
    }

    public function find(int $id): ?Localitate
    {
        $rand = $this->ruleaza('SELECT * FROM localitati WHERE id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function save(Localitate $localitate): Localitate
    {
        $parametri = [
            'nume' => $localitate->nume,
            'regiune' => $localitate->regiune,
            'tara' => $localitate->tara,
            'lat' => $localitate->latitudine,
            'lng' => $localitate->longitudine,
            'wiki' => $localitate->titluWikipedia,
        ];
        if ($localitate->id === null) {
            $this->ruleaza(
                'INSERT INTO localitati (nume, regiune, tara, latitudine, longitudine, titlu_wikipedia) VALUES (:nume, :regiune, :tara, :lat, :lng, :wiki)',
                $parametri,
            );
            $localitate->atribuieId($this->ultimulId());

            return $localitate;
        }
        $this->ruleaza(
            'UPDATE localitati SET nume = :nume, regiune = :regiune, tara = :tara, latitudine = :lat, longitudine = :lng, titlu_wikipedia = :wiki WHERE id = :id',
            $parametri + ['id' => $localitate->id],
        );

        return $localitate;
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM localitati WHERE id = :id', ['id' => $id]);
    }

    public function numaraExponate(int $id): int
    {
        return (int) $this->ruleaza('SELECT COUNT(*) FROM exponate WHERE localitate_id = :id', ['id' => $id])->fetchColumn();
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Localitate
    {
        return new Localitate(
            nume: (string) $r['nume'],
            regiune: $r['regiune'] !== null ? (string) $r['regiune'] : null,
            tara: (string) $r['tara'],
            latitudine: $r['latitudine'] !== null ? (float) $r['latitudine'] : null,
            longitudine: $r['longitudine'] !== null ? (float) $r['longitudine'] : null,
            titluWikipedia: $r['titlu_wikipedia'] !== null ? (string) $r['titlu_wikipedia'] : null,
            id: (int) $r['id'],
        );
    }
}
