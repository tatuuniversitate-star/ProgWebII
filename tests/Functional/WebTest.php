<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\Rol;
use App\Service\AuthService;
use App\Service\UploadService;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class WebTest extends TestCase
{
    private TestApp $app;

    protected function setUp(): void
    {
        $this->app = new TestApp();
    }

    public function testPaginilePublice(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $loc = $this->app->localitate('Soroca');
        $e = $this->app->exponat($curator, ['titlu' => 'Vas ceramic', 'localitate_id' => $loc->id, 'etichete' => 'ceramică']);

        foreach (['/', '/exponate', '/exponate?q=vas&epoca=3&sortare=titlu', '/exponate/' . $e->id, '/cronologie', '/localitati/' . $loc->id, '/autentificare', '/inregistrare'] as $uri) {
            $r = $this->app->web('GET', $uri);
            $this->assertSame(200, $r->status, $uri);
            $this->assertStringContainsString('<html lang="ro">', $r->corp, $uri);
        }
    }

    public function testPaginaDeExponatAfiseazaDateleSiMetadateleDublinCore(): void
    {
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator), ['titlu' => 'Denar roman', 'data' => 'sec. II']);

        $corp = $this->app->web('GET', '/exponate/' . $e->id)->corp;

        $this->assertStringContainsString('Denar roman', $corp);
        $this->assertStringContainsString('sec. II', $corp);
        $this->assertStringContainsString('101–200', $corp);
        $this->assertStringContainsString('Antichitate', $corp);
        $this->assertStringContainsString('dc:identifier', $corp);
        $this->assertStringContainsString('http://muzeu.test/exponate/' . $e->id, $corp);
    }

    public function testRutaInexistentaSiParametruInvalid(): void
    {
        $this->assertSame(404, $this->app->web('GET', '/nu-exista')->status);
        $this->assertSame(404, $this->app->web('GET', '/exponate/abc')->status);
        $this->assertSame(404, $this->app->web('GET', '/exponate/99999')->status);
        $this->assertSame(404, $this->app->web('GET', '/exponate/1;DROP TABLE exponate')->status);
        $this->assertSame(404, $this->app->web('GET', '/../../etc/passwd')->status);
    }

    public function testMetodaNepermisaIntoarce405CuAllow(): void
    {
        $r = $this->app->web('DELETE', '/exponate');

        $this->assertSame(405, $r->status);
        $this->assertSame('GET', $r->antet('Allow'));
    }

    public function testHeadFunctioneaza(): void
    {
        $this->assertSame(200, $this->app->web('HEAD', '/')->status);
    }

    public function testCiornaEsteInvizibilaAnonimilorDarVizibilaAutorului(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $draft = $this->app->exponat($curator, ['titlu' => 'Ciornă secretă', 'stare' => 'draft']);

        $this->assertSame(404, $this->app->web('GET', '/exponate/' . $draft->id)->status);
        $this->assertStringNotContainsString('Ciornă secretă', $this->app->web('GET', '/exponate')->corp);
        $this->assertStringNotContainsString('Ciornă secretă', $this->app->web('GET', '/cronologie')->corp);

        $this->app->logheaza($curator);
        $r = $this->app->web('GET', '/exponate/' . $draft->id);
        $this->assertSame(200, $r->status);
        $this->assertStringContainsString('Ciornă', $r->corp);
    }

    public function testAutentificareaReusitaCreeazaSesiuneNouaSiRedirectioneaza(): void
    {
        $u = $this->app->utilizator(Rol::Curator, 'curator@exemplu.ro');
        $inainte = $this->app->sesiune->regenerari;
        $tokenVechi = $this->app->csrf();

        $r = $this->app->web('POST', '/autentificare', ['email' => 'curator@exemplu.ro', 'parola' => TestApp::PAROLA]);

        $this->assertSame(303, $r->status);
        $this->assertSame('/', $r->antet('Location'));
        $this->assertSame($u->id, $this->app->sesiune->get('utilizator_id'));
        $this->assertSame($inainte + 1, $this->app->sesiune->regenerari, 'ID-ul sesiunii se schimbă la autentificare (anti session fixation)');
        $this->assertNotSame($tokenVechi, $this->app->csrf(), 'Tokenul CSRF se reînnoiește');
        $this->assertStringContainsString('Bine ați venit', $this->app->web('GET', '/')->corp, 'Mesajul flash apare după redirect');
    }

    public function testAutentificareaEsuataAreMesajGenericSiRepopuleazaDoarEmailul(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');

        $r = $this->app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => 'gresita']);
        $this->assertSame('/autentificare', $r->antet('Location'));
        $this->assertNull($this->app->sesiune->get('utilizator_id'));

        $pagina = $this->app->web('GET', '/autentificare')->corp;
        $this->assertStringContainsString('Adresa de e-mail sau parola sunt incorecte.', $pagina);
        $this->assertStringContainsString('value="ana@exemplu.ro"', $pagina);
        $this->assertStringNotContainsString('gresita', $pagina, 'Parola nu se repopulează niciodată');
    }

    public function testRedirectulDupaLoginNuPoateDuceInAfaraSitului(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');

        foreach (['//evil.example', 'https://evil.example', '/\\evil.example'] as $next) {
            $this->app->sesiune->distruge();
            $r = $this->app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => TestApp::PAROLA, 'next' => $next]);
            $this->assertSame('/', $r->antet('Location'), $next);
        }
        $this->app->sesiune->distruge();
        $r = $this->app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => TestApp::PAROLA, 'next' => '/exponate?q=a']);
        $this->assertSame('/exponate?q=a', $r->antet('Location'));
    }

    public function testBlocareaLaForțaBrutaIntoarce429CuRetryAfter(): void
    {
        $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        for ($i = 0; $i < 5; ++$i) {
            $this->app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => 'x' . $i]);
        }

        $r = $this->app->web('POST', '/autentificare', ['email' => 'ana@exemplu.ro', 'parola' => TestApp::PAROLA]);

        $this->assertSame(429, $r->status);
        $this->assertGreaterThan(0, (int) $r->antet('Retry-After'));
        $this->assertNull($this->app->sesiune->get('utilizator_id'));
    }

    public function testInregistrareaSiDeconectarea(): void
    {
        $r = $this->app->web('POST', '/inregistrare', ['nume' => 'Ana Pop', 'email' => 'ana@exemplu.ro', 'parola' => 'Parola-buna-1', 'parola_confirmare' => 'Parola-buna-1']);
        $this->assertSame('/', $r->antet('Location'));
        $this->assertNotNull($this->app->sesiune->get('utilizator_id'));

        $r = $this->app->web('POST', '/deconectare');
        $this->assertSame(303, $r->status);
        $this->assertNull($this->app->sesiune->get('utilizator_id'));
        $this->assertSame(AuthService::COOKIE_REMEMBER, $r->cookie()[0]->nume);
        $this->assertLessThan(time(), $r->cookie()[0]->expira, 'Cookie-ul „ține-mă minte” este șters');
    }

    public function testInregistrareaInvalidaRevineLaFormularCuErori(): void
    {
        $r = $this->app->web('POST', '/inregistrare', ['nume' => 'Ana', 'email' => 'nu-e-email', 'parola' => 'scurta', 'parola_confirmare' => 'scurta']);
        $this->assertSame('/inregistrare', $r->antet('Location'));

        $pagina = $this->app->web('GET', '/inregistrare')->corp;
        $this->assertStringContainsString('Adresa de e-mail nu este validă.', $pagina);
        $this->assertStringContainsString('cel puțin 10 caractere', $pagina);
        $this->assertStringContainsString('value="Ana"', $pagina);
        $this->assertStringNotContainsString('value="scurta"', $pagina);
    }

    public function testTineMaMinteEmiteCookieSiAutentificaFaraSesiune(): void
    {
        $u = $this->app->utilizator(Rol::Curator, 'curator@exemplu.ro');
        $r = $this->app->web('POST', '/autentificare', ['email' => 'curator@exemplu.ro', 'parola' => TestApp::PAROLA, 'tine_minte' => '1']);
        $cookie = $r->cookie()[0];
        $this->assertSame(AuthService::COOKIE_REMEMBER, $cookie->nume);
        $this->assertTrue($cookie->httpOnly);

        $this->app->sesiune->distruge(); // browser nou, fără sesiune
        $r2 = $this->app->web('GET', '/curator', cookie: [AuthService::COOKIE_REMEMBER => $cookie->valoare]);

        $this->assertSame(200, $r2->status);
        $this->assertSame($u->id, $this->app->sesiune->get('utilizator_id'));
        $this->assertNotSame($cookie->valoare, $r2->cookie()[0]->valoare, 'Tokenul se rotește');

        $this->app->sesiune->distruge();
        $r3 = $this->app->web('GET', '/curator', cookie: [AuthService::COOKIE_REMEMBER => $cookie->valoare]);
        $this->assertSame(303, $r3->status, 'Tokenul vechi nu mai funcționează');
        $this->assertLessThan(time(), $r3->cookie()[0]->expira);
    }

    public function testComentariileAfiseazaTextulEscapat(): void
    {
        $autor = $this->app->utilizator(Rol::Vizitator);
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $this->app->logheaza($autor);

        $r = $this->app->web('POST', '/exponate/' . $e->id . '/comentarii', ['text' => 'Frumos <b>exponat</b>!']);
        $this->assertSame('/exponate/' . $e->id . '#comentarii', $r->antet('Location'));

        $corp = $this->app->web('GET', '/exponate/' . $e->id)->corp;
        $this->assertStringContainsString('Frumos &lt;b&gt;exponat&lt;/b&gt;!', $corp);
        $this->assertStringNotContainsString('<b>exponat</b>', $corp);
    }

    public function testImagineaPublicaSeServesteCuAntetePotrivite(): void
    {
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $imagine = $this->app->get(UploadService::class)->salveaza((int) $e->id, $this->app->fisierIncarcat(TestApp::png()), 'alt', true);

        $r = $this->app->web('GET', '/imagini/' . $imagine->id);

        $this->assertSame(200, $r->status);
        $this->assertSame('image/png', $r->antet('Content-Type'));
        $this->assertSame('nosniff', $r->antet('X-Content-Type-Options'));
        $this->assertSame('public, max-age=86400', $r->antet('Cache-Control'));
        $this->assertSame($this->app->directorUpload . '/' . $imagine->fisier, $r->fisier);

        $etag = (string) $r->antet('ETag');
        $this->assertSame(304, $this->app->web('GET', '/imagini/' . $imagine->id, antete: ['If-None-Match' => $etag])->status);
    }

    public function testImagineaUneiCiorneNuEsteAccesibilaPublic(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['stare' => 'draft']);
        $imagine = $this->app->get(UploadService::class)->salveaza((int) $e->id, $this->app->fisierIncarcat(TestApp::png()), null, true);

        $this->assertSame(404, $this->app->web('GET', '/imagini/' . $imagine->id)->status);

        $this->app->logheaza($curator);
        $r = $this->app->web('GET', '/imagini/' . $imagine->id);
        $this->assertSame(200, $r->status);
        $this->assertSame('private, no-store', $r->antet('Cache-Control'));
    }

    public function testIncarcareaImaginiiPrinFormular(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator);
        $this->app->logheaza($curator);

        $r = $this->app->web('POST', '/curator/exponate/' . $e->id . '/imagini', ['text_alternativ' => 'Un vas'], fisiere: ['imagine' => $this->app->fisierIncarcat(TestApp::png())]);
        $this->assertSame('/curator/exponate/' . $e->id . '/editeaza#imagini', $r->antet('Location'));
        $this->assertStringContainsString('Imaginea a fost încărcată', $this->app->web('GET', '/curator/exponate/' . $e->id . '/editeaza')->corp);

        $fals = $this->app->web('POST', '/curator/exponate/' . $e->id . '/imagini', [], fisiere: ['imagine' => $this->app->fisierIncarcat('<?php echo 1;', 'x.png')]);
        $this->assertSame(303, $fals->status);
        $this->assertStringContainsString('doar imagini', $this->app->web('GET', '/curator/exponate/' . $e->id . '/editeaza')->corp);
    }

    public function testFluxulCompletDeCreareSiPublicare(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->logheaza($curator);

        $r = $this->app->web('POST', '/curator/exponate', ['titlu' => 'Vas nou', 'data' => 'a doua jumătate a sec. XVIII', 'descriere' => 'Un vas descris pe larg, suficient de lung pentru publicare.', 'etichete' => 'vas, ceramică']);
        $this->assertSame(303, $r->status);
        preg_match('#/curator/exponate/(\d+)/editeaza#', (string) $r->antet('Location'), $m);
        $id = (int) ($m[1] ?? 0);
        $this->assertGreaterThan(0, $id);

        $this->app->sesiune->distruge();
        $this->assertSame(404, $this->app->web('GET', '/exponate/' . $id)->status, 'Mai întâi este ciornă');

        $this->app->logheaza($curator);
        $r = $this->app->web('POST', '/curator/exponate/' . $id . '/stare', ['stare' => 'publicat']);
        $this->assertSame(303, $r->status);

        $this->app->sesiune->distruge();
        $pagina = $this->app->web('GET', '/exponate/' . $id);
        $this->assertSame(200, $pagina->status);
        $this->assertStringContainsString('Vas nou', $pagina->corp);

        $this->app->logheaza($curator);
        $this->app->web('POST', '/curator/exponate/' . $id . '/sterge');
        $this->assertSame(404, $this->app->web('GET', '/exponate/' . $id)->status);
    }

    public function testCreareaInvalidaPastreazaValorileSiAfiseazaErorile(): void
    {
        $this->app->logheaza($this->app->utilizator(Rol::Curator));

        $r = $this->app->web('POST', '/curator/exponate', ['titlu' => 'Vas', 'data' => 'cândva', 'descriere' => 'Descriere suficient de lungă.']);
        $this->assertSame('/curator/exponate/nou', $r->antet('Location'));

        $pagina = $this->app->web('GET', '/curator/exponate/nou')->corp;
        $this->assertStringContainsString('Data nu este recunoscută', $pagina);
        $this->assertStringContainsString('value="cândva"', $pagina);
        $this->assertStringContainsString('Descriere suficient de lungă.', $pagina);
    }

    public function testModificareaMetadatelorSiATextuluiAlternativ(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator);
        $imagine = $this->app->get(UploadService::class)->salveaza((int) $e->id, $this->app->fisierIncarcat(TestApp::png()), 'vechi', true);
        $this->app->logheaza($curator);
        $this->app->web('POST', '/curator/exponate/' . $e->id . '/metadate', ['element' => 'creator', 'valoare' => 'Meșter vechi']);
        $idMeta = (int) $this->app->pdo()->query('SELECT id FROM metadate')->fetchColumn();

        $r = $this->app->web('POST', '/curator/metadate/' . $idMeta, ['element' => 'contributor', 'valoare' => 'Atelier nou', 'limba' => 'ro']);
        $this->assertSame('/curator/exponate/' . $e->id . '/editeaza#metadate', $r->antet('Location'));
        $rand = $this->app->pdo()->query('SELECT * FROM metadate')->fetch();
        $this->assertSame(['contributor', 'Atelier nou', 'ro'], [$rand['element'], $rand['valoare'], $rand['limba']]);

        $this->app->web('POST', '/curator/metadate/' . $idMeta, ['element' => 'type', 'valoare' => 'Obiect']);
        $this->assertSame('Atelier nou', $this->app->pdo()->query('SELECT valoare FROM metadate')->fetchColumn(), 'O valoare invalidă nu se salvează');

        $this->app->web('POST', '/curator/imagini/' . $imagine->id, ['text_alternativ' => 'Text nou, descriptiv']);
        $this->assertSame('Text nou, descriptiv', $this->app->pdo()->query('SELECT text_alternativ FROM imagini')->fetchColumn());
        $this->assertStringContainsString('Text nou, descriptiv', $this->app->web('GET', '/curator/exponate/' . $e->id . '/editeaza')->corp);
    }

    public function testAutorulIsiPoateModificaComentariul(): void
    {
        $autor = $this->app->utilizator();
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $this->app->logheaza($autor);
        $this->app->web('POST', '/exponate/' . $e->id . '/comentarii', ['text' => 'Text inițial']);
        $id = (int) $this->app->pdo()->query('SELECT id FROM comentarii')->fetchColumn();

        $this->app->web('POST', '/comentarii/' . $id, ['text' => 'Text corectat']);
        $this->assertSame('Text corectat', $this->app->pdo()->query('SELECT text FROM comentarii')->fetchColumn());

        $this->app->web('POST', '/comentarii/' . $id, ['text' => 'x']);
        $this->assertSame('Text corectat', $this->app->pdo()->query('SELECT text FROM comentarii')->fetchColumn(), 'Textul prea scurt este refuzat');
    }

    public function testProfilulSiSchimbareaParolei(): void
    {
        $u = $this->app->utilizator(Rol::Curator, 'ana@exemplu.ro');
        $this->app->logheaza($u);

        $this->app->web('POST', '/cont/profil', ['nume' => '  Ana-Maria  Pop ']);
        $this->assertSame('Ana-Maria Pop', $this->app->get(\App\Repository\UtilizatorRepository::class)->find((int) $u->id)?->nume);
        $this->app->web('POST', '/cont/profil', ['nume' => '']);
        $this->assertStringContainsString('Numele este obligatoriu', $this->app->web('GET', '/cont')->corp);

        $remember = $this->app->get(AuthService::class)->emiteRemember($u, false);
        $inainte = $this->app->sesiune->regenerari;
        $r = $this->app->web('POST', '/cont/parola', ['parola_curenta' => TestApp::PAROLA, 'parola' => 'Noua-parola-2026', 'parola_confirmare' => 'Noua-parola-2026']);

        $this->assertSame('/cont', $r->antet('Location'));
        $this->assertSame($inainte + 1, $this->app->sesiune->regenerari);
        $this->assertNotNull($this->app->get(AuthService::class)->autentifica('ana@exemplu.ro', 'Noua-parola-2026', '10.0.0.9'));
        $this->assertNull($this->app->get(AuthService::class)->autentifica('ana@exemplu.ro', TestApp::PAROLA, '10.0.0.9'));
        $this->assertNull($this->app->get(AuthService::class)->dinCookieRemember($remember->valoare, false), 'Celelalte dispozitive sunt deconectate');
    }

    public function testSchimbareaParoleiCereParolaCurentaSiARespectaRegulile(): void
    {
        $u = $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        $this->app->logheaza($u);
        $hashInitial = $u->parolaHash;

        foreach ([
            ['parola_curenta' => 'gresita', 'parola' => 'Noua-parola-2026', 'parola_confirmare' => 'Noua-parola-2026'],
            ['parola_curenta' => TestApp::PAROLA, 'parola' => 'scurta1', 'parola_confirmare' => 'scurta1'],
            ['parola_curenta' => TestApp::PAROLA, 'parola' => 'Noua-parola-2026', 'parola_confirmare' => 'Alta-parola-2026'],
        ] as $date) {
            $this->app->web('POST', '/cont/parola', $date);
            $this->assertSame($hashInitial, $this->app->get(\App\Repository\UtilizatorRepository::class)->find((int) $u->id)?->parolaHash);
        }
        $pagina = $this->app->web('GET', '/cont')->corp;
        $this->assertStringNotContainsString('Noua-parola-2026', $pagina, 'Parolele nu se repopulează');
    }

    public function testParolaCurentaNuPoateFiGhicitaPrinInsistenta(): void
    {
        $u = $this->app->utilizator(Rol::Vizitator, 'ana@exemplu.ro');
        $this->app->logheaza($u);
        for ($i = 0; $i < 5; ++$i) {
            $this->app->web('POST', '/cont/parola', ['parola_curenta' => 'x' . $i, 'parola' => 'Noua-parola-2026', 'parola_confirmare' => 'Noua-parola-2026']);
        }

        $r = $this->app->web('POST', '/cont/parola', ['parola_curenta' => TestApp::PAROLA, 'parola' => 'Noua-parola-2026', 'parola_confirmare' => 'Noua-parola-2026']);

        $this->assertSame(429, $r->status);
    }
}
