<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Epoca;
use App\Istorie\DateParser;
use App\Istorie\EpocaClassifier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EpocaClassifierTest extends TestCase
{
    /** @return list<Epoca> */
    private static function epoci(): array
    {
        return [
            new Epoca('Preistorie', 'preistorie', -1000000, -3001, null, 1),
            new Epoca('Antichitate', 'antichitate', -3000, 475, null, 2),
            new Epoca('Evul Mediu', 'evul-mediu', 476, 1600, null, 3),
            new Epoca('Epoca modernă', 'epoca-moderna', 1601, 1917, null, 4),
            new Epoca('Epoca contemporană', 'epoca-contemporana', 1918, 9999, null, 5),
        ];
    }

    /** @return iterable<string,array{string,string}> */
    public static function incadrari(): iterable
    {
        yield ['mil. V î.Hr.', 'Preistorie'];
        yield ['sec. II', 'Antichitate'];
        yield ['sec. XV', 'Evul Mediu'];
        yield ['sfârșitul sec. XV', 'Evul Mediu'];
        yield ['1812', 'Epoca modernă'];
        yield ['c. 1900', 'Epoca modernă'];
        yield ['anii 1960', 'Epoca contemporană'];
        yield ['27 august 1991', 'Epoca contemporană'];
    }

    #[DataProvider('incadrari')]
    public function testIncadreazaDupaMijlocul(string $text, string $epoca): void
    {
        $data = (new DateParser())->parseaza($text);

        $this->assertNotNull($data);
        $this->assertSame($epoca, EpocaClassifier::pentru($data, self::epoci())?->nume);
    }

    public function testUnSecolPeLimitaDintreEpociVaAlegeEpocaMijlocului(): void
    {
        // sec. XVII = 1601–1700, complet în epoca modernă
        $data = (new DateParser())->parseaza('sec. XVII');
        $this->assertSame('Epoca modernă', EpocaClassifier::pentru($data ?? throw new \LogicException(), self::epoci())?->nume);

        // sec. V = 401–500: mijlocul 450 este în antichitate, deși o parte e în evul mediu
        $data = (new DateParser())->parseaza('sec. V');
        $this->assertSame('Antichitate', EpocaClassifier::pentru($data ?? throw new \LogicException(), self::epoci())?->nume);
    }

    public function testCandMijloculCadeInGolSeAlegeSuprapunereaMaiMare(): void
    {
        $epoci = [
            new Epoca('A', 'a', 1, 1000, null, 1),
            new Epoca('B', 'b', 1100, 2000, null, 2),
        ];
        $data = (new DateParser())->parseaza('1040-1180');

        $this->assertNotNull($data);
        $this->assertSame('B', EpocaClassifier::pentru($data, $epoci)?->nume);
    }

    public function testFaraEpociNuExistaIncadrare(): void
    {
        $data = (new DateParser())->parseaza('1453');

        $this->assertNull(EpocaClassifier::pentru($data ?? throw new \LogicException(), []));
    }

    public function testSuprapunereaSiAreEpoca(): void
    {
        $epoci = self::epoci();
        $data = (new DateParser())->parseaza('sec. XV') ?? throw new \LogicException();

        $this->assertTrue(EpocaClassifier::seSuprapune($epoci[2], $data));
        $this->assertFalse(EpocaClassifier::seSuprapune($epoci[3], $data));
        $this->assertTrue(EpocaClassifier::areEpoca($data, $epoci));
        $this->assertFalse(EpocaClassifier::areEpoca($data, [$epoci[0], $epoci[4]]));
    }
}
