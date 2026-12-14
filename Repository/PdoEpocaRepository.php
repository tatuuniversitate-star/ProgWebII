<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Epoca;

final class PdoEpocaRepository extends PdoRepository implements EpocaRepository
{
    public function toate(): array
    {
        $randuri = $this->ruleaza('SELECT * FROM epoci ORDER BY an_start ASC, id ASC')->fetchAll();

        return array_map($this->hidrateaza(...), $randuri);
    }

    public function find(int $id): ?Epoca
    {
        $rand = $this->ruleaza('SELECT * FROM epoci WHERE id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function findBySlug(string $slug): ?Epoca
    {
        $rand = $this->ruleaza('SELECT * FROM epoci WHERE slug = :slug', ['slug' => $slug])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function save(Epoca $epoca): Epoca
    {
        $parametri = [
            'nume' => $epoca->nume,
            'slug' => $epoca->slug,
            'start' => $epoca->anStart,
            'sfarsit' => $epoca->anSfarsit,
            'descriere' => $epoca->descriere,
        ];
        if ($epoca->id === null) {
            $this->ruleaza(
                'INSERT INTO epoci (nume, slug, an_start, an_sfarsit, descriere) VALUES (:nume, :slug, :start, :sfarsit, :descriere)',
                $parametri,
            );
            $epoca->atribuieId($this->ultimulId());

            return $epoca;
        }
        $this->ruleaza(
            'UPDATE epoci SET nume = :nume, slug = :slug, an_start = :start, an_sfarsit = :sfarsit, descriere = :descriere WHERE id = :id',
            $parametri + ['id' => $epoca->id],
        );

        return $epoca;
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM epoci WHERE id = :id', ['id' => $id]);
    }

    public function numaraExponate(int $id): int
    {
        return (int) $this->ruleaza('SELECT COUNT(*) FROM exponate WHERE epoca_id = :id', ['id' => $id])->fetchColumn();
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Epoca
    {
        return new Epoca(
            nume: (string) $r['nume'],
            slug: (string) $r['slug'],
            anStart: (int) $r['an_start'],
            anSfarsit: (int) $r['an_sfarsit'],
            descriere: $r['descriere'] !== null ? (string) $r['descriere'] : null,
            id: (int) $r['id'],
        );
    }
}
