<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\ElementDublinCore;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Domain\StareExponat;
use App\Exception\ForbiddenException;
use App\Exception\ImportException;
use App\Repository\ExponatRepository;
use App\Repository\MetadataRepository;
use App\Service\ImportExportService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class ImportExportServiceTest extends TestCase
{
    private TestApp $app;
    private ImportExportService $ie;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->ie = $this->app->get(ImportExportService::class);
    }

    /** @return array<string,mixed> */
    private static function inregistrare(array $modificari = []): array
    {
        return $modificari + [
            'dc:title' => ['Fibulă de bronz'],
            'dc:description' => ['Fibulă de bronz în formă de arc, folosită pentru prinderea hainelor.'],
            'dc:date' => ['sec. II'],
        ];
    }

    private static function json(array $inregistrari): string
    {
        return json_encode(['inregistrari' => $inregistrari], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    public function testExportulJsonPublicContineDoarExponatelePublicate(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Public']);
        $this->app->exponat($curator, ['titlu' => 'Ciornă secretă', 'stare' => 'draft']);

        $document = json_decode($this->ie->exportaJson(), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame(1, $document['total']);
        $this->assertSame(['Public'], $document['inregistrari'][0]['dc:title']);
        $this->assertStringNotContainsString('Ciornă secretă', json_encode($document, JSON_THROW_ON_ERROR));
    }

    public function testExportSiReimportPastreazaDatele(): void
    {
        $sursa = $this->app->utilizator(Rol::Curator);
        $loc = $this->app->localitate('Orhei');
        $e = $this->app->exponat($sursa, ['titlu' => 'Vas Orhei', 'data' => 'c. 1450', 'localitate_id' => $loc->id, 'etichete' => 'ceramică, medieval']);
        $this->app->get(MetadataRepository::class)->save(new Metadata((int) $e->id, ElementDublinCore::Creator, 'Meșter anonim'));
        $json = $this->ie->exportaJson();

        $destinatie = $this->app->utilizator(Rol::Curator);
        $raport = $this->ie->importaJson($destinatie, $json);

        $this->assertSame(1, $raport->create());
        $nou = $this->app->get(ExponatRepository::class)->find($raport->ids[0]);
        $this->assertSame('Vas Orhei', $nou?->titlu);
        $this->assertSame('c. 1450', $nou?->data->text);
        $this->assertSame(1440, $nou?->data->start);
        $this->assertSame($loc->id, $nou?->localitateId, 'Localitatea este regăsită după nume, din dc:coverage');
        $this->assertSame(['ceramică', 'medieval'], $nou?->etichete);
        $this->assertSame($destinatie->id, $nou?->curatorId, 'Exponatele importate aparțin celui care importă');
        $creatori = array_filter(
            $this->app->get(MetadataRepository::class)->dinExponat((int) $nou?->id),
            static fn(Metadata $m): bool => $m->element === ElementDublinCore::Creator,
        );
        $this->assertCount(1, $creatori);
    }

    public function testExponatelePortiteSuntMereuCiorne(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        $raport = $this->ie->importaJson($curator, self::json([self::inregistrare(['stare' => 'publicat', 'dc:subject' => ['x']])]));

        $this->assertSame(StareExponat::Draft, $this->app->get(ExponatRepository::class)->find($raport->ids[0])?->stare);
    }

    public function testAcceptaSiListaSimplaSiCheiFaraPrefix(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $json = json_encode([['title' => 'Fără prefix', 'description' => 'Descriere suficient de lungă pentru validare.', 'date' => '1812']], JSON_THROW_ON_ERROR);

        $raport = $this->ie->importaJson($curator, $json);

        $this->assertSame(1, $raport->create());
    }

    public function testImportulEsteTotulSauNimic(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $json = self::json([
            self::inregistrare(['dc:title' => ['Bun 1']]),
            self::inregistrare(['dc:title' => ['Bun 2']]),
            self::inregistrare(['dc:title' => ['Rău'], 'dc:date' => ['cândva']]),
            self::inregistrare(['dc:title' => ['Fără descriere'], 'dc:description' => []]),
        ]);

        try {
            $this->ie->importaJson($curator, $json);
            $this->fail('Trebuia ImportException');
        } catch (ImportException $e) {
            $this->assertCount(2, $e->errors);
            $this->assertStringContainsString('Înregistrarea 3', $e->errors[0]);
            $this->assertStringContainsString('Înregistrarea 4', $e->errors[1]);
        }
        $this->assertSame(0, $this->app->get(ExponatRepository::class)->numara(), 'Nicio înregistrare nu s-a salvat');
        $this->assertFalse($this->app->pdo()->inTransaction());
    }

    public function testDuplicateleSuntSarite(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $json = self::json([self::inregistrare()]);

        $prima = $this->ie->importaJson($curator, $json);
        $adoua = $this->ie->importaJson($curator, $json);

        $this->assertSame(1, $prima->create());
        $this->assertSame(0, $adoua->create());
        $this->assertCount(1, $adoua->sarite);
        $this->assertSame(1, $this->app->get(ExponatRepository::class)->numara());
    }

    /** @return iterable<string,array{string}> */
    public static function documenteInvalide(): iterable
    {
        yield 'JSON stricat' => ['{"inregistrari": ['];
        yield 'text oarecare' => ['nu e json'];
        yield 'obiect fără înregistrări' => ['{"altceva": 1}'];
        yield 'listă goală' => ['[]'];
        yield 'scalar' => ['42'];
        yield 'imbricat prea adânc' => [str_repeat('[', 20) . str_repeat(']', 20)];
    }

    #[DataProvider('documenteInvalide')]
    public function testDocumenteInvalide(string $continut): void
    {
        $this->expectException(ImportException::class);
        $this->ie->importaJson($this->app->utilizator(Rol::Curator), $continut);
    }

    public function testLimiteleDeDimensiune(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        try {
            $this->ie->importaJson($curator, self::json(array_fill(0, ImportExportService::MAX_INREGISTRARI + 1, self::inregistrare())));
            $this->fail('Prea multe înregistrări');
        } catch (ImportException $e) {
            $this->assertStringContainsString((string) ImportExportService::MAX_INREGISTRARI, $e->getMessage());
        }
        $this->expectException(ImportException::class);
        $this->ie->importaJson($curator, str_repeat(' ', ImportExportService::MAX_BYTES + 1));
    }

    public function testValoriNetextualeSiElementeInvalideSuntRefuzate(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);

        foreach ([
            self::inregistrare(['dc:title' => [['imbricat']]]),
            self::inregistrare(['dc:type' => ['Obiect oarecare']]),
            self::inregistrare(['dc:language' => ['romana']]),
        ] as $inregistrare) {
            try {
                $this->ie->importaJson($curator, self::json([$inregistrare]));
                $this->fail('Trebuia ImportException');
            } catch (ImportException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testCodulDinInregistrariNuSeExecutaNiciNuSeInterpreteaza(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $raport = $this->ie->importaJson($curator, self::json([self::inregistrare([
            'dc:title' => ['<script>alert(1)</script>'],
            '__proto__' => ['x' => 1],
            'class' => 'App\\Domain\\Utilizator',
            'dc:creator' => ["'; DROP TABLE exponate; --"],
        ])]));

        $this->assertSame(1, $raport->create());
        $this->assertSame(1, $this->app->get(ExponatRepository::class)->numara());
    }

    public function testVizitatorulNuPoateImportaSauExportaCsv(): void
    {
        $vizitator = $this->app->utilizator(Rol::Vizitator);

        try {
            $this->ie->importaJson($vizitator, self::json([self::inregistrare()]));
            $this->fail('403');
        } catch (ForbiddenException) {
            $this->addToAssertionCount(1);
        }
        $this->expectException(ForbiddenException::class);
        $this->ie->exportaCsv($vizitator);
    }

    public function testCsvAreBomAntetSiProtejeFataDeFormule(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => '=HYPERLINK("http://evil.example","Click")', 'etichete' => 'normal']);
        $this->app->exponat($curator, ['titlu' => '+cmd|\' /C calc\'!A0', 'data' => '1812']);
        $this->app->exponat($curator, ['titlu' => 'Titlu cu "ghilimele", virgulă și diacritice ăîșț']);

        $csv = $this->ie->exportaCsv($curator);

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv, 'BOM UTF-8 pentru Excel');
        $linii = array_map(static fn(string $linie): array => str_getcsv($linie, ',', '"', ''), array_filter(explode("\n", substr($csv, 3))));
        $this->assertSame(['id', 'titlu', 'data', 'an_start', 'an_sfarsit', 'epoca', 'localitate', 'etichete', 'stare', 'curator', 'adaugat_la', 'url'], $linii[0]);
        $titluri = array_column($linii, 1);
        $this->assertContains("'=HYPERLINK(\"http://evil.example\",\"Click\")", $titluri, 'Formula este neutralizată cu apostrof');
        $this->assertContains("'+cmd|' /C calc'!A0", $titluri);
        $this->assertContains('Titlu cu "ghilimele", virgulă și diacritice ăîșț', $titluri, 'Ghilimelele și virgulele sunt escapate corect');
        $this->assertCount(4, $linii);
    }

    /** @return iterable<string,array{string,string}> */
    public static function celule(): iterable
    {
        yield ['=1+1', "'=1+1"];
        yield ['+1', "'+1"];
        yield ['-1', "'-1"];
        yield ['@SUM(A1)', "'@SUM(A1)"];
        yield ["\tTab", "'\tTab"];
        yield ["\rCR", "'\rCR"];
        yield ['Normal', 'Normal'];
        yield ['1 + 1', '1 + 1'];
        yield ['', ''];
    }

    #[DataProvider('celule')]
    public function testCelulaSigura(string $intrare, string $asteptat): void
    {
        $this->assertSame($asteptat, ImportExportService::celulaSigura($intrare));
    }

    public function testCuratorulVedeInCsvDoarExponatelePropriiAdminulPeToate(): void
    {
        $a = $this->app->utilizator(Rol::Curator);
        $b = $this->app->utilizator(Rol::Curator);
        $admin = $this->app->utilizator(Rol::Admin);
        $this->app->exponat($a, ['titlu' => 'Al lui A']);
        $this->app->exponat($b, ['titlu' => 'Al lui B', 'stare' => 'draft']);

        $csvA = $this->ie->exportaCsv($a);
        $csvAdmin = $this->ie->exportaCsv($admin);

        $this->assertStringContainsString('Al lui A', $csvA);
        $this->assertStringNotContainsString('Al lui B', $csvA);
        $this->assertStringContainsString('Al lui B', $csvAdmin);
    }
}
