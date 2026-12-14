<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\Rol;
use App\Service\TokenService;
use App\Service\UploadService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

/** Controlul accesului (OWASP A01): roluri, proprietatea obiectelor (IDOR) și protecția CSRF. */
final class AccessControlTest extends TestCase
{
    private TestApp $app;

    protected function setUp(): void
    {
        $this->app = new TestApp();
    }

    /** @return iterable<string,array{string,?Rol,int}> */
    public static function paginiProtejate(): iterable
    {
        // cale, rolul utilizatorului (null = anonim), statusul așteptat
        foreach (['/curator', '/curator/exponate/nou', '/curator/import', '/export/exponate.csv'] as $cale) {
            yield "$cale anonim" => [$cale, null, 303];
            yield "$cale vizitator" => [$cale, Rol::Vizitator, 403];
            yield "$cale curator" => [$cale, Rol::Curator, 200];
            yield "$cale admin" => [$cale, Rol::Admin, 200];
        }
        foreach (['/admin/utilizatori', '/admin/epoci', '/admin/localitati'] as $cale) {
            yield "$cale anonim" => [$cale, null, 303];
            yield "$cale vizitator" => [$cale, Rol::Vizitator, 403];
            yield "$cale curator" => [$cale, Rol::Curator, 403];
            yield "$cale admin" => [$cale, Rol::Admin, 200];
        }
        yield '/cont anonim' => ['/cont', null, 303];
        yield '/cont vizitator' => ['/cont', Rol::Vizitator, 200];
    }

    #[DataProvider('paginiProtejate')]
    public function testMatriceaDeAcces(string $cale, ?Rol $rol, int $asteptat): void
    {
        if ($rol !== null) {
            $this->app->logheaza($this->app->utilizator($rol));
        }

        $r = $this->app->web('GET', $cale);

        $this->assertSame($asteptat, $r->status);
        if ($asteptat === 303) {
            $this->assertStringStartsWith('/autentificare?next=' . rawurlencode($cale), (string) $r->antet('Location'));
        }
    }

    public function testAnonimulEsteRedirectionatLaAutentificareLaOriceActiuneProtejata(): void
    {
        foreach ([['POST', '/curator/exponate'], ['POST', '/admin/epoci'], ['POST', '/deconectare'], ['POST', '/exponate/1/comentarii'], ['POST', '/cont/tokenuri']] as [$metoda, $cale]) {
            $r = $this->app->web($metoda, $cale);
            $this->assertSame(303, $r->status, $cale);
            $this->assertSame('/autentificare', $r->antet('Location'), 'La POST nu se păstrează „next”');
        }
    }

    public function testActiuniAdminInterziseCuratorilorSiVizitatorilor(): void
    {
        $tinta = $this->app->utilizator(Rol::Vizitator);
        foreach ([Rol::Vizitator, Rol::Curator] as $rol) {
            $this->app->logheaza($this->app->utilizator($rol));
            $this->assertSame(403, $this->app->web('POST', '/admin/utilizatori/' . $tinta->id . '/rol', ['rol' => 'admin'])->status);
            $this->assertSame(403, $this->app->web('POST', '/admin/epoci/1/sterge')->status);
        }
        $this->assertSame(Rol::Vizitator, $this->app->get(\App\Repository\UtilizatorRepository::class)->find((int) $tinta->id)?->rol);
    }

    public function testAdminulPoateSchimbaRolulIarContulSchimbatPrimesteDrepturileNoi(): void
    {
        $admin = $this->app->utilizator(Rol::Admin);
        $tinta = $this->app->utilizator(Rol::Vizitator);
        $this->app->logheaza($admin);

        $r = $this->app->web('POST', '/admin/utilizatori/' . $tinta->id . '/rol', ['rol' => 'curator']);

        $this->assertSame('/admin/utilizatori', $r->antet('Location'));
        $this->app->logheaza($tinta);
        $this->assertSame(200, $this->app->web('GET', '/curator')->status);
    }

    public function testRolInvalidNuSeAccepta(): void
    {
        $admin = $this->app->utilizator(Rol::Admin);
        $tinta = $this->app->utilizator(Rol::Vizitator);
        $this->app->logheaza($admin);

        $this->app->web('POST', '/admin/utilizatori/' . $tinta->id . '/rol', ['rol' => 'superadmin']);

        $this->assertSame(Rol::Vizitator, $this->app->get(\App\Repository\UtilizatorRepository::class)->find((int) $tinta->id)?->rol);
    }

    public function testCuratorulNuAreAccesLaExponatelePublicateAleAltuia(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($a, ['titlu' => 'Al lui A']);
        $this->app->logheaza($b);

        foreach ([['GET', '/curator/exponate/' . $e->id . '/editeaza'], ['POST', '/curator/exponate/' . $e->id], ['POST', '/curator/exponate/' . $e->id . '/sterge'], ['POST', '/curator/exponate/' . $e->id . '/stare']] as [$metoda, $cale]) {
            $r = $this->app->web($metoda, $cale, ['titlu' => 'Furat', 'stare' => 'draft']);
            $this->assertSame(403, $r->status, "$metoda $cale");
        }
        $this->assertNotNull($this->app->get(\App\Repository\ExponatRepository::class)->find((int) $e->id));
        $this->assertSame('Al lui A', $this->app->get(\App\Repository\ExponatRepository::class)->find((int) $e->id)?->titlu);
    }

    public function testCuratorulNuVedeNiciExistentaCiornelorAltuia(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $draft = $this->app->exponat($a, ['stare' => 'draft']);
        $this->app->logheaza($b);

        $this->assertSame(404, $this->app->web('GET', '/curator/exponate/' . $draft->id . '/editeaza')->status);
        $this->assertSame(404, $this->app->web('POST', '/curator/exponate/' . $draft->id . '/sterge')->status);
    }

    public function testImaginileSiMetadateleAltuiaNuPotFiSterse(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($a);
        $imagine = $this->app->get(UploadService::class)->salveaza((int) $e->id, $this->app->fisierIncarcat(TestApp::png()), null, true);
        $this->app->logheaza($a);
        $this->app->web('POST', '/curator/exponate/' . $e->id . '/metadate', ['element' => 'creator', 'valoare' => 'Meșter']);
        $idMeta = (int) $this->app->pdo()->query('SELECT id FROM metadate')->fetchColumn();

        $this->app->logheaza($b);
        $this->assertSame(403, $this->app->web('POST', '/curator/imagini/' . $imagine->id . '/sterge')->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/imagini/' . $imagine->id . '/principala')->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/metadate/' . $idMeta . '/sterge')->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/metadate/' . $idMeta, ['element' => 'creator', 'valoare' => 'Alterat'])->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/imagini/' . $imagine->id, ['text_alternativ' => 'Alterat'])->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/exponate/' . $e->id . '/metadate', ['element' => 'creator', 'valoare' => 'X'])->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/exponate/' . $e->id . '/imagini', fisiere: ['imagine' => $this->app->fisierIncarcat(TestApp::png())])->status);

        $this->assertFileExists($this->app->directorUpload . '/' . $imagine->fisier);
        $this->assertSame(1, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM metadate')->fetchColumn());
        $this->assertSame(1, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM imagini')->fetchColumn());
        $this->assertSame('Meșter', $this->app->pdo()->query('SELECT valoare FROM metadate')->fetchColumn(), 'Valoarea nu a fost alterată');
    }

    public function testTokenulAltuiaNuPoateFiRevocat(): void
    {
        $a = $this->app->utilizator();
        $b = $this->app->utilizator();
        $token = $this->app->token($a);
        $id = $this->app->get(TokenService::class)->lista($a)[0]['id'];
        $this->app->logheaza($b);

        $this->app->web('POST', '/cont/tokenuri/' . $id . '/sterge');

        $this->assertNotNull($this->app->get(TokenService::class)->autentifica($token), 'Tokenul lui A funcționează în continuare');
    }

    public function testComentariulAltuiaNuPoateFiSters(): void
    {
        $autor = $this->app->utilizator();
        $strain = $this->app->utilizator();
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $this->app->logheaza($autor);
        $this->app->web('POST', '/exponate/' . $e->id . '/comentarii', ['text' => 'Comentariul meu']);
        $id = (int) $this->app->pdo()->query('SELECT id FROM comentarii')->fetchColumn();

        $this->app->logheaza($strain);
        $this->assertSame(403, $this->app->web('POST', '/comentarii/' . $id . '/sterge')->status);
        $this->assertSame(403, $this->app->web('POST', '/comentarii/' . $id, ['text' => 'Text schimbat de altcineva'])->status);
        $this->assertSame('Comentariul meu', $this->app->pdo()->query('SELECT text FROM comentarii')->fetchColumn());
        $this->app->logheaza($this->app->utilizator(Rol::Admin));
        $this->assertSame(403, $this->app->web('POST', '/comentarii/' . $id, ['text' => 'Nici adminul nu rescrie'])->status);
        $this->assertSame(1, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM comentarii')->fetchColumn());
    }

    public function testPostFaraTokenCsrfEsteRefuzat(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->logheaza($curator);

        $r = $this->app->web('POST', '/curator/exponate', ['titlu' => 'Fără CSRF', 'data' => '1812', 'descriere' => 'Descriere suficient de lungă.'], cuCsrf: false);

        $this->assertSame(403, $r->status);
        $this->assertStringContainsString('CSRF', $r->corp);
        $this->assertSame(0, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM exponate')->fetchColumn());
        $this->assertTrue($this->app->log->areEveniment('securitate', 'csrf_invalid'));
    }

    public function testTokenCsrfGresitSauVechiEsteRefuzat(): void
    {
        $this->app->logheaza($this->app->utilizator(Rol::Curator));
        $vechi = $this->app->csrf();

        $this->assertSame(403, $this->app->web('POST', '/curator/exponate', ['_csrf' => 'altceva'], cuCsrf: false)->status);
        $this->assertSame(403, $this->app->web('POST', '/curator/exponate', ['_csrf' => ''], cuCsrf: false)->status);

        $this->app->get(\App\Core\Csrf::class)->reinnoieste();
        $this->assertSame(403, $this->app->web('POST', '/curator/exponate', ['_csrf' => $vechi], cuCsrf: false)->status);
    }

    public function testTokenulCsrfPoateVeniSiPrinAntet(): void
    {
        $this->app->logheaza($this->app->utilizator(Rol::Vizitator));

        $r = $this->app->web('POST', '/deconectare', cuCsrf: false, antete: ['X-CSRF-Token' => $this->app->csrf()]);

        $this->assertSame(303, $r->status);
    }

    public function testCsrfSeVerificaInaintePermisiuni(): void
    {
        // anonim + fără token: mai întâi redirect la login (nu se ajunge la acțiune)
        $this->assertSame(303, $this->app->web('POST', '/admin/epoci', cuCsrf: false)->status);
    }

    public function testCererileGetNuModificaDate(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator);
        $this->app->logheaza($curator);

        foreach (['/curator/exponate/' . $e->id . '/sterge', '/curator/exponate/' . $e->id . '/stare', '/deconectare'] as $cale) {
            $this->assertSame(405, $this->app->web('GET', $cale)->status, $cale);
        }
        $this->assertNotNull($this->app->get(\App\Repository\ExponatRepository::class)->find((int) $e->id));
    }
}
