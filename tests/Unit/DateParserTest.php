<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\Precizie;
use App\Istorie\DateParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DateParserTest extends TestCase
{
    /** @return iterable<string,array{string,int,int,Precizie,bool}> */
    public static function dateValide(): iterable
    {
        // text, start, sfarsit, precizie, circa
        yield 'secol' => ['sec. XV', 1401, 1500, Precizie::Secol, false];
        yield 'secol, formă lungă' => ['Secolul al XV-lea', 1401, 1500, Precizie::Secol, false];
        yield 'secol, majuscule și diacritice' => ['SECOLUL AL XVIII-LEA', 1701, 1800, Precizie::Secol, false];
        yield 'secolul I d.Hr.' => ['sec. I e.n.', 1, 100, Precizie::Secol, false];
        yield 'secolul XX' => ['sec. XX', 1901, 2000, Precizie::Secol, false];
        yield 'interval de secole' => ['secolele XV-XVI', 1401, 1600, Precizie::Interval, false];
        yield 'interval de secole scurt' => ['sec. XV–XVI', 1401, 1600, Precizie::Interval, false];
        yield 'începutul secolului' => ['începutul sec. XVII', 1601, 1625, Precizie::Secol, false];
        yield 'prima jumătate' => ['prima jumătate a sec. XIV', 1301, 1350, Precizie::Secol, false];
        yield 'mijlocul secolului' => ['mijlocul secolului al XVI-lea', 1541, 1560, Precizie::Secol, false];
        yield 'a doua jumătate' => ['a doua jumătate a sec. XVIII', 1751, 1800, Precizie::Secol, false];
        yield 'sfârșitul secolului' => ['sfârșitul sec. XV', 1476, 1500, Precizie::Secol, false];
        yield 'secol î.Hr.' => ['sec. III î.Hr.', -300, -201, Precizie::Secol, false];
        yield 'interval de secole î.Hr.' => ['sec. III-II î.Hr.', -300, -101, Precizie::Interval, false];
        yield 'începutul sec. î.Hr.' => ['începutul sec. II î.Hr.', -200, -176, Precizie::Secol, false];
        yield 'an' => ['1453', 1453, 1453, Precizie::An, false];
        yield 'an î.Hr.' => ['44 î.Hr.', -44, -44, Precizie::An, false];
        yield 'circa cu prefix' => ['c. 1450', 1440, 1460, Precizie::An, true];
        yield 'circa cuvânt' => ['circa 1450', 1440, 1460, Precizie::An, true];
        yield 'circa î.Hr.' => ['ca. 300 î.Hr.', -310, -290, Precizie::An, true];
        yield 'deceniu' => ['anii 1930', 1930, 1939, Precizie::Deceniu, false];
        yield 'interval de ani' => ['1450-1500', 1450, 1500, Precizie::Interval, false];
        yield 'interval cu „între”' => ['între 1450 și 1500', 1450, 1500, Precizie::Interval, false];
        yield 'interval î.Hr.' => ['300-200 î.Hr.', -300, -200, Precizie::Interval, false];
        yield 'mileniu' => ['mil. II', 1001, 2000, Precizie::Mileniu, false];
        yield 'mileniu î.Hr.' => ['Mileniul al III-lea î.Hr.', -3000, -2001, Precizie::Mileniu, false];
        yield 'dată ISO' => ['1453-05-29', 1453, 1453, Precizie::An, false];
        yield 'dată cu puncte' => ['29.05.1453', 1453, 1453, Precizie::An, false];
        yield 'dată cu luna scrisă' => ['27 august 1991', 1991, 1991, Precizie::An, false];
    }

    #[DataProvider('dateValide')]
    public function testInterpreteazaDatele(string $text, int $start, int $sfarsit, Precizie $precizie, bool $circa): void
    {
        $data = (new DateParser())->parseaza($text);

        $this->assertNotNull($data, "Data „{$text}” ar fi trebuit recunoscută");
        $this->assertSame($start, $data->start, 'început');
        $this->assertSame($sfarsit, $data->sfarsit, 'sfârșit');
        $this->assertSame($precizie, $data->precizie);
        $this->assertSame($circa, $data->circa);
    }

    /** @return iterable<string,array{string}> */
    public static function dateInvalide(): iterable
    {
        yield 'gol' => [''];
        yield 'doar spații' => ['   '];
        yield 'text oarecare' => ['acum mult timp'];
        yield 'anul zero' => ['0'];
        yield 'an în viitor îndepărtat' => ['5000'];
        yield 'cifră romană invalidă' => ['sec. IIII'];
        yield 'secol inexistent' => ['sec. XXXV'];
        yield 'interval inversat (d.Hr.)' => ['1500-1450'];
        yield 'interval inversat (î.Hr.)' => ['200-300 î.Hr.'];
        yield 'secole în ordine greșită' => ['sec. XVI-XV'];
        yield 'parte din interval de secole' => ['începutul sec. XV-XVI'];
        yield 'deceniu rotunjit greșit' => ['anii 1935'];
        yield 'mileniu viitor' => ['mil. V'];
        yield 'prea lung' => [str_repeat('1', 81)];
        yield 'cod injectat' => ['1453<script>'];
    }

    #[DataProvider('dateInvalide')]
    public function testRefuzaDateleNerecunoscute(string $text): void
    {
        $this->assertNull((new DateParser())->parseaza($text));
    }

    public function testPastreazaTextulIntrodusCuSpatiileNormalizate(): void
    {
        $data = (new DateParser())->parseaza("  Sfârșitul   sec.  XV ");

        $this->assertSame('Sfârșitul sec. XV', $data?->text);
    }

    public function testToleranțaCircaEsteConstanta(): void
    {
        $data = (new DateParser())->parseaza('c. 1000');

        $this->assertSame(1000 - DateParser::TOLERANTA_CIRCA, $data?->start);
        $this->assertSame(1000 + DateParser::TOLERANTA_CIRCA, $data?->sfarsit);
    }
}
