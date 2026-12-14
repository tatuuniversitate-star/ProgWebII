<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\Domain\CriteriiCautare;
use App\Domain\ElementDublinCore;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Domain\Sortare;
use App\Domain\StareExponat;
use App\Repository\ExponatRepository;
use App\Repository\MetadataRepository;
use PDOException;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestApp;

final class ExponatRepositoryTest extends TestCase
{
    private TestApp $app;
    private ExponatRepository $repo;

    protected function setUp(): void
    {
        $this->app = new TestApp();
        $this->repo = $this->app->get(ExponatRepository::class);
    }

    /** @param list<\App\Domain\ExponatVedere> $vederi @return list<string> */
    private function titluri(array $vederi): array
    {
        return array_map(static fn($v): string => $v->exponat->titlu, $vederi);
    }

    public function testSalveazaSiCitesteExponatulCuEtichete(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['titlu' => 'Vas', 'etichete' => ['ceramică', 'Neolitic', 'ceramică']]);

        $this->assertNotNull($e->id);
        $gasit = $this->repo->find((int) $e->id);
        $this->assertSame('Vas', $gasit?->titlu);
        $this->assertSame(['ceramică', 'neolitic'], $gasit?->etichete, 'Etichetele sunt unice și în litere mici, sortate');
        $this->assertSame(1401, $gasit?->data->start);
        $this->assertSame(StareExponat::Publicat, $gasit?->stare);
    }

    public function testInexistentIntoarceNull(): void
    {
        $this->assertNull($this->repo->find(999));
        $this->assertNull($this->repo->findVedere(999));
    }

    public function testRelatiaManyToManyIntreExponateSiEtichete(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $a = $this->app->exponat($curator, ['titlu' => 'Aaa', 'etichete' => ['roman', 'monedă']]);
        $b = $this->app->exponat($curator, ['titlu' => 'Bbb', 'etichete' => ['roman']]);

        $this->assertSame(2, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM etichete')->fetchColumn(), 'Eticheta „roman” este partajată');
        $this->assertSame(3, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM exponat_eticheta')->fetchColumn());
        $this->assertSame(['roman' => 2, 'monedă' => 1], array_column($this->repo->etichetePopulare(), 'total', 'nume'));

        $rezultat = $this->repo->cauta(new CriteriiCautare(eticheta: 'ROMAN'), 1, 10);
        $this->assertEqualsCanonicalizing(['Aaa', 'Bbb'], $this->titluri($rezultat->elemente));

        $a->etichete = ['monedă'];
        $this->repo->save($a);
        $this->assertSame(['monedă'], $this->repo->find((int) $a->id)?->etichete);
        $this->assertSame(['roman'], $this->repo->find((int) $b->id)?->etichete);
    }

    public function testCautareDupaTextInTitluDescriereMetadateEtichetaSiLocalitate(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $soroca = $this->app->localitate('Soroca');
        $this->app->exponat($curator, ['titlu' => 'Cetatea veche']);
        $b = $this->app->exponat($curator, ['titlu' => 'Altceva', 'descriere' => 'Conține un tezaur de monede medievale.']);
        $c = $this->app->exponat($curator, ['titlu' => 'Obiect misterios', 'etichete' => 'fortificații']);
        $d = $this->app->exponat($curator, ['titlu' => 'Piatră', 'localitate_id' => $soroca->id]);
        $this->app->get(MetadataRepository::class)->save(new Metadata((int) $c->id, ElementDublinCore::Creator, 'Meșterul Manole'));

        $cauta = fn(string $q): array => $this->titluri($this->repo->cauta(new CriteriiCautare(q: $q), 1, 10)->elemente);

        $this->assertSame(['Cetatea veche'], $cauta('cetatea'));
        $this->assertSame(['Altceva'], $cauta('tezaur'), 'în descriere');
        $this->assertSame(['Obiect misterios'], $cauta('manole'), 'în metadate Dublin Core');
        $this->assertSame(['Obiect misterios'], $cauta('fortific'), 'în etichete');
        $this->assertSame(['Piatră'], $cauta('soroca'), 'în numele localității');
        $this->assertSame([], $cauta('inexistent'));
        $this->assertNotNull($b->id);
        $this->assertNotNull($d->id);
    }

    public function testCaracterelePecialeAleLikeNuSuntMetacaractere(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Reducere 50% la bilete']);
        $this->app->exponat($curator, ['titlu' => 'Vas simplu']);

        $titluri = fn(string $q): array => $this->titluri($this->repo->cauta(new CriteriiCautare(q: $q), 1, 10)->elemente);

        $this->assertSame(['Reducere 50% la bilete'], $titluri('50%'));
        $this->assertSame(['Reducere 50% la bilete'], $titluri('%'), '„%” caută caracterul literal, nu înseamnă „orice”: „Vas simplu” nu apare');
        $this->assertSame([], $titluri('_'), '„_” caută caracterul literal, nu „orice caracter”');
    }

    public function testInjectiaSqlInCautareNuAreEfect(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Vas']);

        foreach (["' OR '1'='1", "'; DROP TABLE exponate; --", "x' UNION SELECT * FROM utilizatori --"] as $atac) {
            $rezultat = $this->repo->cauta(new CriteriiCautare(q: $atac), 1, 10);
            $this->assertSame(0, $rezultat->total, $atac);
        }
        $this->assertSame(1, $this->repo->numara(), 'Tabela exponate există încă');
    }

    public function testFiltrareaDupaEpocaLocalitateSiInterval(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $loc = $this->app->localitate('Orhei');
        $this->app->exponat($curator, ['titlu' => 'Roman', 'data' => 'sec. II', 'localitate_id' => $loc->id]);
        $this->app->exponat($curator, ['titlu' => 'Medieval', 'data' => 'sec. XV']);
        $this->app->exponat($curator, ['titlu' => 'Modern', 'data' => '1812']);
        $titluri = fn(CriteriiCautare $c): array => $this->titluri($this->repo->cauta($c, 1, 10)->elemente);

        $this->assertSame(['Roman'], $titluri(new CriteriiCautare(epocaId: $this->app->epoca('antichitate')->id)));
        $this->assertSame(['Roman'], $titluri(new CriteriiCautare(localitateId: $loc->id)));
        $this->assertSame(['Medieval'], $titluri(new CriteriiCautare(deLa: 1450, panaLa: 1500)), 'Intervalul 1401–1500 se suprapune cu 1450–1500');
        $this->assertSame(['Medieval', 'Modern'], $titluri(new CriteriiCautare(deLa: 1500)), 'Suprapunere la capătul intervalului');
        $this->assertSame(['Roman', 'Medieval'], $titluri(new CriteriiCautare(panaLa: 1450)));
        $this->assertSame(['Medieval'], $titluri(new CriteriiCautare(q: 'e', deLa: 1000, panaLa: 1700)));
    }

    public function testSortarea(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Beta', 'data' => '1812']);
        $this->app->exponat($curator, ['titlu' => 'Alfa', 'data' => 'sec. XV']);
        $this->app->exponat($curator, ['titlu' => 'Gama', 'data' => 'sec. III î.Hr.']);
        $ordine = fn(Sortare $s): array => $this->titluri($this->repo->cauta(new CriteriiCautare(sortare: $s), 1, 10)->elemente);

        $this->assertSame(['Gama', 'Alfa', 'Beta'], $ordine(Sortare::Cronologic));
        $this->assertSame(['Beta', 'Alfa', 'Gama'], $ordine(Sortare::CronologicInvers));
        $this->assertSame(['Alfa', 'Beta', 'Gama'], $ordine(Sortare::Titlu));
        $this->assertSame(['Gama', 'Alfa', 'Beta'], $ordine(Sortare::Recente));
    }

    public function testPaginarea(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        for ($i = 1; $i <= 7; ++$i) {
            $this->app->exponat($curator, ['titlu' => "Exponat {$i}", 'data' => (string) (1000 + $i)]);
        }

        $p1 = $this->repo->cauta(new CriteriiCautare(), 1, 3);
        $p3 = $this->repo->cauta(new CriteriiCautare(), 3, 3);
        $p9 = $this->repo->cauta(new CriteriiCautare(), 9, 3);

        $this->assertSame(7, $p1->total);
        $this->assertSame(3, $p1->totalPagini());
        $this->assertSame(['Exponat 1', 'Exponat 2', 'Exponat 3'], $this->titluri($p1->elemente));
        $this->assertSame(['Exponat 7'], $this->titluri($p3->elemente));
        $this->assertSame([], $p9->elemente);
    }

    public function testCiorneleNuAparInCautareaPublica(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Public']);
        $this->app->exponat($curator, ['titlu' => 'Ciornă', 'stare' => 'draft']);

        $this->assertSame(['Public'], $this->titluri($this->repo->cauta(new CriteriiCautare(), 1, 10)->elemente));
        $toate = $this->repo->cauta(new CriteriiCautare(stare: null), 1, 10);
        $this->assertSame(2, $toate->total);
        $this->assertSame(1, $this->repo->numara(StareExponat::Draft));
        $this->assertSame(1, $this->repo->numara(StareExponat::Publicat, $curator->id));
    }

    public function testListaIncarcaEticheteleCuoSingurăInterogare(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        foreach (range(1, 5) as $i) {
            $this->app->exponat($curator, ['titlu' => "Exp{$i}", 'etichete' => ["t{$i}", 'comun']]);
        }

        $vederi = $this->repo->cauta(new CriteriiCautare(), 1, 10)->elemente;

        foreach ($vederi as $v) {
            $this->assertCount(2, $v->exponat->etichete);
            $this->assertContains('comun', $v->exponat->etichete);
        }
    }

    public function testTranzactiaAnuleazaTotulLaEroare(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['titlu' => 'Original']);
        $e->titlu = 'Modificat';
        $e->epocaId = 99999; // epocă inexistentă: încalcă cheia străină

        try {
            $this->repo->save($e);
            $this->fail('Trebuia să apară o eroare de integritate');
        } catch (PDOException) {
            // așteptat
        }

        $this->assertFalse($this->app->pdo()->inTransaction(), 'Tranzacția a fost închisă');
        $this->assertSame('Original', $this->repo->find((int) $e->id)?->titlu, 'Modificarea nu a rămas salvată');
    }

    public function testStergereaExponatuluiStergeEtichetaDeLegaturaSiMetadatele(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $e = $this->app->exponat($curator, ['etichete' => ['x']]);
        $this->app->get(MetadataRepository::class)->save(new Metadata((int) $e->id, ElementDublinCore::Rights, 'CC0'));

        $this->repo->delete((int) $e->id);

        $this->assertSame(0, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM exponat_eticheta')->fetchColumn());
        $this->assertSame(0, (int) $this->app->pdo()->query('SELECT COUNT(*) FROM metadate')->fetchColumn());
    }

    public function testNumararePeEpocaSugestiiSiDuplicate(): void
    {
        $curator = $this->app->utilizator(Rol::Curator);
        $this->app->exponat($curator, ['titlu' => 'Denar', 'data' => 'sec. II']);
        $this->app->exponat($curator, ['titlu' => 'Dinar', 'data' => 'sec. XV']);
        $this->app->exponat($curator, ['titlu' => 'Draft', 'data' => 'sec. XV', 'stare' => 'draft']);

        $numarare = $this->repo->numaraPeEpoca();
        $this->assertSame(1, $numarare[$this->app->epoca('antichitate')->id ?? 0]);
        $this->assertSame(1, $numarare[$this->app->epoca('evul-mediu')->id ?? 0], 'Ciornele nu se numără');
        $this->assertSame(['Denar', 'Dinar'], array_column($this->repo->sugestii('d'), 'titlu'));
        $this->assertSame([], $this->repo->sugestii('Draft'), 'Ciornele nu apar în sugestii');
        $this->assertTrue($this->repo->existaDuplicat((int) $curator->id, 'Denar', 'sec. II'));
        $this->assertFalse($this->repo->existaDuplicat((int) $curator->id, 'Denar', 'sec. III'));
    }
}
