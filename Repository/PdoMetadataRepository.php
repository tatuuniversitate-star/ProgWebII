<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\ElementDublinCore;
use App\Domain\Metadata;

final class PdoMetadataRepository extends PdoRepository implements MetadataRepository
{
    public function dinExponat(int $exponatId): array
    {
        $randuri = $this->ruleaza('SELECT * FROM metadate WHERE exponat_id = :id ORDER BY id ASC', ['id' => $exponatId])->fetchAll();

        return array_map($this->hidrateaza(...), $randuri);
    }

    public function dinExponate(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marcaje = implode(',', array_fill(0, count($ids), '?'));
        $randuri = $this->ruleaza("SELECT * FROM metadate WHERE exponat_id IN ({$marcaje}) ORDER BY id ASC", array_values($ids))->fetchAll();
        $rezultat = [];
        foreach ($randuri as $r) {
            $rezultat[(int) $r['exponat_id']][] = $this->hidrateaza($r);
        }

        return $rezultat;
    }

    public function find(int $id): ?Metadata
    {
        $rand = $this->ruleaza('SELECT * FROM metadate WHERE id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function save(Metadata $metadata): Metadata
    {
        $this->ruleaza(
            'INSERT INTO metadate (exponat_id, element, valoare, limba) VALUES (:exponat, :element, :valoare, :limba)',
            [
                'exponat' => $metadata->exponatId,
                'element' => $metadata->element->value,
                'valoare' => $metadata->valoare,
                'limba' => $metadata->limba,
            ],
        );
        $metadata->atribuieId($this->ultimulId());

        return $metadata;
    }

    public function update(Metadata $metadata): void
    {
        $this->ruleaza(
            'UPDATE metadate SET element = :element, valoare = :valoare, limba = :limba WHERE id = :id AND exponat_id = :exponat',
            ['element' => $metadata->element->value, 'valoare' => $metadata->valoare, 'limba' => $metadata->limba, 'id' => $metadata->id, 'exponat' => $metadata->exponatId],
        );
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM metadate WHERE id = :id', ['id' => $id]);
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Metadata
    {
        return new Metadata(
            exponatId: (int) $r['exponat_id'],
            element: ElementDublinCore::from((string) $r['element']),
            valoare: (string) $r['valoare'],
            limba: $r['limba'] !== null ? (string) $r['limba'] : null,
            id: (int) $r['id'],
        );
    }
}
