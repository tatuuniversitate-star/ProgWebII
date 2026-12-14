<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\CriteriiCautare;
use App\Domain\ElementDublinCore;
use App\Domain\Exponat;
use App\Domain\Pagina;
use App\Domain\Rol;
use App\Domain\Sortare;
use App\Domain\StareExponat;
use App\Domain\Utilizator;
use App\Istorie\DateParser;
use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

final class DomainTest extends TestCase
{
    private function exponat(string $titlu = 'Vas'): Exponat
    {
        $acum = new DateTimeImmutable('2026-01-01');

        return new Exponat($titlu, '  descriere  ', (new DateParser())->parseaza('sec. XV') ?? throw new LogicException(), 3, null, 1, StareExponat::Draft, [], $acum, $acum);
    }

    public function testIerarhiaRolurilor(): void
    {
        $this->assertTrue(Rol::Admin->poate(Rol::Curator));
        $this->assertTrue(Rol::Curator->poate(Rol::Vizitator));
        $this->assertTrue(Rol::Curator->poate(Rol::Curator));
        $this->assertFalse(Rol::Vizitator->poate(Rol::Curator));
        $this->assertFalse(Rol::Curator->poate(Rol::Admin));
    }

    public function testPropertyHooksAleUtilizatorului(): void
    {
        $u = new Utilizator('  Ana Pop ', '  ANA.Pop@Exemplu.RO ', 'hash', Rol::Vizitator, new DateTimeImmutable());

        $this->assertSame('Ana Pop', $u->nume);
        $this->assertSame('ana.pop@exemplu.ro', $u->email);
        $this->assertSame('A', $u->initiala, 'Proprietate virtuală, calculată la citire');
        $u->nume = 'Șerban';
        $this->assertSame('Ș', $u->initiala);
    }

    public function testVizibilitateAsimetricaPentruParolaSiId(): void
    {
        $u = new Utilizator('Ana', 'a@b.ro', 'hash', Rol::Vizitator, new DateTimeImmutable());

        $this->assertSame('hash', $u->parolaHash);
        $u->schimbaParola('nou');
        $this->assertSame('nou', $u->parolaHash);
        $this->expectException(\Error::class);
        $u->parolaHash = 'direct'; // @phpstan-ignore-line
    }

    public function testIdulSeAtribuieOSingurăDataDeTraitAreId(): void
    {
        $e = $this->exponat();
        $this->assertNull($e->id);

        $e->atribuieId(10);
        $this->assertSame(10, $e->id);

        $this->expectException(LogicException::class);
        $e->atribuieId(11);
    }

    public function testTitlulExponatuluiEsteCuratatSiNuPoateFiGol(): void
    {
        $e = $this->exponat('  Vas ceramic ');
        $this->assertSame('Vas ceramic', $e->titlu);
        $this->assertSame('descriere', $e->descriere);

        $this->expectException(InvalidArgumentException::class);
        $e->titlu = '   ';
    }

    public function testProprietateaVirtualaEstePublicat(): void
    {
        $e = $this->exponat();
        $this->assertFalse($e->estePublicat);
        $e->stare = StareExponat::Publicat;
        $this->assertTrue($e->estePublicat);
    }

    public function testVizualizarileSeModificaDoarPrinMetoda(): void
    {
        $e = $this->exponat();
        $e->inregistreazaVizualizare();
        $e->inregistreazaVizualizare();

        $this->assertSame(2, $e->vizualizari);
        $this->expectException(\Error::class);
        $e->vizualizari = 100; // @phpstan-ignore-line
    }

    public function testElementeleDublinCore(): void
    {
        $this->assertCount(15, ElementDublinCore::cases(), 'Dublin Core simplu are exact 15 elemente');
        $this->assertSame('dc:title', ElementDublinCore::Title->prefixat());
        $this->assertSame('http://purl.org/dc/elements/1.1/creator', ElementDublinCore::Creator->uri());
        $this->assertSame(ElementDublinCore::Coverage, ElementDublinCore::dinCheie('DC:Coverage'));
        $this->assertSame(ElementDublinCore::Date, ElementDublinCore::dinCheie(' date '));
        $this->assertNull(ElementDublinCore::dinCheie('dc:inexistent'));
        $this->assertNull(ElementDublinCore::dinCheie('@id'));
        foreach (ElementDublinCore::cases() as $el) {
            $this->assertNotSame('', $el->eticheta());
            $this->assertNotSame('', $el->explicatie());
        }
    }

    public function testSortareaFoloseșteDoarClauzeFixe(): void
    {
        $this->assertSame(Sortare::Cronologic, Sortare::dinText(null));
        $this->assertSame(Sortare::Cronologic, Sortare::dinText('titlu; DROP TABLE exponate'));
        $this->assertSame(Sortare::Titlu, Sortare::dinText('titlu'));
        foreach (Sortare::cases() as $s) {
            $this->assertMatchesRegularExpression('/^e\.[a-z_]+ (ASC|DESC)(, e\.[a-z_]+ (ASC|DESC))*$/', $s->sql());
        }
    }

    public function testCriteriileDinCerereIgnoraValoriInvalide(): void
    {
        $c = CriteriiCautare::dinCerere([
            'q' => '  soroca  ',
            'epoca' => '3',
            'localitate' => 'abc',
            'de_la' => '-500',
            'pana_la' => '1.5',
            'eticheta' => ['array'],
            'sortare' => 'nu-exista',
        ]);

        $this->assertSame('soroca', $c->q);
        $this->assertSame(3, $c->epocaId);
        $this->assertNull($c->localitateId);
        $this->assertSame(-500, $c->deLa);
        $this->assertNull($c->panaLa);
        $this->assertNull($c->eticheta);
        $this->assertSame(Sortare::Cronologic, $c->sortare);
        $this->assertSame(StareExponat::Publicat, $c->stare, 'Implicit se caută doar în exponatele publicate');
    }

    public function testCriteriileLimiteazaLungimeaTextului(): void
    {
        $c = CriteriiCautare::dinCerere(['q' => str_repeat('a', 500)]);

        $this->assertSame(100, mb_strlen((string) $c->q));
    }

    public function testPaginarea(): void
    {
        $p = new Pagina([], 41, 2, 20);

        $this->assertSame(3, $p->totalPagini());
        $this->assertTrue($p->areAnterioara());
        $this->assertTrue($p->areUrmatoare());
        $this->assertSame(1, (new Pagina([], 0, 1, 20))->totalPagini());
        $this->assertFalse((new Pagina([], 20, 1, 20))->areUrmatoare());
    }
}
