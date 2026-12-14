<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Exception\ExternalApiException;
use App\Service\HttpResponse;
use App\Service\WikipediaService;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class WikipediaServiceTest extends TestCase
{
    private TestApp $app;
    private WikipediaService $wiki;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->wiki = $this->app->get(WikipediaService::class);
    }

    private static function raspuns(array $modificari = []): HttpResponse
    {
        return new HttpResponse(200, json_encode($modificari + [
            'type' => 'standard',
            'title' => 'Soroca',
            'extract' => 'Soroca este un oraș din Republica Moldova, situat pe malul Nistrului.',
            'content_urls' => ['desktop' => ['page' => 'https://ro.wikipedia.org/wiki/Soroca']],
        ], JSON_THROW_ON_ERROR));
    }

    public function testObtineSiInterpreteazaRezumatul(): void
    {
        $this->app->http->pune(self::raspuns());

        $rezultat = $this->wiki->rezumat('Soroca');

        $this->assertSame('Soroca', $rezultat['titlu'] ?? null);
        $this->assertStringContainsString('Nistrului', $rezultat['rezumat'] ?? '');
        $this->assertSame('https://ro.wikipedia.org/wiki/Soroca', $rezultat['url'] ?? null);
        $this->assertSame(['https://ro.wikipedia.org/api/rest_v1/page/summary/Soroca'], $this->app->http->cereri);
    }

    public function testTitlulSeCodificaInUrl(): void
    {
        $this->app->http->pune(self::raspuns());

        $this->wiki->rezumat('Ștefan cel Mare/../x?y=1');

        $this->assertSame(
            'https://ro.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode('Ștefan_cel_Mare/../x?y=1'),
            $this->app->http->cereri[0],
            'Caracterele speciale nu pot schimba calea sau gazda cererii',
        );
        $this->assertStringNotContainsString('/../', $this->app->http->cereri[0]);
    }

    public function testRaspunsulSePastreazaInCache(): void
    {
        $this->app->http->pune(self::raspuns());

        $a = $this->wiki->rezumat('Soroca');
        $b = $this->wiki->rezumat('soroca');

        $this->assertSame($a, $b);
        $this->assertCount(1, $this->app->http->cereri, 'A doua cerere vine din cache');
    }

    public function testCacheulExpira(): void
    {
        $this->app->http->pune(self::raspuns());
        $this->app->http->pune(self::raspuns(['extract' => 'Text actualizat.']));
        $this->wiki->rezumat('Soroca');

        $this->app->ceas->avanseaza('+25 hours');

        $this->assertSame('Text actualizat.', $this->wiki->rezumat('Soroca')['rezumat'] ?? null);
        $this->assertCount(2, $this->app->http->cereri);
    }

    public function testEsecurileDuNullFaraExceptiiSiSuntMemorateScurt(): void
    {
        $this->app->http->pune(new ExternalApiException('Timeout'));

        $this->assertNull($this->wiki->rezumat('Soroca'));
        $this->assertNull($this->wiki->rezumat('Soroca'), 'Eșecul este memorat 5 minute, serviciul nu e bombardat');
        $this->assertCount(1, $this->app->http->cereri);
        $this->assertTrue($this->app->log->areEveniment('warning', 'wikipedia_indisponibil'));

        $this->app->ceas->avanseaza('+6 minutes');
        $this->app->http->pune(self::raspuns());
        $this->assertNotNull($this->wiki->rezumat('Soroca'));
    }

    public function testCodHttpNeasteptatSiJsonInvalid(): void
    {
        $this->app->http->pune(new HttpResponse(500, 'eroare'));
        $this->app->http->pune(new HttpResponse(200, '{nu e json'));
        $this->app->http->pune(new HttpResponse(404, '{}'));

        $this->assertNull($this->wiki->rezumat('A1'));
        $this->assertNull($this->wiki->rezumat('A2'));
        $this->assertNull($this->wiki->rezumat('A3'));
    }

    public function testPaginiDedezambiguizareSiLinkuriNesigureSuntRespinse(): void
    {
        $this->app->http->pune(self::raspuns(['type' => 'disambiguation']));
        $this->app->http->pune(self::raspuns(['content_urls' => ['desktop' => ['page' => 'https://evil.example/wiki/Soroca']]]));
        $this->app->http->pune(self::raspuns(['content_urls' => ['desktop' => ['page' => 'javascript:alert(1)']]]));
        $this->app->http->pune(self::raspuns(['content_urls' => ['desktop' => ['page' => 'http://ro.wikipedia.org/wiki/Soroca']]]));

        foreach (['B1', 'B2', 'B3', 'B4'] as $titlu) {
            $this->assertNull($this->wiki->rezumat($titlu), $titlu);
        }
    }

    public function testTitluriInvalideNuProvoacaCereri(): void
    {
        foreach (['', '   ', str_repeat('a', 151), "Soroca\nHost: evil"] as $titlu) {
            $this->assertNull($this->wiki->rezumat($titlu));
        }
        $this->assertSame([], $this->app->http->cereri);
    }

    public function testLimbaSeAlegeDoarDinListaAlba(): void
    {
        $app = new TestApp(['WIKIPEDIA_LANG' => 'evil.example/#']);
        $app->http->pune(self::raspuns());

        $app->get(WikipediaService::class)->rezumat('Soroca');

        $this->assertStringStartsWith('https://ro.wikipedia.org/', $app->http->cereri[0]);
    }

    public function testTextulLungEsteTrunchiat(): void
    {
        $this->app->http->pune(self::raspuns(['extract' => str_repeat('a', 5000)]));

        $this->assertSame(1500, mb_strlen($this->wiki->rezumat('Lung')['rezumat'] ?? ''));
    }
}
