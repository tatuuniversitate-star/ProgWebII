<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Exception\AppException;
use App\Http\Cookie;
use App\Http\Request;
use App\Http\Response;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestResponseTest extends TestCase
{
    /** @return iterable<string,array{string,string}> */
    public static function cai(): iterable
    {
        yield ['/exponate?x=1', '/exponate'];
        yield ['/exponate/', '/exponate'];
        yield ['//exponate///12', '/exponate/12'];
        yield ['/', '/'];
        yield ['', '/'];
        yield ['/exponate#ancora', '/exponate'];
        yield ['/cautare%20x', '/cautare x'];
        yield ["/a%00b", Request::CALE_INVALIDA];
        yield ['/%FF', Request::CALE_INVALIDA];
    }

    #[DataProvider('cai')]
    public function testNormalizeazaCalea(string $uri, string $asteptat): void
    {
        $this->assertSame($asteptat, Request::normalizeazaCale($uri));
    }

    public function testCreeazaCerereCuInterogareSiAntete(): void
    {
        $c = Request::creeaza('post', '/x?q=ab&epoca=3', ['a' => 'b'], ['Content-Type' => 'application/json', 'X-Test' => 'da']);

        $this->assertSame('POST', $c->metoda);
        $this->assertSame(['q' => 'ab', 'epoca' => '3'], $c->query);
        $this->assertSame('da', $c->antet('x-test'));
        $this->assertSame('application/json', $c->antet('Content-Type'));
    }

    public function testBearer(): void
    {
        $this->assertSame('abc123', Request::creeaza('GET', '/', [], ['Authorization' => 'Bearer abc123'])->bearer());
        $this->assertSame('abc123', Request::creeaza('GET', '/', [], ['Authorization' => 'bearer abc123'])->bearer());
        $this->assertNull(Request::creeaza('GET', '/', [], ['Authorization' => 'Basic abc'])->bearer());
        $this->assertNull(Request::creeaza('GET', '/')->bearer());
    }

    public function testAdresaIpNuSeIaDinAntetFaraProxyDeIncredere(): void
    {
        $fara = new Request('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4']);
        $cu = new Request('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => '1.2.3.4, 10.0.0.1'], incredeProxy: true);
        $fals = new Request('GET', '/', server: ['REMOTE_ADDR' => '10.0.0.5', 'HTTP_X_FORWARDED_FOR' => 'nu-e-ip'], incredeProxy: true);

        $this->assertSame('10.0.0.5', $fara->ip(), 'Un client nu-și poate falsifica adresa prin antet');
        $this->assertSame('1.2.3.4', $cu->ip());
        $this->assertSame('10.0.0.5', $fals->ip());
    }

    public function testDetecteazaHttps(): void
    {
        $this->assertTrue((new Request('GET', '/', server: ['HTTPS' => 'on']))->esteSecurizat());
        $this->assertFalse((new Request('GET', '/', server: ['HTTPS' => 'off']))->esteSecurizat());
        $this->assertFalse((new Request('GET', '/', server: ['HTTP_X_FORWARDED_PROTO' => 'https']))->esteSecurizat());
        $this->assertTrue((new Request('GET', '/', server: ['HTTP_X_FORWARDED_PROTO' => 'https'], incredeProxy: true))->esteSecurizat());
    }

    public function testCorpJsonValid(): void
    {
        $c = new Request('POST', '/', corp: '{"titlu":"Vas","etichete":["a","b"]}');

        $this->assertSame(['titlu' => 'Vas', 'etichete' => ['a', 'b']], $c->json());
    }

    /** @return iterable<string,array{string}> */
    public static function corpuriInvalide(): iterable
    {
        yield 'JSON stricat' => ['{"titlu":'];
        yield 'listă, nu obiect' => ['[1,2,3]'];
        yield 'scalar' => ['"text"'];
    }

    #[DataProvider('corpuriInvalide')]
    public function testCorpJsonInvalidDuceLa400(string $corp): void
    {
        try {
            (new Request('POST', '/', corp: $corp))->json();
            $this->fail('Trebuia 400');
        } catch (AppException $e) {
            $this->assertSame(400, $e->status());
        }
    }

    public function testCorpPreaMareDuceLa413(): void
    {
        $this->expectException(AppException::class);
        $this->expectExceptionCode(0);
        try {
            (new Request('POST', '/', corp: '{"a":"' . str_repeat('x', Request::CORP_MAXIM) . '"}'))->json();
        } catch (AppException $e) {
            $this->assertSame(413, $e->status());
            throw $e;
        }
    }

    public function testUtilizatorulSeSeteazaDoarPrinCopie(): void
    {
        $c = Request::creeaza('GET', '/');
        $copie = $c->cuUtilizator(null);

        $this->assertNotSame($c, $copie);
        $this->expectException(\Error::class);
        $c->utilizator = null; // @phpstan-ignore-line (private(set))
    }

    /** @return iterable<string,array{string,bool}> */
    public static function destinatii(): iterable
    {
        yield ['/exponate/1', true];
        yield ['/exponate/1#comentarii', true];
        yield ['/', true];
        yield ['//evil.example', false];
        yield ['https://evil.example', false];
        yield ['/\\evil.example', false];
        yield ['javascript:alert(1)', false];
        yield ['', false];
        yield ["/ok\r\nSet-Cookie: x=1", false];
    }

    #[DataProvider('destinatii')]
    public function testRedirectDoarCatreCaiLocale(string $destinatie, bool $permis): void
    {
        $this->assertSame($permis, Response::caleLocala($destinatie));
        $raspuns = Response::redirect($destinatie);

        $this->assertSame(303, $raspuns->status);
        $this->assertSame($permis ? $destinatie : '/', $raspuns->antet('Location'));
    }

    public function testRefuzaInjectiaDeAnteteHttp(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Response::html('x')->cuAntet('X-Test', "valoare\r\nSet-Cookie: a=b");
    }

    public function testJsonSiAnteteCaseInsensitive(): void
    {
        $r = Response::json(['mesaj' => 'ăîșț <b>'], 201, ['Location' => '/x']);

        $this->assertSame(201, $r->status);
        $this->assertSame('application/json; charset=utf-8', $r->antet('content-type'));
        $this->assertSame('/x', $r->antet('LOCATION'));
        $this->assertSame('{"mesaj":"ăîșț <b>"}', $r->corp);
    }

    public function testAntetImplicitNuSuprascrieUnAntetExistent(): void
    {
        $r = Response::html('x')->cuAntet('Cache-Control', 'public')->cuAntetImplicit('Cache-Control', 'no-store');

        $this->assertSame('public', $r->antet('Cache-Control'));
    }

    public function testCookieUlSeAtasazaFaraSaModificeOriginalul(): void
    {
        $r = Response::html('x');
        $cu = $r->cuCookie(new Cookie('a', 'b'));

        $this->assertSame([], $r->cookie());
        $this->assertCount(1, $cu->cookie());
        $this->assertTrue($cu->cookie()[0]->httpOnly);
        $this->assertSame('Lax', $cu->cookie()[0]->sameSite);
    }
}
