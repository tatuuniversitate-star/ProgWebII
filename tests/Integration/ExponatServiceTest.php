<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\Rol;
use App\Domain\StareExponat;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Service\ExponatService;
use App\Service\UploadService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class ExponatServiceTest extends TestCase
{
    private TestApp $app;
    private ExponatService $serviciu;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->serviciu = $this->app->get(ExponatService::class);
    }

    /** @return array<string,mixed> */
    private static function date(array $modificari = []): array
    {
        return $modificari + ['titlu' => 'Vas ceramic', 'descriere' => 'Vas din ceramică, decorat cu motive geometrice.', 'data' => 'sec. XV'];
    }

    public function testCreareaDeducEpocaDinData(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        $e = $this->serviciu->creeaza($curator, self::date());

        $this->assertSame($this->app->epoca('evul-mediu')->id, $e->epocaId);
        $this->assertSame(StareExponat::Draft, $e->stare, 'Implicit exponatul este ciornă');
        $this->assertSame($curator->id, $e->curatorId);
    }

    public function testEpocaAlesaTrebuieSaSeSuprapunaCuData(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        try {
            $this->serviciu->creeaza($curator, self::date(['epoca_id' => $this->app->epoca('antichitate')->id]));
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('epoca_id', $e->errors);
            $this->assertStringContainsString('Antichitate', $e->errors['epoca_id']);
        }

        $ok = $this->serviciu->creeaza($curator, self::date(['epoca_id' => (string) $this->app->epoca('evul-mediu')->id]));
        $this->assertSame($this->app->epoca('evul-mediu')->id, $ok->epocaId);
    }

    /** @return iterable<string,array{array<string,mixed>,string}> */
    public static function creariInvalide(): iterable
    {
        yield 'titlu lipsă' => [['titlu' => ''], 'titlu'];
        yield 'titlu prea scurt' => [['titlu' => 'ab'], 'titlu'];
        yield 'titlu prea lung' => [['titlu' => str_repeat('a', 201)], 'titlu'];
        yield 'descriere prea scurtă' => [['descriere' => 'scurt'], 'descriere'];
        yield 'dată lipsă' => [['data' => ''], 'data'];
        yield 'dată nerecunoscută' => [['data' => 'cândva'], 'data'];
        yield 'localitate inexistentă' => [['localitate_id' => '9999'], 'localitate_id'];
        yield 'localitate nenumerică' => [['localitate_id' => 'abc'], 'localitate_id'];
        yield 'epocă inexistentă' => [['epoca_id' => '9999'], 'epoca_id'];
        yield 'stare nepermisă' => [['stare' => 'sters'], 'stare'];
        yield 'etichetă cu caractere speciale' => [['etichete' => '<script>'], 'etichete'];
        yield 'prea multe etichete' => [['etichete' => 'a,b,c,d,e,f,g,h,i,j,k'], 'etichete'];
        yield 'titlu cu caractere de control' => [['titlu' => "ab\x00cd"], 'titlu'];
    }

    /** @param array<string,mixed> $modificari */
    #[DataProvider('creariInvalide')]
    public function testValidareaLaCreare(array $modificari, string $camp): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        try {
            $this->serviciu->creeaza($curator, self::date($modificari));
            $this->fail('Trebuia ValidationException');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($camp, $e->errors);
        }
        $this->assertSame(0, $this->app->get(ExponatRepository::class)->numara());
    }

    public function testPublicareaCereODescriereSuficientDeLunga(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        $this->expectException(ValidationException::class);
        $this->serviciu->creeaza($curator, self::date(['descriere' => 'Descriere scurtă.', 'stare' => 'publicat']));
    }

    public function testVizitatorulNuPoateCreaExponate(): void
    {
        $this->expectException(ForbiddenException::class);
        $this->serviciu->creeaza($this->app->utilizator(Rol::Vizitator), self::date());
    }

    public function testCuratorulNuPoateModificaExponatulAltuiCurator(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $publicat = $this->app->exponat($a);

        try {
            $this->serviciu->actualizeaza($b, (int) $publicat->id, self::date(['titlu' => 'Furat']));
            $this->fail('Trebuia 403');
        } catch (ForbiddenException) {
            $this->assertNotSame('Furat', $this->app->get(ExponatRepository::class)->find((int) $publicat->id)?->titlu);
        }
        $this->assertTrue($this->app->log->areEveniment('securitate', 'acces_refuzat'));
    }

    public function testCiornaAltuiCuratorEsteInvizibilaPentruModificare(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $draft = $this->app->exponat($a, ['stare' => 'draft']);

        $this->expectException(NotFoundException::class);
        $this->serviciu->sterge($b, (int) $draft->id);
    }

    public function testAdministratorulPoateModificaOriceExponat(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $admin = $this->app->utilizator(Rol::Admin);
        $e = $this->app->exponat($curator);

        $nou = $this->serviciu->actualizeaza($admin, (int) $e->id, self::date(['titlu' => 'Titlu corectat de admin']));

        $this->assertSame('Titlu corectat de admin', $nou->titlu);
        $this->assertSame($curator->id, $nou->curatorId, 'Proprietarul nu se schimbă');
    }

    public function testActualizareaPartialaPastreazaCampurileNetrimise(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['etichete' => 'a, b', 'titlu' => 'Titlu inițial']);

        $nou = $this->serviciu->actualizeaza($curator, (int) $e->id, ['descriere' => 'O descriere nouă, destul de lungă pentru publicare.'], true);

        $this->assertSame('Titlu inițial', $nou->titlu);
        $this->assertSame(['a', 'b'], $nou->etichete);
        $this->assertSame('sec. XV', $nou->data->text);
        $this->assertStringStartsWith('O descriere nouă', $nou->descriere);
    }

    public function testSchimbareaDateiRecalculeazaEpocaCandNuMaiSePotriveste(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['data' => 'sec. XV']);

        $nou = $this->serviciu->actualizeaza($curator, (int) $e->id, ['data' => '1991'], true);
        $this->assertSame($this->app->epoca('epoca-contemporana')->id, $nou->epocaId);

        $ramas = $this->serviciu->actualizeaza($curator, (int) $e->id, ['data' => 'anii 1960'], true);
        $this->assertSame($this->app->epoca('epoca-contemporana')->id, $ramas->epocaId, 'Epoca potrivită se păstrează');
    }

    public function testActualizareaCompletaFaraEpocaReclasificaAutomat(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['data' => 'sec. XV']);

        $nou = $this->serviciu->actualizeaza($curator, (int) $e->id, self::date(['data' => 'sec. II', 'epoca_id' => '']));

        $this->assertSame($this->app->epoca('antichitate')->id, $nou->epocaId);
    }

    public function testSchimbareaStariiSiRegulaDePublicare(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->serviciu->creeaza($curator, self::date());

        $this->assertSame(StareExponat::Publicat, $this->serviciu->schimbaStare($curator, (int) $e->id, StareExponat::Publicat)->stare);
        $this->assertSame(StareExponat::Draft, $this->serviciu->schimbaStare($curator, (int) $e->id, StareExponat::Draft)->stare);
    }

    public function testStergereaExponatuluiStergeSiFisiereleImaginilor(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator);
        $imagine = $this->app->get(UploadService::class)->salveaza((int) $e->id, $this->app->fisierIncarcat(TestApp::png()), 'alt', true);
        $cale = $this->app->directorUpload . '/' . $imagine->fisier;
        $this->assertFileExists($cale);

        $this->serviciu->sterge($curator, (int) $e->id);

        $this->assertFileDoesNotExist($cale);
        $this->assertNull($this->app->get(ExponatRepository::class)->find((int) $e->id));
        $this->assertSame([], $this->app->get(ImagineRepository::class)->dinExponat((int) $e->id));
    }

    public function testTitlulCuHtmlSeStocheazaCaText(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        $e = $this->serviciu->creeaza($curator, self::date(['titlu' => '<script>alert(1)</script> Vas']));

        $this->assertSame('<script>alert(1)</script> Vas', $e->titlu, 'Datele se păstrează neschimbate; escaparea se face la afișare');
    }
}
