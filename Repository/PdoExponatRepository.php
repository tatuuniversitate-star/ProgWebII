<?php

declare(strict_types=1);

namespace App\Repository;

use App\Core\Database;
use App\Domain\CriteriiCautare;
use App\Domain\Exponat;
use App\Domain\ExponatVedere;
use App\Domain\Pagina;
use App\Domain\Precizie;
use App\Domain\StareExponat;
use App\Istorie\DataIstorica;

final class PdoExponatRepository extends PdoRepository implements ExponatRepository
{
    private const string SELECT_VEDERE = <<<'SQL'
        SELECT e.*, ep.nume AS epoca_nume, l.nume AS localitate_nume, u.nume AS curator_nume,
               (SELECT i.id FROM imagini i WHERE i.exponat_id = e.id ORDER BY i.principala DESC, i.id ASC LIMIT 1) AS imagine_id
        FROM exponate e
        JOIN epoci ep ON ep.id = e.epoca_id
        JOIN utilizatori u ON u.id = e.curator_id
        LEFT JOIN localitati l ON l.id = e.localitate_id
        SQL;

    public function find(int $id): ?Exponat
    {
        $rand = $this->ruleaza('SELECT * FROM exponate WHERE id = :id', ['id' => $id])->fetch();
        if (!$rand) {
            return null;
        }

        return $this->hidrateaza($rand, $this->incarcaEtichete([$id])[$id] ?? []);
    }

    public function findVedere(int $id): ?ExponatVedere
    {
        $rand = $this->ruleaza(self::SELECT_VEDERE . ' WHERE e.id = :id', ['id' => $id])->fetch();
        if (!$rand) {
            return null;
        }

        return $this->vederi([$rand])[0];
    }

    public function save(Exponat $exponat): Exponat
    {
        return Database::tranzactie($this->pdo, function () use ($exponat): Exponat {
            $comune = [
                'titlu' => $exponat->titlu,
                'descriere' => $exponat->descriere,
                'data_text' => $exponat->data->text,
                'an_start' => $exponat->data->start,
                'an_sfarsit' => $exponat->data->sfarsit,
                'precizie' => $exponat->data->precizie->value,
                'circa' => $exponat->data->circa,
                'epoca' => $exponat->epocaId,
                'localitate' => $exponat->localitateId,
                'stare' => $exponat->stare->value,
                'actualizat' => $this->dataSql($exponat->actualizatLa),
            ];
            if ($exponat->id === null) {
                $this->ruleaza(
                    'INSERT INTO exponate (titlu, descriere, data_text, an_start, an_sfarsit, data_precizie, data_circa, epoca_id, localitate_id, curator_id, stare, vizualizari, creat_la, actualizat_la)
                     VALUES (:titlu, :descriere, :data_text, :an_start, :an_sfarsit, :precizie, :circa, :epoca, :localitate, :curator, :stare, 0, :creat, :actualizat)',
                    $comune + ['curator' => $exponat->curatorId, 'creat' => $this->dataSql($exponat->creatLa)],
                );
                $exponat->atribuieId($this->ultimulId());
            } else {
                $this->ruleaza(
                    'UPDATE exponate SET titlu = :titlu, descriere = :descriere, data_text = :data_text, an_start = :an_start, an_sfarsit = :an_sfarsit,
                            data_precizie = :precizie, data_circa = :circa, epoca_id = :epoca, localitate_id = :localitate, stare = :stare, actualizat_la = :actualizat
                     WHERE id = :id',
                    $comune + ['id' => $exponat->id],
                );
            }
            $this->sincronizeazaEtichete((int) $exponat->id, $exponat->etichete);

            return $exponat;
        });
    }

    public function delete(int $id): void
    {
        $this->ruleaza('DELETE FROM exponate WHERE id = :id', ['id' => $id]);
    }

    public function cauta(CriteriiCautare $criterii, int $pagina, int $perPagina): Pagina
    {
        $pagina = max(1, $pagina);
        $perPagina = max(1, min(60, $perPagina));
        [$where, $parametri] = $this->conditii($criterii);

        $total = (int) $this->ruleaza("SELECT COUNT(*) FROM exponate e {$where}", $parametri)->fetchColumn();
        $randuri = $this->ruleaza(
            self::SELECT_VEDERE . " {$where} ORDER BY {$criterii->sortare->sql()} LIMIT :limita OFFSET :decalaj",
            $parametri + ['limita' => $perPagina, 'decalaj' => ($pagina - 1) * $perPagina],
        )->fetchAll();

        return new Pagina($this->vederi($randuri), $total, $pagina, $perPagina);
    }

    public function cronologie(CriteriiCautare $criterii, int $limita = 300): array
    {
        [$where, $parametri] = $this->conditii($criterii);
        $randuri = $this->ruleaza(
            self::SELECT_VEDERE . " {$where} ORDER BY {$criterii->sortare->sql()} LIMIT :limita",
            $parametri + ['limita' => max(1, min(1000, $limita))],
        )->fetchAll();

        return $this->vederi($randuri);
    }

    public function pentruExport(?int $curatorId, bool $doarPublicate, int $limita = 5000): array
    {
        $criterii = new CriteriiCautare(stare: $doarPublicate ? StareExponat::Publicat : null, curatorId: $curatorId);

        return $this->cronologie($criterii, $limita);
    }

    public function incrementeazaVizualizari(int $id): void
    {
        $this->ruleaza('UPDATE exponate SET vizualizari = vizualizari + 1 WHERE id = :id', ['id' => $id]);
    }

    public function numara(?StareExponat $stare = null, ?int $curatorId = null): int
    {
        $conditii = [];
        $parametri = [];
        if ($stare !== null) {
            $conditii[] = 'stare = :stare';
            $parametri['stare'] = $stare->value;
        }
        if ($curatorId !== null) {
            $conditii[] = 'curator_id = :curator';
            $parametri['curator'] = $curatorId;
        }
        $where = $conditii === [] ? '' : ' WHERE ' . implode(' AND ', $conditii);

        return (int) $this->ruleaza('SELECT COUNT(*) FROM exponate' . $where, $parametri)->fetchColumn();
    }

    public function sugestii(string $text, int $limita = 8): array
    {
        $randuri = $this->ruleaza(
            "SELECT id, titlu, data_text FROM exponate e WHERE e.stare = 'publicat' AND e.titlu LIKE :q ESCAPE '!' ORDER BY e.titlu ASC LIMIT :limita",
            ['q' => $this->modelLike($text), 'limita' => max(1, min(20, $limita))],
        )->fetchAll();

        return array_map(
            static fn(array $r): array => ['id' => (int) $r['id'], 'titlu' => (string) $r['titlu'], 'data_text' => (string) $r['data_text']],
            $randuri,
        );
    }

    public function etichetePopulare(int $limita = 20): array
    {
        $randuri = $this->ruleaza(
            "SELECT t.nume, COUNT(*) AS total
             FROM etichete t
             JOIN exponat_eticheta ee ON ee.eticheta_id = t.id
             JOIN exponate e ON e.id = ee.exponat_id AND e.stare = 'publicat'
             GROUP BY t.id, t.nume
             ORDER BY total DESC, t.nume ASC
             LIMIT :limita",
            ['limita' => $limita],
        )->fetchAll();

        return array_map(static fn(array $r): array => ['nume' => (string) $r['nume'], 'total' => (int) $r['total']], $randuri);
    }

    public function numaraPeEpoca(): array
    {
        $randuri = $this->ruleaza("SELECT epoca_id, COUNT(*) AS total FROM exponate WHERE stare = 'publicat' GROUP BY epoca_id")->fetchAll();
        $rezultat = [];
        foreach ($randuri as $r) {
            $rezultat[(int) $r['epoca_id']] = (int) $r['total'];
        }

        return $rezultat;
    }

    public function existaDuplicat(int $curatorId, string $titlu, string $dataText): bool
    {
        return (int) $this->ruleaza(
            'SELECT COUNT(*) FROM exponate WHERE curator_id = :curator AND titlu = :titlu AND data_text = :data',
            ['curator' => $curatorId, 'titlu' => $titlu, 'data' => $dataText],
        )->fetchColumn() > 0;
    }

    /**
     * Condițiile WHERE ale căutării. Toate valorile utilizatorului sunt parametri legați.
     *
     * @return array{0:string,1:array<string,mixed>}
     */
    private function conditii(CriteriiCautare $c): array
    {
        $conditii = [];
        $p = [];
        if ($c->stare !== null) {
            $conditii[] = 'e.stare = :stare';
            $p['stare'] = $c->stare->value;
        }
        if ($c->curatorId !== null) {
            $conditii[] = 'e.curator_id = :curator';
            $p['curator'] = $c->curatorId;
        }
        if ($c->epocaId !== null) {
            $conditii[] = 'e.epoca_id = :epoca';
            $p['epoca'] = $c->epocaId;
        }
        if ($c->localitateId !== null) {
            $conditii[] = 'e.localitate_id = :localitate';
            $p['localitate'] = $c->localitateId;
        }
        if ($c->deLa !== null) {
            $conditii[] = 'e.an_sfarsit >= :de_la';
            $p['de_la'] = $c->deLa;
        }
        if ($c->panaLa !== null) {
            $conditii[] = 'e.an_start <= :pana_la';
            $p['pana_la'] = $c->panaLa;
        }
        if ($c->eticheta !== null) {
            $conditii[] = 'EXISTS (SELECT 1 FROM exponat_eticheta x JOIN etichete t0 ON t0.id = x.eticheta_id WHERE x.exponat_id = e.id AND t0.nume = :eticheta)';
            $p['eticheta'] = mb_strtolower($c->eticheta);
        }
        if ($c->q !== null) {
            $like = $this->modelLike($c->q);
            $conditii[] = "(e.titlu LIKE :q1 ESCAPE '!' OR e.descriere LIKE :q2 ESCAPE '!' OR e.data_text LIKE :q3 ESCAPE '!'
                OR EXISTS (SELECT 1 FROM metadate m WHERE m.exponat_id = e.id AND m.valoare LIKE :q4 ESCAPE '!')
                OR EXISTS (SELECT 1 FROM exponat_eticheta x2 JOIN etichete t2 ON t2.id = x2.eticheta_id WHERE x2.exponat_id = e.id AND t2.nume LIKE :q5 ESCAPE '!')
                OR EXISTS (SELECT 1 FROM localitati l2 WHERE l2.id = e.localitate_id AND l2.nume LIKE :q6 ESCAPE '!'))";
            foreach (['q1', 'q2', 'q3', 'q4', 'q5', 'q6'] as $nume) {
                $p[$nume] = $like;
            }
        }

        return [$conditii === [] ? '' : 'WHERE ' . implode(' AND ', $conditii), $p];
    }

    /**
     * @param list<array<string,mixed>> $randuri
     * @return list<ExponatVedere>
     */
    private function vederi(array $randuri): array
    {
        $etichete = $this->incarcaEtichete(array_map(static fn(array $r): int => (int) $r['id'], $randuri));

        return array_map(
            fn(array $r): ExponatVedere => new ExponatVedere(
                $this->hidrateaza($r, $etichete[(int) $r['id']] ?? []),
                (string) $r['epoca_nume'],
                $r['localitate_nume'] !== null ? (string) $r['localitate_nume'] : null,
                (string) $r['curator_nume'],
                $r['imagine_id'] !== null ? (int) $r['imagine_id'] : null,
            ),
            $randuri,
        );
    }

    /**
     * Etichetele tuturor exponatelor dintr-o listă, cu o singură interogare (fără problema N+1).
     *
     * @param list<int> $ids
     * @return array<int,list<string>>
     */
    private function incarcaEtichete(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $marcaje = implode(',', array_fill(0, count($ids), '?'));
        $randuri = $this->ruleaza(
            "SELECT ee.exponat_id, t.nume FROM exponat_eticheta ee JOIN etichete t ON t.id = ee.eticheta_id WHERE ee.exponat_id IN ({$marcaje}) ORDER BY t.nume ASC",
            array_values($ids),
        )->fetchAll();
        $rezultat = [];
        foreach ($randuri as $r) {
            $rezultat[(int) $r['exponat_id']][] = (string) $r['nume'];
        }

        return $rezultat;
    }

    /** @param list<string> $nume */
    private function sincronizeazaEtichete(int $exponatId, array $nume): void
    {
        $this->ruleaza('DELETE FROM exponat_eticheta WHERE exponat_id = :id', ['id' => $exponatId]);
        foreach (array_unique(array_map('mb_strtolower', $nume)) as $eticheta) {
            $id = $this->ruleaza('SELECT id FROM etichete WHERE nume = :nume', ['nume' => $eticheta])->fetchColumn();
            if ($id === false) {
                $this->ruleaza('INSERT INTO etichete (nume) VALUES (:nume)', ['nume' => $eticheta]);
                $id = $this->ultimulId();
            }
            $this->ruleaza('INSERT INTO exponat_eticheta (exponat_id, eticheta_id) VALUES (:e, :t)', ['e' => $exponatId, 't' => (int) $id]);
        }
    }

    /**
     * @param array<string,mixed> $r
     * @param list<string> $etichete
     */
    private function hidrateaza(array $r, array $etichete): Exponat
    {
        return new Exponat(
            titlu: (string) $r['titlu'],
            descriere: (string) $r['descriere'],
            data: new DataIstorica(
                (string) $r['data_text'],
                (int) $r['an_start'],
                (int) $r['an_sfarsit'],
                Precizie::from((string) $r['data_precizie']),
                (bool) $r['data_circa'],
            ),
            epocaId: (int) $r['epoca_id'],
            localitateId: $r['localitate_id'] !== null ? (int) $r['localitate_id'] : null,
            curatorId: (int) $r['curator_id'],
            stare: StareExponat::from((string) $r['stare']),
            etichete: $etichete,
            creatLa: $this->dinSql((string) $r['creat_la']),
            actualizatLa: $this->dinSql((string) $r['actualizat_la']),
            vizualizari: (int) $r['vizualizari'],
            id: (int) $r['id'],
        );
    }
}
