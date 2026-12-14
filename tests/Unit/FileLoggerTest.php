<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\FileLogger;
use PHPUnit\Framework\TestCase;
use Tests\Support\FixedClock;

final class FileLoggerTest extends TestCase
{
    private string $director;

    protected function setUp(): void
    {
        $this->director = sys_get_temp_dir() . '/log-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->director . '/*') ?: [] as $f) {
            unlink($f);
        }
        @rmdir($this->director);
    }

    /** @return list<array<string,mixed>> */
    private function linii(string $fisier): array
    {
        $continut = (string) file_get_contents($this->director . '/' . $fisier);

        return array_map(static fn(string $l): array => json_decode($l, true, 512, JSON_THROW_ON_ERROR), array_filter(explode("\n", $continut)));
    }

    public function testScrieJsonPeLinie(): void
    {
        $log = new FileLogger($this->director, new FixedClock('2026-01-02 03:04:05'));
        $log->info('exponat_creat', ['exponat' => 7]);

        $linii = $this->linii('app.log');
        $this->assertCount(1, $linii);
        $this->assertSame('info', $linii[0]['nivel']);
        $this->assertSame('exponat_creat', $linii[0]['mesaj']);
        $this->assertSame(7, $linii[0]['context']['exponat']);
        $this->assertStringStartsWith('2026-01-02T03:04:05', $linii[0]['t']);
    }

    public function testEvenimenteleDeSecuritateAjungInFisierSeparat(): void
    {
        $log = new FileLogger($this->director, new FixedClock());
        $log->securitate('login_esuat', ['ip' => '1.2.3.4']);
        $log->warning('altceva');

        $this->assertCount(1, $this->linii('securitate.log'));
        $this->assertCount(1, $this->linii('app.log'));
    }

    public function testSecreteleNuAjungInJurnal(): void
    {
        $log = new FileLogger($this->director, new FixedClock());
        $log->securitate('test', ['parola' => 'SuperSecret1', 'token' => 'mv_abc', 'Authorization' => 'Bearer x', 'user' => ['parola' => 'a', 'nume' => 'Ion']]);

        $continut = (string) file_get_contents($this->director . '/securitate.log');
        $this->assertStringNotContainsString('SuperSecret1', $continut);
        $this->assertStringNotContainsString('mv_abc', $continut);
        $this->assertStringNotContainsString('Bearer x', $continut);
        $linie = $this->linii('securitate.log')[0];
        $this->assertSame('[ascuns]', $linie['context']['parola']);
        $this->assertSame('Ion', $linie['context']['user']['nume']);
    }

    public function testMesajeleNuPotInjectaLiniiNoi(): void
    {
        $log = new FileLogger($this->director, new FixedClock());
        $log->securitate("login_esuat\n{\"nivel\":\"info\",\"mesaj\":\"fals\"}", ['email' => "x@y.z\r\nfals"]);

        $continut = (string) file_get_contents($this->director . '/securitate.log');
        $this->assertSame(1, substr_count($continut, "\n"), 'Un singur eveniment = o singură linie');
        $this->assertCount(1, $this->linii('securitate.log'));
    }

    public function testExceptiileSeScrieFaraTraceCompletSiFaraDateSensibile(): void
    {
        $log = new FileLogger($this->director, new FixedClock());
        $log->error('eroare', ['exceptie' => new \RuntimeException("Eroare\nnoua")]);

        $text = $this->linii('app.log')[0]['context']['exceptie'];
        $this->assertStringContainsString('RuntimeException: Eroare noua', $text);
        $this->assertStringNotContainsString("\n", $text);
    }
}
