<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\Pagina;
use App\Domain\Rol;
use App\Domain\Utilizator;

final class PdoUtilizatorRepository extends PdoRepository implements UtilizatorRepository
{
    public function find(int $id): ?Utilizator
    {
        $rand = $this->ruleaza('SELECT * FROM utilizatori WHERE id = :id', ['id' => $id])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function findByEmail(string $email): ?Utilizator
    {
        $rand = $this->ruleaza('SELECT * FROM utilizatori WHERE email = :email', ['email' => mb_strtolower(trim($email))])->fetch();

        return $rand ? $this->hidrateaza($rand) : null;
    }

    public function save(Utilizator $utilizator): Utilizator
    {
        if ($utilizator->id === null) {
            $this->ruleaza(
                'INSERT INTO utilizatori (nume, email, parola_hash, rol, creat_la) VALUES (:nume, :email, :hash, :rol, :creat)',
                [
                    'nume' => $utilizator->nume,
                    'email' => $utilizator->email,
                    'hash' => $utilizator->parolaHash,
                    'rol' => $utilizator->rol->value,
                    'creat' => $this->dataSql($utilizator->creatLa),
                ],
            );
            $utilizator->atribuieId($this->ultimulId());

            return $utilizator;
        }
        $this->ruleaza(
            'UPDATE utilizatori SET nume = :nume, email = :email, parola_hash = :hash, rol = :rol WHERE id = :id',
            [
                'nume' => $utilizator->nume,
                'email' => $utilizator->email,
                'hash' => $utilizator->parolaHash,
                'rol' => $utilizator->rol->value,
                'id' => $utilizator->id,
            ],
        );

        return $utilizator;
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM utilizatori WHERE id = :id', ['id' => $id]);
    }

    public function pagina(int $pagina, int $perPagina): Pagina
    {
        $pagina = max(1, $pagina);
        $total = (int) $this->ruleaza('SELECT COUNT(*) FROM utilizatori')->fetchColumn();
        $st = $this->ruleaza(
            'SELECT * FROM utilizatori ORDER BY creat_la DESC, id DESC LIMIT :lim OFFSET :off',
            ['lim' => $perPagina, 'off' => ($pagina - 1) * $perPagina],
        );

        return new Pagina(array_map($this->hidrateaza(...), $st->fetchAll()), $total, $pagina, $perPagina);
    }

    public function numaraAdmini(): int
    {
        return (int) $this->ruleaza("SELECT COUNT(*) FROM utilizatori WHERE rol = 'admin'")->fetchColumn();
    }

    public function numaraExponate(int $id): int
    {
        return (int) $this->ruleaza('SELECT COUNT(*) FROM exponate WHERE curator_id = :id', ['id' => $id])->fetchColumn();
    }

    /** @param array<string,mixed> $r */
    private function hidrateaza(array $r): Utilizator
    {
        return new Utilizator(
            nume: (string) $r['nume'],
            email: (string) $r['email'],
            parolaHash: (string) $r['parola_hash'],
            rol: Rol::from((string) $r['rol']),
            creatLa: $this->dinSql((string) $r['creat_la']),
            id: (int) $r['id'],
        );
    }
}
