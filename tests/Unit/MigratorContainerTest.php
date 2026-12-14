<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Container;
use App\Core\Migrator;
use App\Core\SystemClock;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

interface DemoInterfata {}

final class DemoImplementare implements DemoInterfata {}

final class DemoServiciu
{
    public function __construct(public readonly DemoInterfata $dep, public readonly int $numar = 5) {}
}

final class MigratorContainerTest extends TestCase
{
    public function testImpartireaInInstructiuniIgnoraComentariileSiSpatiile(): void
    {
        $m = new Migrator(new PDO('sqlite::memory:'), '/nu-conteaza', new SystemClock());
        $sql = "-- comentariu\nCREATE TABLE a (id INT);\n\n-- alt comentariu\nINSERT INTO a VALUES (1);\nINSERT INTO a VALUES (2);";

        $this->assertSame(['CREATE TABLE a (id INT)', 'INSERT INTO a VALUES (1)', 'INSERT INTO a VALUES (2)'], $m->instructiuni($sql));
    }

    public function testMigrarileSeAplicaOSingurăDataSiInOrdine(): void
    {
        $dir = sys_get_temp_dir() . '/mig-' . bin2hex(random_bytes(4));
        mkdir($dir . '/sqlite', 0777, true);
        file_put_contents($dir . '/sqlite/002_b.sql', 'INSERT INTO t VALUES (2);');
        file_put_contents($dir . '/sqlite/001_a.sql', "CREATE TABLE t (n INT);\nINSERT INTO t VALUES (1);");
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $m = new Migrator($pdo, $dir, new SystemClock());

        try {
            $this->assertSame(['001_a.sql', '002_b.sql'], $m->ruleaza());
            $this->assertSame([], $m->ruleaza());
            $this->assertSame([1, 2], array_map('intval', $pdo->query('SELECT n FROM t ORDER BY n')->fetchAll(PDO::FETCH_COLUMN)));
        } finally {
            array_map('unlink', glob($dir . '/sqlite/*') ?: []);
            rmdir($dir . '/sqlite');
            rmdir($dir);
        }
    }

    public function testOMigrareEsuataEsteAnulataComplet(): void
    {
        $dir = sys_get_temp_dir() . '/mig-' . bin2hex(random_bytes(4));
        mkdir($dir . '/sqlite', 0777, true);
        file_put_contents($dir . '/sqlite/001_rea.sql', "CREATE TABLE t (n INT);\nINSERT INTO nu_exista VALUES (1);");
        $pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

        try {
            try {
                (new Migrator($pdo, $dir, new SystemClock()))->ruleaza();
                $this->fail('Migrarea trebuia să eșueze');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('001_rea.sql', $e->getMessage());
            }
            $tabele = $pdo->query("SELECT name FROM sqlite_master WHERE name = 't'")->fetchAll();
            $this->assertSame([], $tabele, 'Tranzacția trebuia anulată, deci tabela t nu există');
            $this->assertSame(0, (int) $pdo->query('SELECT COUNT(*) FROM migrations')->fetchColumn());
        } finally {
            array_map('unlink', glob($dir . '/sqlite/*') ?: []);
            rmdir($dir . '/sqlite');
            rmdir($dir);
        }
    }

    public function testContainerulCreeazaServiciiPrinAutowiring(): void
    {
        $c = new Container();
        $c->leaga(DemoInterfata::class, static fn(): DemoInterfata => new DemoImplementare());

        $serviciu = $c->get(DemoServiciu::class);

        $this->assertInstanceOf(DemoImplementare::class, $serviciu->dep);
        $this->assertSame(5, $serviciu->numar, 'Parametrul scalar cu valoare implicită se completează automat');
        $this->assertSame($serviciu, $c->get(DemoServiciu::class), 'Serviciile sunt create o singură dată');
    }

    public function testContainerulRefuzaInterfetelorFaraLegatura(): void
    {
        $this->expectException(RuntimeException::class);
        (new Container())->get(DemoInterfata::class);
    }

    public function testContainerulRefuzaClaseleInexistente(): void
    {
        $this->expectException(RuntimeException::class);
        (new Container())->get('App\\NuExista'); // @phpstan-ignore-line
    }
}
