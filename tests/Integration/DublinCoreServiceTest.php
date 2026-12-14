<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\ElementDublinCore;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Repository\ExponatRepository;
use App\Repository\MetadataRepository;
use App\Service\DublinCoreService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class DublinCoreServiceTest extends TestCase
{
    private TestApp $app;
    private DublinCoreService $dc;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->dc = $this->app->get(DublinCoreService::class);
    }

    public function testElementeleImplicite(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $loc = $this->app->localitate('Soroca');
        $e = $this->app->exponat($curator, ['titlu' => 'Piatră de zid', 'data' => 'sfârșitul sec. XV', 'localitate_id' => $loc->id, 'etichete' => 'cetate, piatră']);
        $vedere = $this->app->get(ExponatRepository::class)->findVedere((int) $e->id);

        $el = $this->dc->elemente($vedere ?? throw new \LogicException(), [], []);

        $this->assertSame(['Piatră de zid'], $el['dc:title']);
        $this->assertSame(['sfârșitul sec. XV'], $el['dc:date']);
        $this->assertSame(['cetate', 'piatră'], $el['dc:subject']);
        $this->assertSame(['Soroca', 'Evul Mediu'], $el['dc:coverage']);
        $this->assertSame(['http://muzeu.test/exponate/' . $e->id], $el['dc:identifier']);
        $this->assertSame(['PhysicalObject'], $el['dc:type']);
        $this->assertSame(['ro'], $el['dc:language']);
        $this->assertSame(['Muzeu Test'], $el['dc:publisher']);
        $this->assertArrayNotHasKey('dc:creator', $el, 'Elementele fără valoare nu apar');
        $this->assertArrayNotHasKey('dc:format', $el);
    }

    public function testMetadateleExpliciteSeAdaugaSauInlocuiescImplicitele(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['titlu' => 'Vas']);
        $id = (int) $e->id;
        $repo = $this->app->get(MetadataRepository::class);
        foreach ([[ElementDublinCore::Creator, 'Meșter anonim'], [ElementDublinCore::Creator, 'Atelier local'], [ElementDublinCore::Title, 'Vas (titlu alternativ)'],
            [ElementDublinCore::Identifier, 'MV-001'], [ElementDublinCore::Type, 'Image'], [ElementDublinCore::Language, 'la'], [ElementDublinCore::Publisher, 'Muzeul Național']] as [$element, $valoare]) {
            $repo->save(new Metadata($id, $element, $valoare));
        }
        $vedere = $this->app->get(ExponatRepository::class)->findVedere($id) ?? throw new \LogicException();

        $el = $this->dc->elemente($vedere, $repo->dinExponat($id), ['image/png']);

        $this->assertSame(['Meșter anonim', 'Atelier local'], $el['dc:creator']);
        $this->assertSame(['Vas', 'Vas (titlu alternativ)'], $el['dc:title'], 'Titlul alternativ se adaugă');
        $this->assertSame(['MV-001'], $el['dc:identifier'], 'Identificatorul explicit înlocuiește URL-ul implicit');
        $this->assertSame(['Image'], $el['dc:type']);
        $this->assertSame(['la'], $el['dc:language']);
        $this->assertSame(['Muzeul Național'], $el['dc:publisher']);
        $this->assertSame(['image/png'], $el['dc:format'], 'Formatul implicit vine din tipurile MIME ale imaginilor');
    }

    public function testInregistrareaJsonAreContextSiPerioada(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['data' => 'c. 1450']);
        $vedere = $this->app->get(ExponatRepository::class)->findVedere((int) $e->id) ?? throw new \LogicException();

        $json = $this->dc->inregistrareExponat($vedere);

        $this->assertSame('http://purl.org/dc/elements/1.1/', $json['@context']['dc']);
        $this->assertSame('http://muzeu.test/exponate/' . $e->id, $json['@id']);
        $this->assertSame(1440, $json['muzeu:perioada']['an_start']);
        $this->assertSame(1460, $json['muzeu:perioada']['an_sfarsit']);
        $this->assertTrue($json['muzeu:perioada']['aproximativ']);
        $this->assertSame('Evul Mediu', $json['muzeu:perioada']['epoca']);
        $this->assertNotFalse(json_encode($json, JSON_THROW_ON_ERROR));
    }

    public function testColectiaFolosesteDouaInterogariPentruToateExponatele(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        foreach (range(1, 6) as $i) {
            $this->app->exponat($curator, ['titlu' => "Exponat {$i}"]);
        }
        $vederi = $this->app->get(ExponatRepository::class)->pentruExport(null, true);

        $colectie = $this->dc->colectie($vederi, '2026-06-15T12:00:00+00:00');

        $this->assertSame(6, $colectie['total']);
        $this->assertCount(6, $colectie['inregistrari']);
        $this->assertArrayHasKey('@context', $colectie);
        $this->assertArrayNotHasKey('@context', $colectie['inregistrari'][0], 'Contextul este declarat o singură dată');
        $this->assertStringContainsString('Dublin Core', $colectie['standard']);
    }

    /** @return iterable<string,array{ElementDublinCore,string,?string,bool}> */
    public static function validari(): iterable
    {
        yield 'creator valid' => [ElementDublinCore::Creator, 'Ion Creangă', null, true];
        yield 'valoare goală' => [ElementDublinCore::Creator, '   ', null, false];
        yield 'valoare prea lungă' => [ElementDublinCore::Description, str_repeat('a', 1001), null, false];
        yield 'caractere de control' => [ElementDublinCore::Creator, "a\x00b", null, false];
        yield 'tip din vocabularul DCMI' => [ElementDublinCore::Type, 'PhysicalObject', null, true];
        yield 'tip în afara vocabularului' => [ElementDublinCore::Type, 'Obiect', null, false];
        yield 'limbă validă' => [ElementDublinCore::Language, 'ro', null, true];
        yield 'limbă cu regiune' => [ElementDublinCore::Language, 'en-GB', null, true];
        yield 'limbă invalidă' => [ElementDublinCore::Language, 'romana', null, false];
        yield 'cod de limbă al valorii valid' => [ElementDublinCore::Creator, 'Ion', 'ro', true];
        yield 'cod de limbă al valorii invalid' => [ElementDublinCore::Creator, 'Ion', 'RO!', false];
    }

    #[DataProvider('validari')]
    public function testValidareaValorilor(ElementDublinCore $element, string $valoare, ?string $limba, bool $valid): void
    {
        $this->assertSame($valid, $this->dc->valideaza($element, $valoare, $limba) === null);
    }
}
