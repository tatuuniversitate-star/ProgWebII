<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Config;
use App\Core\Env;
use App\Exception\ConfigurationException;
use PHPUnit\Framework\TestCase;

final class EnvConfigTest extends TestCase
{
    public function testParseazaFisierulEnv(): void
    {
        $vars = Env::parse(<<<'ENV'
            # comentariu
            APP_ENV=production
            APP_NAME="Muzeul Virtual"
            DB_DSN='mysql:host=db;dbname=m'
            EXPORTAT=export valoare   # comentariu final
            export ALTA=da
            GOL=
            linie invalidă
            ENV);

        $this->assertSame('production', $vars['APP_ENV']);
        $this->assertSame('Muzeul Virtual', $vars['APP_NAME']);
        $this->assertSame('mysql:host=db;dbname=m', $vars['DB_DSN']);
        $this->assertSame('export valoare', $vars['EXPORTAT']);
        $this->assertSame('da', $vars['ALTA']);
        $this->assertSame('', $vars['GOL']);
        $this->assertCount(6, $vars);
    }

    public function testMediulRealAreIntaietateFataDeFisier(): void
    {
        $fisier = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents((string) $fisier, "TEST_PRIORITATE_X=din-fisier\nDOAR_IN_FISIER=1\n");
        putenv('TEST_PRIORITATE_X=din-mediu');

        try {
            $vars = Env::incarca((string) $fisier);
            $this->assertSame('din-mediu', $vars['TEST_PRIORITATE_X']);
            $this->assertSame('1', $vars['DOAR_IN_FISIER']);
        } finally {
            putenv('TEST_PRIORITATE_X');
            @unlink((string) $fisier);
        }
    }

    public function testFisierLipsaNuAruncaEroare(): void
    {
        $this->assertIsArray(Env::incarca('/nu/exista/.env'));
    }

    public function testGetteriiTipati(): void
    {
        $c = new Config(['A' => '12', 'B' => 'abc', 'T' => 'true', 'F' => 'nu', 'L' => 'a, b ,,c', 'APP_ENV' => 'production', 'APP_DEBUG' => 'true'], '/proiect');

        $this->assertSame(12, $c->int('A', 0));
        $this->assertSame(7, $c->int('B', 7));
        $this->assertSame(9, $c->int('LIPSA', 9));
        $this->assertTrue($c->bool('T'));
        $this->assertFalse($c->bool('F', true));
        $this->assertTrue($c->bool('LIPSA', true));
        $this->assertSame(['a', 'b', 'c'], $c->lista('L'));
        $this->assertSame([], $c->lista('LIPSA'));
        $this->assertTrue($c->esteProductie());
        $this->assertFalse($c->debug(), 'Debug-ul nu poate fi activ în producție, chiar dacă APP_DEBUG=true');
    }

    public function testCaleaRelativaSiAbsoluta(): void
    {
        $c = new Config([], '/proiect');

        $this->assertSame('/proiect/var/log', $c->cale('var/log'));
        $this->assertSame('/tmp/x', $c->cale('/tmp/x'));
    }

    public function testCereVariabileLipsa(): void
    {
        $c = new Config(['A' => '1'], '/p');
        $c->cere(['A']);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('DB_DSN');
        $c->cere(['A', 'DB_DSN']);
    }
}
