<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use RuntimeException;
use Throwable;

/** Executor de migrări SQL, câte un fișier pe schimbare (migrations/<driver>/NNN_nume.sql). */
final class Migrator
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly string $director,
        private readonly Clock $clock,
    ) {}

    /** @return list<string> numele migrărilor aplicate acum */
    public function ruleaza(): array
    {
        $driver = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS migrations (nume VARCHAR(190) NOT NULL PRIMARY KEY, aplicata_la VARCHAR(19) NOT NULL)');
        $interogare = $this->pdo->query('SELECT nume FROM migrations');
        $aplicate = $interogare === false ? [] : $interogare->fetchAll(PDO::FETCH_COLUMN);

        $fisiere = glob($this->director . '/' . $driver . '/*.sql') ?: [];
        sort($fisiere);

        $noi = [];
        foreach ($fisiere as $fisier) {
            $nume = basename($fisier);
            if (in_array($nume, $aplicate, true)) {
                continue;
            }
            // MySQL face commit implicit la instrucțiunile DDL, deci tranzacția are sens doar pe SQLite.
            $intrTranzactie = $driver === 'sqlite';
            if ($intrTranzactie) {
                $this->pdo->beginTransaction();
            }
            try {
                foreach ($this->instructiuni((string) file_get_contents($fisier)) as $sql) {
                    $this->pdo->exec($sql);
                }
                $st = $this->pdo->prepare('INSERT INTO migrations (nume, aplicata_la) VALUES (:nume, :la)');
                $st->execute(['nume' => $nume, 'la' => $this->clock->acum()->format('Y-m-d H:i:s')]);
                if ($intrTranzactie) {
                    $this->pdo->commit();
                }
            } catch (Throwable $e) {
                if ($intrTranzactie && $this->pdo->inTransaction()) {
                    $this->pdo->rollBack();
                }
                throw new RuntimeException("Migrarea {$nume} a eșuat: " . $e->getMessage(), 0, $e);
            }
            $noi[] = $nume;
        }

        return $noi;
    }

    /** @return list<string> */
    public function instructiuni(string $sql): array
    {
        $linii = array_filter(
            preg_split('/\R/', $sql) ?: [],
            static fn(string $l): bool => !str_starts_with(trim($l), '--'),
        );
        $bucati = preg_split('/;\s*(?:\R|$)/', implode("\n", $linii)) ?: [];

        return array_values(array_filter(array_map('trim', $bucati), static fn(string $s): bool => $s !== ''));
    }
}
