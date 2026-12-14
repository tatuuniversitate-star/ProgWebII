<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Istorie\RomanNumeral;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RomanNumeralTest extends TestCase
{
    /** @return iterable<string,array{string,?int}> */
    public static function conversii(): iterable
    {
        yield 'unu' => ['I', 1];
        yield 'patru' => ['IV', 4];
        yield 'secolul XV' => ['XV', 15];
        yield 'majuscule și spații' => ['  xvi ', 16];
        yield 'nouăsprezece' => ['XIX', 19];
        yield 'anul 1994' => ['MCMXCIV', 1994];
        yield 'invalid: IIII' => ['IIII', null];
        yield 'invalid: VX' => ['VX', null];
        yield 'invalid: IC' => ['IC', null];
        yield 'invalid: litere' => ['ABC', null];
        yield 'gol' => ['', null];
    }

    #[DataProvider('conversii')]
    public function testConvertesteCifreRomane(string $text, ?int $asteptat): void
    {
        $this->assertSame($asteptat, RomanNumeral::laInt($text));
    }

    public function testConversiaInversaEsteConsecventaPentruToateNumerele(): void
    {
        for ($n = 1; $n <= 3999; ++$n) {
            $this->assertSame($n, RomanNumeral::laInt(RomanNumeral::laRoman($n)), "Numărul {$n}");
        }
    }

    public function testRefuzaNumereInAfaraIntervalului(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RomanNumeral::laRoman(0);
    }
}
