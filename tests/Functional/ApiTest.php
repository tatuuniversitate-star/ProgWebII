<?php

declare(strict_types=1);

namespace Tests\Functional;

use App\Domain\Rol;
use App\Repository\ExponatRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class ApiTest extends TestCase
{
    private TestApp $app;

    protected function setUp(): void
    {
        $this->app = new TestApp();
    }

    /** @return array<string,mixed> */
    private static function corp(array $modificari = []): array
    {
        return $modificari + ['titlu' => 'Fibulă de bronz', 'descriere' => 'Fibulă de bronz în formă de arc, descrisă în detaliu.', 'data' => 'sec. II', 'etichete' => ['bronz', 'roman']];
    }

    public function testAutentificareaIntoarceTokenFolosibil(): void
    {
        $u = $this->app->utilizator(Rol::Curator, 'api@exemplu.ro');

        $r = $this->app->api('POST', '/api/v1/autentificare', ['email' => 'api@exemplu.ro', 'parola' => TestApp::PAROLA]);

        $this->assertSame(200, $r->status);
        $json = TestApp::json($r);
        $this->assertMatchesRegularExpression('/^mv_[a-f0-9]{64}$/', $json['token']);
        $this->assertSame('Bearer', $json['tip']);
        $this->assertSame($u->id, $json['utilizator']['id']);
        $this->assertSame('no-store', $r->antet('Cache-Control'));

        $creat = $this->app->api('POST', '/api/v1/exponate', self::corp(), $json['token']);
        $this->assertSame(201, $creat->status);
    }

    public function testAutentificareaEsuata(): void
    {
        $this->app->utilizator(Rol::Curator, 'api@exemplu.ro');

        $r = $this->app->api('POST', '/api/v1/autentificare', ['email' => 'api@exemplu.ro', 'parola' => 'gresita']);

        $this->assertSame(401, $r->status);
        $this->assertSame('Bearer', $r->antet('WWW-Authenticate'));
        $this->assertSame(401, TestApp::json($r)['eroare']['cod']);
        $this->assertArrayNotHasKey('token', TestApp::json($r));
    }

    public function testAutentificareaCuDateIncompleteIntoarce422(): void
    {
        $r = $this->app->api('POST', '/api/v1/autentificare', ['email' => '']);

        $this->assertSame(422, $r->status);
        $detalii = TestApp::json($r)['eroare']['detalii'];
        $this->assertArrayHasKey('email', $detalii);
        $this->assertArrayHasKey('parola', $detalii);
    }

    public function testForțaBrutaPeApiIntoarce429(): void
    {
        $this->app->utilizator(Rol::Curator, 'api@exemplu.ro');
        for ($i = 0; $i < 5; ++$i) {
            $this->assertSame(401, $this->app->api('POST', '/api/v1/autentificare', ['email' => 'api@exemplu.ro', 'parola' => 'x' . $i])->status);
        }

        $r = $this->app->api('POST', '/api/v1/autentificare', ['email' => 'api@exemplu.ro', 'parola' => TestApp::PAROLA]);

        $this->assertSame(429, $r->status);
        $this->assertGreaterThan(0, (int) $r->antet('Retry-After'));
    }

    public function testListaPublicaEstePaginataSiFiltrabila(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        foreach (range(1, 5) as $i) {
            $this->app->exponat($curator, ['titlu' => "Exponat {$i}", 'data' => (string) (1000 + $i)]);
        }
        $this->app->exponat($curator, ['titlu' => 'Ciornă', 'stare' => 'draft']);

        $json = TestApp::json($this->app->api('GET', '/api/v1/exponate?pe_pagina=2&pagina=2'));

        $this->assertSame(['Exponat 3', 'Exponat 4'], array_column($json['date'], 'titlu'));
        $this->assertSame(['pagina' => 2, 'pe_pagina' => 2, 'total' => 5, 'total_pagini' => 3], $json['meta']);

        $filtrat = TestApp::json($this->app->api('GET', '/api/v1/exponate?q=exponat 5&de_la=1000&pana_la=1010'));
        $this->assertSame(1, $filtrat['meta']['total']);
        $this->assertSame('Evul Mediu', $filtrat['date'][0]['epoca']['nume']);
    }

    public function testParametriiDePaginareInvalidiSuntCorectati(): void
    {
        $this->app->exponat($this->app->utilizator(Rol::Curator));

        $json = TestApp::json($this->app->api('GET', '/api/v1/exponate?pagina=-5&pe_pagina=100000'));

        $this->assertSame(1, $json['meta']['pagina']);
        $this->assertSame(20, $json['meta']['pe_pagina'], 'O valoare în afara limitelor se înlocuiește cu cea implicită');
    }

    public function testDetaliulUnuiExponat(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $loc = $this->app->localitate('Soroca');
        $e = $this->app->exponat($curator, ['titlu' => 'Piatră', 'data' => 'c. 1450', 'localitate_id' => $loc->id, 'etichete' => 'cetate']);

        $r = $this->app->api('GET', '/api/v1/exponate/' . $e->id);

        $this->assertSame(200, $r->status);
        $d = TestApp::json($r)['date'];
        $this->assertSame('Piatră', $d['titlu']);
        $this->assertSame(['text' => 'c. 1450', 'an_start' => 1440, 'an_sfarsit' => 1460, 'interval' => '1440–1460', 'precizie' => 'an', 'aproximativ' => true], $d['data']);
        $this->assertSame('Soroca', $d['localitate']['nume']);
        $this->assertSame(['cetate'], $d['etichete']);
        $this->assertSame('/api/v1/exponate/' . $e->id . '/dublin-core', $d['dublin_core']);
        $this->assertArrayNotHasKey('parola_hash', $d);
    }

    public function testExponatInexistentSauCuIdInvalid(): void
    {
        $r = $this->app->api('GET', '/api/v1/exponate/999');
        $this->assertSame(404, $r->status);
        $this->assertSame('application/json; charset=utf-8', $r->antet('Content-Type'));
        $this->assertSame(404, TestApp::json($r)['eroare']['cod']);

        $this->assertSame(404, $this->app->api('GET', '/api/v1/exponate/abc')->status);
        $this->assertSame(404, $this->app->api('GET', '/api/v1/nu-exista')->status);
    }

    public function testCreareaNecesitaAutentificareSiRolCurator(): void
    {
        $r = $this->app->api('POST', '/api/v1/exponate', self::corp());
        $this->assertSame(401, $r->status);
        $this->assertSame('Bearer', $r->antet('WWW-Authenticate'));

        $vizitator = $this->app->token($this->app->utilizator(Rol::Vizitator));
        $r = $this->app->api('POST', '/api/v1/exponate', self::corp(), $vizitator);
        $this->assertSame(403, $r->status);
        $this->assertSame(0, $this->app->get(ExponatRepository::class)->numara());
    }

    public function testTokenInvalidSauExpiratDa401ChiarPeRutePublice(): void
    {
        foreach (['mv_' . str_repeat('a', 64), 'prostii', ''] as $token) {
            $r = $this->app->api('GET', '/api/v1/exponate', null, $token === '' ? null : $token);
            $this->assertSame($token === '' ? 200 : 401, $r->status, $token);
        }
        $token = $this->app->token($this->app->utilizator(Rol::Curator));
        $this->app->ceas->avanseaza('+31 days');
        $this->assertSame(401, $this->app->api('GET', '/api/v1/exponate', null, $token)->status);
    }

    public function testCreareaIntoarce201CuLocationSiExponatulCreat(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $token = $this->app->token($curator);

        $r = $this->app->api('POST', '/api/v1/exponate', self::corp(['stare' => 'publicat']), $token);

        $this->assertSame(201, $r->status);
        $json = TestApp::json($r)['date'];
        $this->assertSame('/api/v1/exponate/' . $json['id'], $r->antet('Location'));
        $this->assertSame('publicat', $json['stare']);
        $this->assertSame('Antichitate', $json['epoca']['nume']);
        $this->assertSame($curator->nume, $json['curator']);
        $this->assertSame(200, $this->app->api('GET', $r->antet('Location') ?? '')->status);
    }

    /** @return iterable<string,array{array<string,mixed>,string}> */
    public static function corpuriInvalide(): iterable
    {
        yield 'titlu lipsă' => [['titlu' => ''], 'titlu'];
        yield 'dată nerecunoscută' => [['data' => 'nu știu'], 'data'];
        yield 'epocă care nu se potrivește' => [['epoca_id' => 1], 'epoca_id'];
        yield 'localitate inexistentă' => [['localitate_id' => 999], 'localitate_id'];
        yield 'tip greșit pentru titlu' => [['titlu' => ['lista']], 'titlu'];
        yield 'etichete nevalide' => [['etichete' => [['imbricat']]], 'etichete'];
    }

    /** @param array<string,mixed> $modificari */
    #[DataProvider('corpuriInvalide')]
    public function testValidareaIntoarce422CuDetaliiPeCampuri(array $modificari, string $camp): void
    {
        $token = $this->app->token($this->app->utilizator(Rol::Curator));

        $r = $this->app->api('POST', '/api/v1/exponate', self::corp($modificari), $token);

        $this->assertSame(422, $r->status);
        $this->assertArrayHasKey($camp, TestApp::json($r)['eroare']['detalii']);
    }

    public function testCorpInvalidIntoarce400(): void
    {
        $token = $this->app->token($this->app->utilizator(Rol::Curator));

        $r = $this->app->kernel()->trateaza(\App\Http\Request::creeaza('POST', '/api/v1/exponate', [], ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json'], [], '{"titlu": '));

        $this->assertSame(400, $r->status);
        $this->assertSame(400, TestApp::json($r)['eroare']['cod']);
    }

    public function testPatchModificaDoarCampurileTrimise(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['titlu' => 'Titlu inițial', 'etichete' => 'a, b']);
        $token = $this->app->token($curator);

        $r = $this->app->api('PATCH', '/api/v1/exponate/' . $e->id, ['titlu' => 'Titlu nou'], $token);

        $this->assertSame(200, $r->status);
        $d = TestApp::json($r)['date'];
        $this->assertSame('Titlu nou', $d['titlu']);
        $this->assertSame('sec. XV', $d['data']['text']);
        $this->assertSame(['a', 'b'], $d['etichete']);
    }

    public function testIdorCuratorulBNuPoateModificaSauStergeExponatulLuiA(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $tokenB = $this->app->token($this->app->utilizator(Rol::Curator));
        $e = $this->app->exponat($a, ['titlu' => 'Al lui A']);

        $this->assertSame(403, $this->app->api('PATCH', '/api/v1/exponate/' . $e->id, ['titlu' => 'Furat'], $tokenB)->status);
        $this->assertSame(403, $this->app->api('DELETE', '/api/v1/exponate/' . $e->id, null, $tokenB)->status);
        $this->assertSame('Al lui A', $this->app->get(ExponatRepository::class)->find((int) $e->id)?->titlu);
    }

    public function testCiornaAltuiaEsteInvizibilaInApi(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $tokenB = $this->app->token($this->app->utilizator(Rol::Curator));
        $tokenA = $this->app->token($a);
        $draft = $this->app->exponat($a, ['stare' => 'draft']);

        $this->assertSame(404, $this->app->api('GET', '/api/v1/exponate/' . $draft->id)->status);
        $this->assertSame(404, $this->app->api('GET', '/api/v1/exponate/' . $draft->id, null, $tokenB)->status);
        $this->assertSame(404, $this->app->api('GET', '/api/v1/exponate/' . $draft->id . '/dublin-core')->status);
        $this->assertSame(404, $this->app->api('PATCH', '/api/v1/exponate/' . $draft->id, ['titlu' => 'Test'], $tokenB)->status);
        $this->assertSame(200, $this->app->api('GET', '/api/v1/exponate/' . $draft->id, null, $tokenA)->status);
    }

    public function testAdminulPoateModificaOriceExponat(): void
    {
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $tokenAdmin = $this->app->token($this->app->utilizator(Rol::Admin));

        $this->assertSame(200, $this->app->api('PATCH', '/api/v1/exponate/' . $e->id, ['titlu' => 'Corectat'], $tokenAdmin)->status);
    }

    public function testStergereaIntoarce204ApoiExponatulNuMaiExista(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator);
        $token = $this->app->token($curator);

        $r = $this->app->api('DELETE', '/api/v1/exponate/' . $e->id, null, $token);

        $this->assertSame(204, $r->status);
        $this->assertSame('', $r->corp);
        $this->assertSame(404, $this->app->api('GET', '/api/v1/exponate/' . $e->id)->status);
        $this->assertSame(404, $this->app->api('DELETE', '/api/v1/exponate/' . $e->id, null, $token)->status);
    }

    public function testMetodaNepermisaIntoarce405(): void
    {
        $r = $this->app->api('PUT', '/api/v1/exponate/1', ['titlu' => 'x']);

        $this->assertSame(405, $r->status);
        $this->assertStringContainsString('GET', (string) $r->antet('Allow'));
        $this->assertStringContainsString('PATCH', (string) $r->antet('Allow'));
        $this->assertSame(405, TestApp::json($r)['eroare']['cod']);
    }

    public function testInregistrareaDublinCoreCaJson(): void
    {
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator), ['titlu' => 'Denar', 'data' => 'sec. II']);

        $r = $this->app->api('GET', '/api/v1/exponate/' . $e->id . '/dublin-core');

        $this->assertSame(200, $r->status);
        $json = TestApp::json($r);
        $this->assertSame(['Denar'], $json['dc:title']);
        $this->assertSame(['sec. II'], $json['dc:date']);
        $this->assertSame('http://purl.org/dc/elements/1.1/', $json['@context']['dc']);
    }

    public function testComentariileDinApi(): void
    {
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $token = $this->app->token($this->app->utilizator(Rol::Vizitator));

        $this->assertSame(401, $this->app->api('POST', '/api/v1/exponate/' . $e->id . '/comentarii', ['text' => 'Salut'])->status);
        $r = $this->app->api('POST', '/api/v1/exponate/' . $e->id . '/comentarii', ['text' => 'Foarte interesant'], $token);
        $this->assertSame(201, $r->status);
        $this->assertSame(422, $this->app->api('POST', '/api/v1/exponate/' . $e->id . '/comentarii', ['text' => ''], $token)->status);

        $lista = TestApp::json($this->app->api('GET', '/api/v1/exponate/' . $e->id . '/comentarii'));
        $this->assertSame(['Foarte interesant'], array_column($lista['date'], 'text'));
    }

    public function testCronologiaDinApi(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Vechi', 'data' => 'sec. II']);
        $this->app->exponat($curator, ['titlu' => 'Nou', 'data' => '1991']);
        $this->app->exponat($curator, ['titlu' => 'Mediu', 'data' => 'c. 1450']);

        $json = TestApp::json($this->app->api('GET', '/api/v1/cronologie'));
        $this->assertSame(3, $json['total']);
        $this->assertSame(['sec. II', 'sec. XV', 'sec. XX'], array_column($json['grupuri'], 'eticheta'));
        $this->assertCount(5, $json['epoci']);

        $desc = TestApp::json($this->app->api('GET', '/api/v1/cronologie?ordine=desc&de_la=1000'));
        $this->assertSame(['sec. XX', 'sec. XV'], array_column($desc['grupuri'], 'eticheta'));
    }

    public function testInterpretareaDatelor(): void
    {
        $ok = TestApp::json($this->app->api('GET', '/api/v1/cronologie/interpretare?data=' . rawurlencode('sfârșitul sec. XV')));
        $this->assertTrue($ok['valida']);
        $this->assertSame('1476–1500', $ok['interval']);
        $this->assertSame('Evul Mediu', $ok['epoca']);

        $rau = TestApp::json($this->app->api('GET', '/api/v1/cronologie/interpretare?data=ceva'));
        $this->assertFalse($rau['valida']);
        $this->assertFalse(TestApp::json($this->app->api('GET', '/api/v1/cronologie/interpretare'))['valida']);
    }

    public function testReferintele(): void
    {
        $this->app->localitate('Soroca');

        $epoci = TestApp::json($this->app->api('GET', '/api/v1/epoci'))['date'];
        $this->assertSame(['Preistorie', 'Antichitate', 'Evul Mediu', 'Epoca modernă', 'Epoca contemporană'], array_column($epoci, 'nume'));
        $this->assertSame(['Soroca'], array_column(TestApp::json($this->app->api('GET', '/api/v1/localitati'))['date'], 'nume'));
    }

    public function testSugestiile(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Denar roman']);
        $this->app->exponat($curator, ['titlu' => 'Dinar medieval']);

        $this->assertSame(['Denar roman'], array_column(TestApp::json($this->app->api('GET', '/api/v1/cautare/sugestii?q=den'))['sugestii'], 'titlu'));
        $this->assertSame([], TestApp::json($this->app->api('GET', '/api/v1/cautare/sugestii?q=d'))['sugestii'], 'Sub două caractere nu se caută');
        $this->assertSame([], TestApp::json($this->app->api('GET', '/api/v1/cautare/sugestii?q[]=x'))['sugestii']);
    }

    public function testApiulNuFolosesteSesiuneaSiNuCereCsrf(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->logheaza($curator); // chiar și cu sesiune web activă, API-ul cere token Bearer

        $this->assertSame(401, $this->app->api('POST', '/api/v1/exponate', self::corp())->status);
    }

    public function testCorsDoarPentruOriginiPermise(): void
    {
        $permis = $this->app->api('GET', '/api/v1/epoci', null, null, ['Origin' => 'https://client.test']);
        $this->assertSame('https://client.test', $permis->antet('Access-Control-Allow-Origin'));
        $this->assertSame('Origin', $permis->antet('Vary'));

        $strain = $this->app->api('GET', '/api/v1/epoci', null, null, ['Origin' => 'https://evil.example']);
        $this->assertNull($strain->antet('Access-Control-Allow-Origin'));
        $this->assertSame(200, $strain->status);

        $preflight = $this->app->api('OPTIONS', '/api/v1/exponate', null, null, ['Origin' => 'https://client.test']);
        $this->assertSame(204, $preflight->status);
        $this->assertStringContainsString('PATCH', (string) $preflight->antet('Access-Control-Allow-Methods'));
        $this->assertStringContainsString('Authorization', (string) $preflight->antet('Access-Control-Allow-Headers'));
    }
}
