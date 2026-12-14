<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Acces;
use App\Exception\MethodNotAllowedException;
use App\Exception\NotFoundException;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private function router(): Router
    {
        $r = new Router();
        $r->get('/', [self::class, 'acasa'], Acces::Public);
        $r->get('/exponate/{id:int}', [self::class, 'arata'], Acces::Public);
        $r->post('/exponate/{id:int}', [self::class, 'salveaza'], Acces::Curator);
        $r->get('/epoci/{slug:slug}', [self::class, 'epoca'], Acces::Public);
        $r->get('/export/exponate.json', [self::class, 'export'], Acces::Public);

        return $r;
    }

    public function testPotriveșteRutaSimpla(): void
    {
        [$ruta, $parametri] = $this->router()->potriveste('GET', '/');

        $this->assertSame([self::class, 'acasa'], $ruta->handler);
        $this->assertSame([], $parametri);
    }

    public function testParametriiIntregiSuntConvertiti(): void
    {
        [, $parametri] = $this->router()->potriveste('GET', '/exponate/42');

        $this->assertSame(['id' => 42], $parametri);
    }

    public function testParametruIntregInvalidDuceLa404(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router()->potriveste('GET', '/exponate/abc');
    }

    public function testParametruSlug(): void
    {
        [, $parametri] = $this->router()->potriveste('GET', '/epoci/evul-mediu');

        $this->assertSame(['slug' => 'evul-mediu'], $parametri);
    }

    public function testPunctulDinRutaNuEsteMetacaracter(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router()->potriveste('GET', '/export/exponateXjson');
    }

    public function testRutaLiteralaCuPunct(): void
    {
        [$ruta] = $this->router()->potriveste('GET', '/export/exponate.json');

        $this->assertSame([self::class, 'export'], $ruta->handler);
    }

    public function testRutaInexistenta(): void
    {
        $this->expectException(NotFoundException::class);
        $this->router()->potriveste('GET', '/nu-exista');
    }

    public function testMetodaNepermisaIntoarce405CuListaMetodelor(): void
    {
        try {
            $this->router()->potriveste('DELETE', '/exponate/1');
            $this->fail('Trebuia 405');
        } catch (MethodNotAllowedException $e) {
            $this->assertSame(405, $e->status());
            $this->assertEqualsCanonicalizing(['GET', 'POST'], $e->allowed);
        }
    }

    public function testHeadFolosesteRutaGet(): void
    {
        [$ruta] = $this->router()->potriveste('HEAD', '/exponate/5');

        $this->assertSame('GET', $ruta->metoda);
    }

    public function testFiecareRutaDeclaraAccesul(): void
    {
        [$ruta] = $this->router()->potriveste('POST', '/exponate/5');

        $this->assertSame(Acces::Curator, $ruta->acces);
    }

    public function testToateRuteleAplicatieiDeclaraAcces(): void
    {
        $router = new Router();
        (require dirname(__DIR__, 2) . '/config/routes.php')($router);

        $this->assertGreaterThan(50, count($router->rute()));
        foreach ($router->rute() as $ruta) {
            $this->assertInstanceOf(Acces::class, $ruta->acces, $ruta->tipar);
            if (str_starts_with($ruta->tipar, '/admin')) {
                $this->assertSame(Acces::Admin, $ruta->acces, 'Rutele /admin sunt doar pentru administratori: ' . $ruta->tipar);
            }
            if (str_starts_with($ruta->tipar, '/curator')) {
                $this->assertSame(Acces::Curator, $ruta->acces, 'Rutele /curator cer rol de curator: ' . $ruta->tipar);
            }
            if ($ruta->metoda !== 'GET' && !str_starts_with($ruta->tipar, '/api/v1/autentificare') && !in_array($ruta->tipar, ['/autentificare', '/inregistrare'], true)) {
                $this->assertNotSame(Acces::Public, $ruta->acces, 'Rută care modifică date, fără autentificare: ' . $ruta->metoda . ' ' . $ruta->tipar);
            }
        }
    }
}
