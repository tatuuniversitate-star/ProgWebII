<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Validator;
use App\Exception\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ValidatorTest extends TestCase
{
    public function testSirulEsteCuratatDeSpatii(): void
    {
        $v = new Validator(['nume' => "  Ion   Creangă \t "]);

        $this->assertSame('Ion Creangă', $v->sir('nume', 'Numele', 2, 50));
        $this->assertFalse($v->esuat());
    }

    public function testCampObligatoriuLipsa(): void
    {
        $v = new Validator(['nume' => '   ']);

        $this->assertNull($v->sir('nume', 'Numele'));
        $this->assertSame(['nume' => 'Numele este obligatoriu.'], $v->erori());
    }

    public function testCampFacultativGol(): void
    {
        $v = new Validator([]);

        $this->assertNull($v->sir('regiune', 'Regiunea', 0, 50, false));
        $this->assertFalse($v->esuat());
    }

    public function testLungimeaSeMasoaraInCaractereNuInOcteti(): void
    {
        $v = new Validator(['t' => 'ășțîâ']);

        $this->assertSame('ășțîâ', $v->sir('t', 'Textul', 5, 5));
    }

    public function testLungimeMinimaSiMaxima(): void
    {
        $v = new Validator(['scurt' => 'ab', 'lung' => str_repeat('x', 11)]);

        $this->assertNull($v->sir('scurt', 'Scurt', 3, 10));
        $this->assertNull($v->sir('lung', 'Lung', 1, 10));
        $this->assertStringContainsString('cel puțin 3', $v->erori()['scurt']);
        $this->assertStringContainsString('cel mult 10', $v->erori()['lung']);
    }

    public function testRefuzaCaracterelorDeControl(): void
    {
        $v = new Validator(['t' => "abc\x00def"]);

        $this->assertNull($v->sir('t', 'Textul'));
        $this->assertArrayHasKey('t', $v->erori());
    }

    public function testTextMultiLinieAcceptaNoiLiniDarNuControlul(): void
    {
        $v = new Validator(['a' => "rând 1\r\nrând 2", 'b' => "x\x07y"]);

        $this->assertSame("rând 1\nrând 2", $v->sir('a', 'A', 1, 100, true, true));
        $this->assertNull($v->sir('b', 'B', 1, 100, true, true));
    }

    public function testValoareNetextuala(): void
    {
        $v = new Validator(['nume' => ['x']]);

        $this->assertNull($v->sir('nume', 'Numele'));
        $this->assertStringContainsString('text', $v->erori()['nume']);
    }

    /** @return iterable<string,array{string,bool}> */
    public static function emailuri(): iterable
    {
        yield ['ion@exemplu.ro', true];
        yield ['ION@Exemplu.RO', true];
        yield ['fara-arond.ro', false];
        yield ['a@b', false];
        yield ['ion@@exemplu.ro', false];
        yield ['ion exemplu@x.ro', false];
        yield ["ion@exemplu.ro\nBcc: x@y.z", false];
    }

    #[DataProvider('emailuri')]
    public function testEmail(string $adresa, bool $valid): void
    {
        $v = new Validator(['email' => $adresa]);
        $rezultat = $v->email();

        $this->assertSame($valid, $rezultat !== null);
        if ($valid) {
            $this->assertSame(mb_strtolower($adresa), $rezultat);
        }
    }

    /** @return iterable<string,array{mixed,?int,?int,?int}> */
    public static function intregi(): iterable
    {
        yield ['42', 1, 100, 42];
        yield [42, 1, 100, 42];
        yield ['0', 0, 10, 0];
        yield ['-5', -10, 10, -5];
        yield ['007', null, null, null];
        yield ['4.2', null, null, null];
        yield ['abc', null, null, null];
        yield ['101', 1, 100, null];
        yield ['0', 1, 100, null];
    }

    #[DataProvider('intregi')]
    public function testIntreg(mixed $valoare, ?int $min, ?int $max, ?int $asteptat): void
    {
        $v = new Validator(['n' => $valoare]);

        $this->assertSame($asteptat, $v->intreg('n', 'Numărul', $min, $max));
    }

    public function testAlegereDinListaPermisa(): void
    {
        $v = new Validator(['stare' => 'publicat', 'rau' => 'sters']);

        $this->assertSame('publicat', $v->alegere('stare', 'Starea', ['draft', 'publicat']));
        $this->assertNull($v->alegere('rau', 'Starea', ['draft', 'publicat']));
    }

    public function testArunca(): void
    {
        $v = new Validator(['x' => '']);
        $v->sir('x', 'Câmpul');

        try {
            $v->arunca();
            $this->fail('Trebuia să arunce ValidationException');
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status());
            $this->assertArrayHasKey('x', $e->errors);
        }
    }

    public function testPrimaEroareARamasNesuprascrisa(): void
    {
        $v = new Validator([]);
        $v->eroare('c', 'prima');
        $v->eroare('c', 'a doua');

        $this->assertSame('prima', $v->erori()['c']);
    }
}
