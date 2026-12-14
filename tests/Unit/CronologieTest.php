<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Istorie\Cronologie;
use App\Istorie\DataIstorica;
use App\Istorie\DateParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CronologieTest extends TestCase
{
    /** @return iterable<string,array{int,int}> */
    public static function secole(): iterable
    {
        yield [1, 1];
        yield [100, 1];
        yield [101, 2];
        yield [1450, 15];
        yield [1500, 15];
        yield [1501, 16];
        yield [2000, 20];
        yield [-1, 1];
        yield [-100, 1];
        yield [-101, 2];
        yield [-251, 3];
    }

    #[DataProvider('secole')]
    public function testNumarulSecolului(int $an, int $secol): void
    {
        $this->assertSame($secol, Cronologie::numarSecol($an));
    }

    public function testEtichetele(): void
    {
        $this->assertSame('sec. XV', Cronologie::etichetaSecol(1450));
        $this->assertSame('sec. III î.Hr.', Cronologie::etichetaSecol(-251));
        $this->assertSame('înainte de 3000 î.Hr.', Cronologie::etichetaSecol(-5000));
    }

    public function testFormatareaIntervalelor(): void
    {
        $this->assertSame('1453', Cronologie::formateazaInterval(1453, 1453));
        $this->assertSame('1401–1500', Cronologie::formateazaInterval(1401, 1500));
        $this->assertSame('300–200 î.Hr.', Cronologie::formateazaInterval(-300, -200));
        $this->assertSame('50 î.Hr.–50', Cronologie::formateazaInterval(-50, 50));
    }

    public function testOrdoneazaCronologicDatePrecisSiAproximative(): void
    {
        $parser = new DateParser();
        $texte = ['1453', 'sec. XV', 'c. 1450', 'sec. III î.Hr.', 'anii 1930', 'începutul sec. XV'];
        $date = array_map(static fn(string $t): DataIstorica => $parser->parseaza($t) ?? throw new \LogicException($t), $texte);

        $sortate = Cronologie::sorteaza($date, static fn(DataIstorica $d): DataIstorica => $d);

        $this->assertSame(
            ['sec. III î.Hr.', 'începutul sec. XV', 'sec. XV', 'c. 1450', '1453', 'anii 1930'],
            array_map(static fn(DataIstorica $d): string => $d->text, $sortate),
            'La același început, intervalul care se termină mai devreme vine primul (ordinea [început, sfârșit]).',
        );
    }

    public function testSortareaDescrescatoare(): void
    {
        $parser = new DateParser();
        $date = [$parser->parseaza('sec. X'), $parser->parseaza('sec. XX'), $parser->parseaza('sec. V')];

        $sortate = Cronologie::sorteaza($date, static fn(?DataIstorica $d): DataIstorica => $d ?? throw new \LogicException(), false);

        $this->assertSame(['sec. XX', 'sec. X', 'sec. V'], array_map(static fn(?DataIstorica $d): ?string => $d?->text, $sortate));
    }

    public function testGrupeazaPeSecolePastrandOrdinea(): void
    {
        $parser = new DateParser();
        $date = array_map(
            static fn(string $t): DataIstorica => $parser->parseaza($t) ?? throw new \LogicException($t),
            ['sec. III î.Hr.', '1401', 'c. 1450', '1500', '1501'],
        );

        $grupuri = Cronologie::grupeazaPeSecole($date, static fn(DataIstorica $d): DataIstorica => $d);

        $this->assertSame(['sec. III î.Hr.', 'sec. XV', 'sec. XVI'], array_keys($grupuri));
        $this->assertCount(3, $grupuri['sec. XV']);
    }
}
