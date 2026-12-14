<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Comentariu;
use DateTimeImmutable;

final class PdoComentariuRepository extends PdoRepository implements ComentariuRepository
{
    private const string SELECT = 'SELECT c.*, u.nume AS autor_nume FROM comentarii c JOIN utilizatori u ON u.id = c.utilizator_id';

    public function dinExponat(int $exponatId, int $limita = 100): array
    {
        $randuri = $this->ruleaza(
            self::SELECT . ' WHERE c.exponat_id = :id ORDER BY c.creat_la DESC, c.id DESC LIMIT :limita',
            ['id' => $exponatId, 'limita' => $limita],
        )->fetchAll();

        return array_map($this->hidrateaza(...), $randuri);
    }

    public function find(int $id): ?Comentariu
    {
        $rand = $this->ruleaza(self::SELECT . ' WHERE c.id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function save(Comentariu $comentariu): Comentariu
    {
        $this->ruleaza(
            'INSERT INTO comentarii (exponat_id, utilizator_id, text, creat_la) VALUES (:exponat, :utilizator, :text, :creat)',
            [
                'exponat' => $comentariu->exponatId,
                'utilizator' => $comentariu->utilizatorId,
                'text' => $comentariu->text,
                'creat' => $this->dataSql($comentariu->creatLa),
            ],
        );
        $comentariu->atribuieId($this->ultimulId());

        return $comentariu;
    }

    public function actualizeaza(int $id, string $text): void
    {
        $this->ruleaza('UPDATE comentarii SET text = :text WHERE id = :id', ['text' => $text, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM comentarii WHERE id = :id', ['id' => $id]);
    }

    public function numaraDeLa(int $utilizatorId, DateTimeImmutable $de): int
    {
        return (int) $this->ruleaza(
            'SELECT COUNT(*) FROM comentarii WHERE utilizator_id = :u AND creat_la >= :de',
            ['u' => $utilizatorId, 'de' => $this->dataSql($de)],
        )->fetchColumn();
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Comentariu
    {
        return new Comentariu(
            exponatId: (int) $r['exponat_id'],
            utilizatorId: (int) $r['utilizator_id'],
            text: (string) $r['text'],
            creatLa: $this->dinSql((string) $r['creat_la']),
            autorNume: (string) $r['autor_nume'],
            id: (int) $r['id'],
        );
    }
}
