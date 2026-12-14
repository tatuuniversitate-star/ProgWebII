<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use PDO;
use Throwable;

final class Database
{
    public static function conecteaza(Config $config): PDO
    {
        $dsn = $config->string('DB_DSN');
        $driver = strstr($dsn, ':', true) ?: '';
        if ($driver === 'sqlite') {
            $cale = substr($dsn, 7);
            if ($cale !== '' && $cale !== ':memory:' && !str_starts_with($cale, '/')) {
                $dsn = 'sqlite:' . $config->cale($cale);
            }
        }

        $pdo = new PDO($dsn, $config->string('DB_USER') ?: null, $config->string('DB_PASS') ?: null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        if ($driver === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON');
        }

        return $pdo;
    }

    /**
     * Execută $operatie într-o tranzacție. Dacă există deja una activă
     * (de exemplu importul în masă), operația se alătură ei.
     *
     * @template T
     * @param Closure(): T $operatie
     * @return T
     */
    public static function tranzactie(PDO $pdo, Closure $operatie): mixed
    {
        if ($pdo->inTransaction()) {
            return $operatie();
        }

        $pdo->beginTransaction();
        try {
            $rezultat = $operatie();
            $pdo->commit();

            return $rezultat;
        } catch (Throwable $e) {
            if (self::esteActiva($pdo)) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** Verificare separată: după un commit eșuat tranzacția poate fi deja închisă. */
    private static function esteActiva(PDO $pdo): bool
    {
        return $pdo->inTransaction();
    }
}
