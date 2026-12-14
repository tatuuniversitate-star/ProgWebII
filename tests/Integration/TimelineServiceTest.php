<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\CriteriiCautare;
use App\Domain\Rol;
use App\Service\TimelineService;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class TimelineServiceTest extends TestCase
{
    private TestApp $app;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $curator = $this->app->utilizator(Rol::Curator);
        // introduse intenționat în dezordine
        foreach ([['Radio', 'anii 1960'], ['Moneda', 'sec. II'], ['Sigiliu', 'mijlocul sec. XVI'], ['Harta', '1812'], ['Unelte', 'mil. V î.Hr.'], ['Cetate', 'sfârșitul sec. XV'], ['Ceas', 'c. 1900']] as [$titlu, $data]) {
            $this->app->exponat($curator, ['titlu' => $titlu, 'data' => $data]);
        }
        $this->app->exponat($curator, ['titlu' => 'Ciornă', 'data' => '1500', 'stare' => 'draft']);
    }

    public function testExponateleSuntOrdonateCronologicSiGrupatePeSecole(): void
    {
        $date = $this->app->get(TimelineService::class)->construieste(new CriteriiCautare());

        $this->assertSame(7, $date['total'], 'Ciornele nu apar');
        $this->assertSame(
            ['înainte de 3000 î.Hr.', 'sec. II', 'sec. XV', 'sec. XVI', 'sec. XIX', 'sec. XX'],
            array_column($date['grupuri'], 'eticheta'),
        );
        $titluri = array_merge(...array_map(static fn(array $g): array => array_column($g['exponate'], 'titlu'), $date['grupuri']));
        $this->assertSame(['Unelte', 'Moneda', 'Cetate', 'Sigiliu', 'Harta', 'Ceas', 'Radio'], $titluri);
    }

    public function testOrdineaInversa(): void
    {
        $date = $this->app->get(TimelineService::class)->construieste(new CriteriiCautare(), true);

        $titluri = array_merge(...array_map(static fn(array $g): array => array_column($g['exponate'], 'titlu'), $date['grupuri']));
        $this->assertSame(['Radio', 'Ceas', 'Harta', 'Sigiliu', 'Cetate', 'Moneda', 'Unelte'], $titluri);
    }

    public function testFiltrareaDupaInterval(): void
    {
        $date = $this->app->get(TimelineService::class)->construieste(new CriteriiCautare(deLa: 1400, panaLa: 1900));

        $titluri = array_merge(...array_map(static fn(array $g): array => array_column($g['exponate'], 'titlu'), $date['grupuri']));
        $this->assertSame(['Cetate', 'Sigiliu', 'Harta', 'Ceas'], $titluri);
        $this->assertSame(['min' => 1488, 'max' => 1900], $date['limite']);
    }

    public function testElementeleAuIntervalSiMarcajDeAproximare(): void
    {
        $date = $this->app->get(TimelineService::class)->construieste(new CriteriiCautare(q: 'moneda'));

        $element = $date['grupuri'][0]['exponate'][0];
        $this->assertSame('sec. II', $element['data_text']);
        $this->assertSame('101–200', $element['interval']);
        $this->assertTrue($element['aproximativ']);
        $this->assertSame(101, $element['an_start']);
        $this->assertSame('/exponate/' . $element['id'], $element['url']);
        $this->assertNull($element['imagine']);
    }

    public function testFaraRezultateLimiteleSuntNule(): void
    {
        $date = $this->app->get(TimelineService::class)->construieste(new CriteriiCautare(q: 'inexistent'));

        $this->assertSame(0, $date['total']);
        $this->assertSame([], $date['grupuri']);
        $this->assertSame(['min' => null, 'max' => null], $date['limite']);
        $this->assertCount(5, $date['epoci']);
    }
}
