<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;
use App\Domain\Imagine;

final class PdoImagineRepository extends PdoRepository implements ImagineRepository
{
    public function find(int $id): ?Imagine
    {
        $rand = $this->ruleaza('SELECT * FROM imagini WHERE id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function dinExponat(int $exponatId): array
    {
        $randuri = $this->ruleaza(
            'SELECT * FROM imagini WHERE exponat_id = :id ORDER BY principala DESC, id ASC',
            ['id' => $exponatId],
        )->fetchAll();

        return array_map($this->hidrateaza(...), $randuri);
    }

    public function tipuriMime(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marcaje = implode(',', array_fill(0, count($ids), '?'));
        $randuri = $this->ruleaza("SELECT DISTINCT exponat_id, mime FROM imagini WHERE exponat_id IN ({$marcaje}) ORDER BY mime ASC", array_values($ids))->fetchAll();
        $rezultat = [];
        foreach ($randuri as $r) {
            $rezultat[(int) $r['exponat_id']][] = (string) $r['mime'];
        }

        return $rezultat;
    }

    public function save(Imagine $imagine): Imagine
    {
        $this->ruleaza(
            'INSERT INTO imagini (exponat_id, fisier, nume_original, mime, dimensiune, latime, inaltime, text_alternativ, principala, creat_la)
             VALUES (:exponat, :fisier, :original, :mime, :dimensiune, :latime, :inaltime, :alt, :principala, :creat)',
            [
                'exponat' => $imagine->exponatId,
                'fisier' => $imagine->fisier,
                'original' => $imagine->numeOriginal,
                'mime' => $imagine->mime,
                'dimensiune' => $imagine->dimensiune,
                'latime' => $imagine->latime,
                'inaltime' => $imagine->inaltime,
                'alt' => $imagine->textAlternativ,
                'principala' => $imagine->principala,
                'creat' => $this->dataSql($imagine->creatLa),
            ],
        );
        $imagine->atribuieId($this->ultimulId());

        return $imagine;
    }

    public function actualizeazaTextAlternativ(int $id, string $text): void
    {
        $this->ruleaza('UPDATE imagini SET text_alternativ = :text WHERE id = :id', ['text' => $text, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM imagini WHERE id = :id', ['id' => $id]);
    }

    public function numara(int $exponatId): int
    {
        return (int) $this->ruleaza('SELECT COUNT(*) FROM imagini WHERE exponat_id = :id', ['id' => $exponatId])->fetchColumn();
    }

    public function seteazaPrincipala(int $exponatId, int $imagineId): void
    {
        Database::tranzactie($this->pdo, function () use ($exponatId, $imagineId): void {
            $this->ruleaza('UPDATE imagini SET principala = 0 WHERE exponat_id = :e', ['e' => $exponatId]);
            $this->ruleaza('UPDATE imagini SET principala = 1 WHERE id = :i AND exponat_id = :e', ['i' => $imagineId, 'e' => $exponatId]);
        });
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Imagine
    {
        return new Imagine(
            exponatId: (int) $r['exponat_id'],
            fisier: (string) $r['fisier'],
            numeOriginal: (string) $r['nume_original'],
            mime: (string) $r['mime'],
            dimensiune: (int) $r['dimensiune'],
            latime: (int) $r['latime'],
            inaltime: (int) $r['inaltime'],
            textAlternativ: (string) $r['text_alternativ'],
            principala: (bool) $r['principala'],
            creatLa: $this->dinSql((string) $r['creat_la']),
            id: (int) $r['id'],
        );
    }
}
