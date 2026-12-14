<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Rol;
use App\Service\TokenService;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class TokenServiceTest extends TestCase
{
    private TestApp $app;
    private TokenService $tokenuri;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->tokenuri = $this->app->get(TokenService::class);
    }

    public function testTokenulEsteAleatoriuSiAreFormatulCunoscut(): void
    {
        $u = $this->app->utilizator();
        $a = $this->tokenuri->emite($u, 'a');
        $b = $this->tokenuri->emite($u, 'b');

        $this->assertMatchesRegularExpression('/^mv_[a-f0-9]{64}$/', $a['token']);
        $this->assertNotSame($a['token'], $b['token']);
    }

    public function testInBazaDeDateSeStocheazaDoarHashul(): void
    {
        $token = $this->tokenuri->emite($this->app->utilizator(), 'test')['token'];

        $continut = (string) json_encode($this->app->pdo()->query('SELECT * FROM tokenuri_api')->fetchAll());

        $this->assertStringNotContainsString($token, $continut);
        $this->assertStringContainsString(hash('sha256', $token), $continut);
    }

    public function testAutentificareaCuToken(): void
    {
        $u = $this->app->utilizator(Rol::Curator);
        $token = $this->tokenuri->emite($u, 'test')['token'];

        $this->assertSame($u->id, $this->tokenuri->autentifica($token)?->id);
        $this->assertNull($this->tokenuri->autentifica($token . 'x'));
        $this->assertNull($this->tokenuri->autentifica('mv_' . str_repeat('0', 64)));
        $this->assertNull($this->tokenuri->autentifica(''));
        $this->assertNull($this->tokenuri->autentifica("mv_' OR 1=1 --"));
    }

    public function testTokenulExpira(): void
    {
        $token = $this->tokenuri->emite($this->app->utilizator(), 'scurt', 7)['token'];

        $this->app->ceas->avanseaza('+6 days');
        $this->assertNotNull($this->tokenuri->autentifica($token));

        $this->app->ceas->avanseaza('+2 days');
        $this->assertNull($this->tokenuri->autentifica($token));
    }

    public function testValabilitateaEsteLimitata(): void
    {
        $r = $this->tokenuri->emite($this->app->utilizator(), 'lung', 100000);

        $zile = ($r['expira_la']->getTimestamp() - $this->app->ceas->acum()->getTimestamp()) / 86400;
        $this->assertEqualsWithDelta(365, $zile, 0.01);
    }

    public function testRevocareaFunctioneazaDoarPentruProprietar(): void
    {
        $a = $this->app->utilizator();
        $b = $this->app->utilizator();
        $token = $this->tokenuri->emite($a, 'al lui A')['token'];
        $id = $this->tokenuri->lista($a)[0]['id'];

        $this->assertFalse($this->tokenuri->revoca($b, $id), 'B nu poate revoca tokenul lui A');
        $this->assertNotNull($this->tokenuri->autentifica($token));

        $this->assertTrue($this->tokenuri->revoca($a, $id));
        $this->assertNull($this->tokenuri->autentifica($token));
        $this->assertSame([], $this->tokenuri->lista($a));
    }

    public function testUltimaFolosireSeActualizeazaCuRaritate(): void
    {
        $u = $this->app->utilizator();
        $token = $this->tokenuri->emite($u, 'x')['token'];

        $this->tokenuri->autentifica($token);
        $prima = $this->tokenuri->lista($u)[0]['ultima_folosire'];
        $this->app->ceas->avanseaza('+1 minute');
        $this->tokenuri->autentifica($token);

        $this->assertNotNull($prima);
        $this->assertSame($prima, $this->tokenuri->lista($u)[0]['ultima_folosire'], 'Nu se scrie în baza de date la fiecare cerere');
    }
}
