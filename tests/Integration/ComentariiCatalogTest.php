<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Rol;
use App\Exception\ConflictException;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Exception\TooManyRequestsException;
use App\Exception\ValidationException;
use App\Repository\ComentariuRepository;
use App\Repository\EpocaRepository;
use App\Repository\LocalitateRepository;
use App\Service\CatalogService;
use App\Service\ComentariuService;
use App\Service\RateLimiter;
use App\Service\UtilizatorService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class ComentariiCatalogTest extends TestCase
{
    private TestApp $app;

    protected function setUp(): void
    {
        $this->app = new TestApp();
    }

    public function testAdaugareaUnuiComentariu(): void
    {
        $autor = $this->app->utilizator(Rol::Vizitator);
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));

        $c = $this->app->get(ComentariuService::class)->adauga($autor, (int) $e->id, ['text' => "  Foarte frumos!\nMulțumesc.  "]);

        $this->assertNotNull($c->id);
        $this->assertSame("Foarte frumos!\nMulțumesc.", $c->text);
        $this->assertCount(1, $this->app->get(ComentariuRepository::class)->dinExponat((int) $e->id));
    }

    public function testComentariuInvalidSiExponatInexistent(): void
    {
        $autor = $this->app->utilizator(Rol::Vizitator);
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $serviciu = $this->app->get(ComentariuService::class);

        foreach (['', 'ab', str_repeat('x', 1001)] as $text) {
            try {
                $serviciu->adauga($autor, (int) $e->id, ['text' => $text]);
                $this->fail('Trebuia ValidationException');
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(NotFoundException::class);
        $serviciu->adauga($autor, 9999, ['text' => 'Salut']);
    }

    public function testNuSeComenteazaCiorne(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $draft = $this->app->exponat($curator, ['stare' => 'draft']);

        $this->expectException(NotFoundException::class);
        $this->app->get(ComentariuService::class)->adauga($curator, (int) $draft->id, ['text' => 'Test']);
    }

    public function testLimitaDeCinciComentariiPeMinut(): void
    {
        $autor = $this->app->utilizator(Rol::Vizitator);
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $serviciu = $this->app->get(ComentariuService::class);
        for ($i = 1; $i <= ComentariuService::MAXIM_PE_MINUT; ++$i) {
            $serviciu->adauga($autor, (int) $e->id, ['text' => "Comentariul {$i}"]);
        }

        try {
            $serviciu->adauga($autor, (int) $e->id, ['text' => 'Al șaselea']);
            $this->fail('Trebuia 429');
        } catch (TooManyRequestsException $ex) {
            $this->assertSame(60, $ex->retryAfter);
        }
        $this->app->ceas->avanseaza('+61 seconds');
        $this->assertNotNull($serviciu->adauga($autor, (int) $e->id, ['text' => 'Din nou']));
    }

    public function testCineStergeComentarii(): void
    {
        $curatorExponat = $this->app->utilizator(Rol::Curator);
        $alt = $this->app->utilizator(Rol::Curator);
        $autor = $this->app->utilizator(Rol::Vizitator);
        $strain = $this->app->utilizator(Rol::Vizitator);
        $admin = $this->app->utilizator(Rol::Admin);
        $e = $this->app->exponat($curatorExponat);
        $serviciu = $this->app->get(ComentariuService::class);
        $nou = static fn() => $serviciu->adauga($autor, (int) $e->id, ['text' => 'Comentariu de test']);

        $c = $nou();
        try {
            $serviciu->sterge($strain, (int) $c->id);
            $this->fail('Un străin nu poate șterge');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
        try {
            $serviciu->sterge($alt, (int) $c->id);
            $this->fail('Un alt curator nu poate șterge');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
        $serviciu->sterge($autor, (int) $c->id);
        $serviciu->sterge($curatorExponat, (int) $nou()->id);
        $serviciu->sterge($admin, (int) $nou()->id);
        $this->assertSame([], $this->app->get(ComentariuRepository::class)->dinExponat((int) $e->id));
    }

    public function testStergereaUtilizatoruluiStergeComentariileLui(): void
    {
        $autor = $this->app->utilizator(Rol::Vizitator);
        $admin = $this->app->utilizator(Rol::Admin);
        $e = $this->app->exponat($this->app->utilizator(Rol::Curator));
        $this->app->get(ComentariuService::class)->adauga($autor, (int) $e->id, ['text' => 'Comentariu']);

        $this->app->get(UtilizatorService::class)->sterge($admin, (int) $autor->id);

        $this->assertSame([], $this->app->get(ComentariuRepository::class)->dinExponat((int) $e->id));
    }

    /** @return iterable<string,array{array<string,string>,string}> */
    public static function epociInvalide(): iterable
    {
        yield 'suprapunere' => [['nume' => 'Nouă', 'an_start' => '1500', 'an_sfarsit' => '1700'], 'an_start'];
        yield 'nume duplicat' => [['nume' => 'evul mediu', 'an_start' => '2101', 'an_sfarsit' => '2200'], 'nume'];
        yield 'început după sfârșit' => [['nume' => 'Nouă', 'an_start' => '5000', 'an_sfarsit' => '4000'], 'an_sfarsit'];
        yield 'nume lipsă' => [['nume' => '', 'an_start' => '1', 'an_sfarsit' => '2'], 'nume'];
        yield 'an nenumeric' => [['nume' => 'Nouă', 'an_start' => 'abc', 'an_sfarsit' => '2'], 'an_start'];
        yield 'nume fără litere' => [['nume' => '!!!', 'an_start' => '2101', 'an_sfarsit' => '2200'], 'nume'];
    }

    /** @param array<string,string> $date */
    #[DataProvider('epociInvalide')]
    public function testEpociInvalide(array $date, string $camp): void
    {
        try {
            $this->app->get(CatalogService::class)->salveazaEpoca($date);
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($camp, $e->errors);
        }
    }

    public function testEpocaSeModificaSiSeStergeDoarCandNuAreExponate(): void
    {
        $catalog = $this->app->get(CatalogService::class);
        $epoci = $this->app->get(EpocaRepository::class);
        // Epocile acoperă toată axa timpului, deci pentru una nouă trebuie mai întâi scurtată „Epoca contemporană”.
        $contemporana = $this->app->epoca('epoca-contemporana');
        $catalog->salveazaEpoca(['nume' => $contemporana->nume, 'an_start' => '1918', 'an_sfarsit' => '2100'], (int) $contemporana->id);
        $libera = $catalog->salveazaEpoca(['nume' => 'Epoca Viitorului', 'an_start' => '2101', 'an_sfarsit' => '2500']);
        $this->assertSame('epoca-viitorului', $libera->slug);

        $modificata = $catalog->salveazaEpoca(['nume' => 'Epoca Viitorului', 'an_start' => '2101', 'an_sfarsit' => '2600'], (int) $libera->id);
        $this->assertSame(2600, $epoci->find((int) $modificata->id)?->anSfarsit, 'Se poate salva peste ea însăși, fără conflict de nume');
        $catalog->stergeEpoca((int) $libera->id);
        $this->assertNull($epoci->find((int) $libera->id));

        $this->app->exponat($this->app->utilizator(Rol::Curator), ['data' => 'sec. II']);
        $this->expectException(ConflictException::class);
        $catalog->stergeEpoca((int) $this->app->epoca('antichitate')->id);
    }

    public function testLocalitati(): void
    {
        $catalog = $this->app->get(CatalogService::class);
        $repo = $this->app->get(LocalitateRepository::class);

        $l = $catalog->salveazaLocalitate(['nume' => 'Cahul', 'regiune' => 'raionul Cahul', 'latitudine' => '45,9042', 'longitudine' => '28.1944', 'titlu_wikipedia' => 'Cahul']);
        $this->assertSame(45.9042, $repo->find((int) $l->id)?->latitudine);
        $this->assertSame('Republica Moldova', $l->tara);

        $catalog->salveazaLocalitate(['nume' => 'Cahul', 'regiune' => 'alt raion'], (int) $l->id);
        $this->assertSame('alt raion', $repo->find((int) $l->id)?->regiune);
        $this->assertNull($repo->find((int) $l->id)?->latitudine);

        $this->app->exponat($this->app->utilizator(Rol::Curator), ['localitate_id' => $l->id]);
        $this->expectException(ConflictException::class);
        $catalog->stergeLocalitate((int) $l->id);
    }

    /** @return iterable<string,array{array<string,string>,string}> */
    public static function localitatiInvalide(): iterable
    {
        yield 'latitudine în afara intervalului' => [['nume' => 'X1', 'latitudine' => '95', 'longitudine' => '20'], 'latitudine'];
        yield 'longitudine nenumerică' => [['nume' => 'X1', 'latitudine' => '45', 'longitudine' => 'est'], 'longitudine'];
        yield 'o singură coordonată' => [['nume' => 'X1', 'latitudine' => '45'], 'longitudine'];
        yield 'nume lipsă' => [['nume' => ''], 'nume'];
    }

    /** @param array<string,string> $date */
    #[DataProvider('localitatiInvalide')]
    public function testLocalitatiInvalide(array $date, string $camp): void
    {
        try {
            $this->app->get(CatalogService::class)->salveazaLocalitate($date);
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($camp, $e->errors);
        }
    }

    public function testSlugul(): void
    {
        $this->assertSame('evul-mediu-timpuriu', CatalogService::slug('Evul Mediu timpuriu'));
        $this->assertSame('cetatea-alba-1', CatalogService::slug('Cetatea Albă (1)'));
        $this->assertSame('', CatalogService::slug('???'));
    }

    public function testLimitatorulDeIncercari(): void
    {
        $limitator = $this->app->get(RateLimiter::class);
        for ($i = 0; $i < 3; ++$i) {
            $limitator->verifica('cheie', 3);
            $limitator->esec('cheie');
        }

        try {
            $limitator->verifica('cheie', 3);
            $this->fail('Trebuia 429');
        } catch (TooManyRequestsException $e) {
            $this->assertSame(RateLimiter::FEREASTRA_SECUNDE, $e->retryAfter);
        }
        $limitator->verifica('alta-cheie', 3);

        $this->app->ceas->avanseaza('+5 minutes');
        try {
            $limitator->verifica('cheie', 3);
            $this->fail('Încă blocat');
        } catch (TooManyRequestsException $e) {
            $this->assertSame(RateLimiter::FEREASTRA_SECUNDE - 300, $e->retryAfter);
        }

        $limitator->reseteaza('cheie');
        $limitator->verifica('cheie', 3);
        $this->addToAssertionCount(1);
    }

    public function testAdminulNuSeSchimbaPeSineNiciNuSeStergePeSine(): void
    {
        $admin = $this->app->utilizator(Rol::Admin);
        $serviciu = $this->app->get(UtilizatorService::class);

        foreach ([fn() => $serviciu->schimbaRol($admin, (int) $admin->id, Rol::Vizitator), fn() => $serviciu->sterge($admin, (int) $admin->id)] as $actiune) {
            try {
                $actiune();
                $this->fail('Trebuia ConflictException');
            } catch (ConflictException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testDoarAdminulGestioneazaConturile(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $alt = $this->app->utilizator(Rol::Vizitator);

        $this->expectException(ForbiddenException::class);
        $this->app->get(UtilizatorService::class)->schimbaRol($curator, (int) $alt->id, Rol::Admin);
    }

    public function testUtilizatorulCuExponateNuSePoateSterge(): void
    {
        $admin = $this->app->utilizator(Rol::Admin);
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator);

        $this->expectException(ConflictException::class);
        $this->app->get(UtilizatorService::class)->sterge($admin, (int) $curator->id);
    }

    public function testSchimbareaRoluluiDeCatreAdmin(): void
    {
        $admin = $this->app->utilizator(Rol::Admin);
        $user = $this->app->utilizator(Rol::Vizitator);

        $nou = $this->app->get(UtilizatorService::class)->schimbaRol($admin, (int) $user->id, Rol::Curator);

        $this->assertSame(Rol::Curator, $nou->rol);
        $this->assertTrue($this->app->log->areEveniment('securitate', 'rol_schimbat'));
    }
}
