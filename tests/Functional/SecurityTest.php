<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\ElementDublinCore;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Http\Request;
use App\Http\SecurityHeaders;
use App\Repository\ExponatRepository;
use App\Repository\MetadataRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

/** Verificări legate de OWASP Top 10: antete, XSS, injecții, tratarea erorilor, jurnalizare. */
final class SecurityTest extends TestCase
{
    private const string XSS = '<script>alert("xss")</script><img src=x onerror=alert(1)>';

    public function testAnteteleDeSecuritateApartPePaginiPeEroriSiPeApi(): void
    {
        $app = new TestApp();
        $e = $app->exponat($app->utilizator(Rol::Curator));

        foreach (['/', '/exponate/' . $e->id, '/nu-exista', '/api/v1/epoci', '/api/v1/nu-exista'] as $uri) {
            $r = $app->web('GET', $uri);
            $this->assertSame(SecurityHeaders::CSP, $r->antet('Content-Security-Policy'), $uri);
            $this->assertSame('nosniff', $r->antet('X-Content-Type-Options'), $uri);
            $this->assertSame('DENY', $r->antet('X-Frame-Options'), $uri);
            $this->assertSame('strict-origin-when-cross-origin', $r->antet('Referrer-Policy'), $uri);
            $this->assertNotNull($r->antet('Permissions-Policy'), $uri);
        }
    }

    public function testPoliticaCspNuPermiteScripturiSauStiluriInline(): void
    {
        $csp = SecurityHeaders::CSP;

        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('*', $csp);
    }

    public function testSabloaneleNuContinScripturiSauStiluriInline(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 2) . '/templates', \FilesystemIterator::SKIP_DOTS)) as $fisier) {
            $continut = (string) file_get_contents((string) $fisier);
            $nume = basename((string) $fisier);
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)/i', $continut, "Script inline în {$nume}");
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $continut, "Handler inline în {$nume}");
            $this->assertDoesNotMatchRegularExpression('/\sstyle\s*=/i', $continut, "Atribut style în {$nume}");
            $this->assertDoesNotMatchRegularExpression('/javascript:/i', $continut, "URL javascript: în {$nume}");
        }
    }

    public function testCookieUrileSesiuniiSuntSecurizate(): void
    {
        $reflectie = new \ReflectionClass(\App\Http\NativeSession::class);
        $cod = (string) file_get_contents((string) $reflectie->getFileName());

        $this->assertStringContainsString("'httponly' => true", $cod);
        $this->assertStringContainsString("'samesite' => 'Lax'", $cod);
        $this->assertStringContainsString("'secure' => \$this->securizat", $cod);
        $this->assertStringContainsString("session.use_strict_mode', '1'", $cod);
        $this->assertStringContainsString("session.use_only_cookies', '1'", $cod);
    }

    public function testHstsDoarInProductiePeConexiuneSecurizata(): void
    {
        $prod = new TestApp(['APP_ENV' => 'production']);
        $securizat = Request::creeaza('GET', '/', server: ['HTTPS' => 'on']);
        $nesecurizat = Request::creeaza('GET', '/');

        $this->assertStringContainsString('max-age=31536000', (string) $prod->kernel()->trateaza($securizat)->antet('Strict-Transport-Security'));
        $this->assertNull($prod->kernel()->trateaza($nesecurizat)->antet('Strict-Transport-Security'));
        $dev = new TestApp();
        $this->assertNull($dev->kernel()->trateaza($securizat)->antet('Strict-Transport-Security'));
    }

    public function testRedirectionareaHttpLaHttps(): void
    {
        $app = new TestApp(['FORCE_HTTPS' => 'true', 'APP_URL' => 'https://muzeu.exemplu.ro']);

        $r = $app->kernel()->trateaza(Request::creeaza('GET', '/exponate?q=a', antete: ['Host' => 'evil.example'], server: ['REQUEST_URI' => '/exponate?q=a']));

        $this->assertSame(301, $r->status);
        $this->assertSame('https://muzeu.exemplu.ro/exponate?q=a', $r->antet('Location'), 'Gazda vine din configurație, nu din antetul Host');
        $this->assertSame(200, $app->kernel()->trateaza(Request::creeaza('GET', '/', server: ['HTTPS' => 'on']))->status);
    }

    /** @return iterable<string,array{string}> */
    public static function incarcaturiXss(): iterable
    {
        yield 'script și onerror' => [self::XSS];
        yield 'ghilimele în atribut' => ['" onmouseover="alert(1)'];
        yield 'apostrof în atribut' => ["' onfocus='alert(1)"];
        yield 'entități' => ['&lt;b&gt; &amp;'];
    }

    #[DataProvider('incarcaturiXss')]
    public function testDateleIntroduseDeUtilizatoriSuntEscapateLaAfisare(string $atac): void
    {
        $app = new TestApp();
        $curator = $app->utilizator(Rol::Curator);
        $loc = $app->localitate('Soroca');
        $e = $app->exponat($curator, [
            'titlu' => 'Vas ' . $atac,
            'descriere' => 'Descriere lungă: ' . $atac . ' cu text suplimentar pentru lungime.',
            'etichete' => 'normal',
            'localitate_id' => $loc->id,
        ]);
        $app->get(MetadataRepository::class)->save(new Metadata((int) $e->id, ElementDublinCore::Creator, $atac));
        $autor = $app->utilizator(Rol::Vizitator);
        $app->logheaza($autor);
        $app->web('POST', '/exponate/' . $e->id . '/comentarii', ['text' => $atac . ' comentariu']);

        $app->sesiune->distruge();
        foreach (['/exponate/' . $e->id, '/exponate?q=Vas', '/', '/cronologie'] as $uri) {
            $corp = $app->web('GET', $uri)->corp;
            $this->assertStringNotContainsString('<script>alert', $corp, $uri);
            $this->assertStringNotContainsString('<img src=x', $corp, $uri);
            $this->assertStringNotContainsString('" onmouseover=', $corp, $uri);
            $this->assertStringNotContainsString("' onfocus=", $corp, $uri);
        }
        $pagina = $app->web('GET', '/exponate/' . $e->id)->corp;
        $this->assertStringContainsString(htmlspecialchars($atac, ENT_QUOTES | ENT_HTML5), $pagina, 'Textul apare, dar ca text, nu ca cod');
    }

    public function testNumeleUtilizatoruluiCuHtmlEsteEscapatInAntet(): void
    {
        $app = new TestApp();
        $u = $app->get(\App\Service\AuthService::class)->inregistreaza(['nume' => '<b>Ion</b>', 'email' => 'ion@exemplu.ro', 'parola' => 'Parola-buna-1', 'parola_confirmare' => 'Parola-buna-1']);
        $app->logheaza($u);

        $corp = $app->web('GET', '/cont')->corp;

        $this->assertStringNotContainsString('<b>Ion</b>', $corp);
        $this->assertStringContainsString('&lt;b&gt;Ion&lt;/b&gt;', $corp);
    }

    public function testParametriiDinUrlSuntEscapatiInFormulare(): void
    {
        $app = new TestApp();

        $corp = $app->web('GET', '/exponate?q=' . rawurlencode('"><script>alert(1)</script>') . '&de_la=' . rawurlencode('"><x>'))->corp;

        $this->assertStringNotContainsString('<script>alert(1)</script>', $corp);
        $this->assertStringContainsString('&quot;&gt;&lt;script&gt;', $corp);
    }

    public function testApiulIntoarceJsonCuTipCorectNuHtml(): void
    {
        $app = new TestApp();
        $e = $app->exponat($app->utilizator(Rol::Curator), ['titlu' => 'Vas ' . self::XSS]);

        $r = $app->api('GET', '/api/v1/exponate/' . $e->id);

        $this->assertSame('application/json; charset=utf-8', $r->antet('Content-Type'));
        $this->assertSame('nosniff', $r->antet('X-Content-Type-Options'));
    }

    /** @return iterable<string,array{string}> */
    public static function injectiiSql(): iterable
    {
        yield ["' OR '1'='1"];
        yield ['1; DROP TABLE exponate'];
        yield ["' UNION SELECT parola_hash FROM utilizatori --"];
        yield ['1 OR 1=1'];
        yield ["x'; DELETE FROM utilizatori; --"];
    }

    #[DataProvider('injectiiSql')]
    public function testInjectiileSqlNuAuEfectPeNiciUnParametru(string $atac): void
    {
        $app = new TestApp();
        $curator = $app->utilizator(Rol::Curator);
        $app->exponat($curator, ['titlu' => 'Vas obișnuit']);
        $token = $app->token($curator);
        $enc = rawurlencode($atac);

        $uri = [
            "/exponate?q={$enc}",
            "/exponate?epoca={$enc}&localitate={$enc}&de_la={$enc}&pana_la={$enc}",
            "/exponate?eticheta={$enc}&sortare={$enc}&pagina={$enc}",
            "/api/v1/exponate?q={$enc}&sortare={$enc}&pe_pagina={$enc}",
            "/api/v1/cautare/sugestii?q={$enc}",
            "/cronologie?q={$enc}&ordine={$enc}",
            "/exponate/{$enc}",
        ];
        foreach ($uri as $u) {
            $r = $app->web('GET', $u);
            $this->assertContains($r->status, [200, 404], $u);
            $this->assertStringNotContainsString('SQLSTATE', $r->corp, $u);
        }
        $app->web('POST', '/autentificare', ['email' => $atac, 'parola' => $atac]);
        $app->api('POST', '/api/v1/autentificare', ['email' => $atac, 'parola' => $atac]);
        $app->api('GET', '/api/v1/exponate', null, $atac);
        $app->api('GET', '/api/v1/exponate', null, $token);

        $this->assertSame(1, $app->get(ExponatRepository::class)->numara(), 'Tabela exponate nu a fost afectată');
        $this->assertSame(1, (int) $app->pdo()->query('SELECT COUNT(*) FROM utilizatori')->fetchColumn(), 'Tabela utilizatori nu a fost afectată');
    }

    public function testEroareaInternaNuDezvaluieDetaliiSiPrimesteCodDeReferinta(): void
    {
        $app = new TestApp(['APP_ENV' => 'production', 'APP_DEBUG' => 'true']);
        $app->container->leaga(ExponatRepository::class, static fn() => throw new \RuntimeException('SQLSTATE[HY000] parola bazei de date: SuperSecret'));

        foreach (['/', '/api/v1/exponate'] as $uri) {
            $r = $app->web('GET', $uri);
            $this->assertSame(500, $r->status, $uri);
            $this->assertStringNotContainsString('SQLSTATE', $r->corp);
            $this->assertStringNotContainsString('SuperSecret', $r->corp);
            $this->assertStringNotContainsString('RuntimeException', $r->corp, 'Nici în producție cu APP_DEBUG=true nu se arată detalii');
            $this->assertStringNotContainsString('.php', $r->corp, 'Nu se dezvăluie căi de fișiere');
        }
        $api = TestApp::json($app->api('GET', '/api/v1/exponate'));
        $this->assertMatchesRegularExpression('/^[a-f0-9]{8}$/', $api['eroare']['referinta']);

        $jurnal = array_values(array_filter($app->log->evenimente, static fn(array $e): bool => $e['mesaj'] === 'exceptie_neprinsa'));
        $this->assertNotEmpty($jurnal);
        $this->assertSame($api['eroare']['referinta'], $jurnal[array_key_last($jurnal)]['context']['ref'], 'Codul de referință leagă răspunsul de intrarea din jurnal');
        $this->assertStringContainsString('SuperSecret', $jurnal[0]['context']['exceptie']->getMessage(), 'Detaliile complete rămân doar în jurnal');
    }

    public function testInDezvoltareCuDebugSeArataDetaliile(): void
    {
        $app = new TestApp(['APP_ENV' => 'development', 'APP_DEBUG' => 'true']);
        $app->container->leaga(ExponatRepository::class, static fn() => throw new \RuntimeException('detaliu tehnic'));

        $this->assertStringContainsString('detaliu tehnic', $app->web('GET', '/')->corp);
    }

    public function testPaginaDeEroareEsteEscapata(): void
    {
        $app = new TestApp();

        $r = $app->web('GET', '/<script>alert(1)</script>');

        $this->assertSame(404, $r->status);
        $this->assertStringNotContainsString('<script>alert(1)</script>', $r->corp);
    }

    public function testEvenimenteleDeSecuritateSuntJurnalizate(): void
    {
        $app = new TestApp();
        $u = $app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');

        $app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => 'gresita']);
        $app->logheaza($u);
        $app->web('GET', '/admin/utilizatori');
        $app->web('POST', '/deconectare', cuCsrf: false);
        $app->api('GET', '/api/v1/exponate', null, 'mv_' . str_repeat('1', 64));

        foreach (['login_esuat', 'acces_refuzat', 'csrf_invalid', 'token_invalid'] as $eveniment) {
            $this->assertTrue($app->log->areEveniment('securitate', $eveniment), "Lipsește evenimentul {$eveniment}");
        }
        $this->assertStringNotContainsString('gresita', json_encode($app->log->evenimente, JSON_THROW_ON_ERROR), 'Parolele nu se jurnalizează');
    }

    public function testParolaNuApareInRaspunsurileHtmlSauJson(): void
    {
        $app = new TestApp();
        $u = $app->utilizator(Rol::Curator, 'ana@exemplu.ro');
        $app->logheaza($u);

        $corpuri = [
            $app->web('GET', '/cont')->corp,
            $app->web('GET', '/admin/utilizatori')->corp,
            $app->api('GET', '/api/v1/exponate')->corp,
        ];
        foreach ($corpuri as $corp) {
            $this->assertStringNotContainsString('$2y$', $corp, 'Hash-ul parolei nu se afișează');
            $this->assertStringNotContainsString('parola_hash', $corp);
        }
    }

    public function testRutaDeAdministrareNuApareInNavigareaVizitatorului(): void
    {
        $app = new TestApp();
        $app->logheaza($app->utilizator(Rol::Vizitator));

        $corp = $app->web('GET', '/')->corp;

        $this->assertStringNotContainsString('/admin/', $corp);
        $this->assertStringNotContainsString('href="/curator"', $corp);
    }

    public function testTokenulNouNuRamaneInSesiuneDupaAfisare(): void
    {
        $app = new TestApp();
        $app->logheaza($app->utilizator());

        $app->web('POST', '/cont/tokenuri', ['denumire' => 'Postman', 'zile' => '30']);
        $prima = $app->web('GET', '/cont')->corp;
        $adoua = $app->web('GET', '/cont')->corp;

        $this->assertMatchesRegularExpression('/mv_[a-f0-9]{64}/', $prima);
        $this->assertDoesNotMatchRegularExpression('/mv_[a-f0-9]{64}/', $adoua, 'Tokenul se vede o singură dată');
        $this->assertStringContainsString('Postman', $adoua);
    }

    public function testClasaDeErorileNuScapaDeLaKernelCuNull(): void
    {
        $app = new TestApp();

        // o cerere cu metodă neobișnuită și cale ciudată nu trebuie să producă excepții necontrolate
        foreach ([['TRACE', '/'], ['PROPFIND', '/exponate'], ['GET', "/%00"], ['GET', '/exponate/99999999999999999999'], ['POST', '/api/v1/exponate']] as [$metoda, $cale]) {
            $r = $app->kernel()->trateaza(Request::creeaza($metoda, $cale));
            $this->assertContains($r->status, [401, 404, 405, 403], "$metoda $cale");
            $this->assertStringNotContainsString('Exception', $r->corp);
        }
    }
}
