<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Validator;
use App\Domain\Epoca;
use App\Domain\Localitate;
use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Repository\EpocaRepository;
use App\Repository\LocalitateRepository;

/** Epocile și localitățile: nomenclatoare gestionate de administratori. */
final class CatalogService
{
    public function __construct(
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
    ) {}

    /** @param array<string,mixed> $date */
    public function salveazaEpoca(array $date, ?int $id = null): Epoca
    {
        $v = new Validator($date);
        $nume = $v->sir('nume', 'Numele epocii', 2, 80);
        $start = $v->intreg('an_start', 'Anul de început', -1000000, 9999, true);
        $sfarsit = $v->intreg('an_sfarsit', 'Anul de sfârșit', -1000000, 9999, true);
        $descriere = $v->sir('descriere', 'Descrierea', 0, 1000, false, true);
        if ($start !== null && $sfarsit !== null && $start > $sfarsit) {
            $v->eroare('an_sfarsit', 'Anul de sfârșit nu poate fi înaintea celui de început.');
        }

        $existenta = $id !== null ? ($this->epoci->find($id) ?? throw new NotFoundException('Epoca nu există.')) : null;
        $slug = $nume !== null ? self::slug($nume) : '';
        if ($nume !== null && $slug === '') {
            $v->eroare('nume', 'Numele trebuie să conțină litere sau cifre.');
        }
        if ($nume !== null && $start !== null && $sfarsit !== null) {
            $celelalte = array_filter($this->epoci->toate(), static fn(Epoca $alta): bool => $alta->id !== $id);
            if (array_any($celelalte, static fn(Epoca $alta): bool => mb_strtolower($alta->nume) === mb_strtolower($nume) || $alta->slug === $slug)) {
                $v->eroare('nume', 'Există deja o epocă cu acest nume.');
            }
            $suprapusa = array_find($celelalte, static fn(Epoca $alta): bool => $start <= $alta->anSfarsit && $sfarsit >= $alta->anStart);
            if ($suprapusa !== null) {
                $v->eroare('an_start', "Intervalul se suprapune cu epoca „{$suprapusa->nume}”.");
            }
        }
        $v->arunca();

        if ($existenta === null) {
            return $this->epoci->save(new Epoca((string) $nume, $slug, (int) $start, (int) $sfarsit, $descriere));
        }
        $existenta->nume = (string) $nume;
        $existenta->slug = $slug;
        $existenta->anStart = (int) $start;
        $existenta->anSfarsit = (int) $sfarsit;
        $existenta->descriere = $descriere;

        return $this->epoci->save($existenta);
    }

    public function stergeEpoca(int $id): void
    {
        $this->epoci->find($id) ?? throw new NotFoundException('Epoca nu există.');
        if ($this->epoci->numaraExponate($id) > 0) {
            throw new ConflictException('Epoca are exponate asociate și nu poate fi ștearsă.');
        }
        $this->epoci->delete($id);
    }

    /** @param array<string,mixed> $date */
    public function salveazaLocalitate(array $date, ?int $id = null): Localitate
    {
        $v = new Validator($date);
        $nume = $v->sir('nume', 'Numele localității', 2, 100);
        $regiune = $v->sir('regiune', 'Raionul / regiunea', 0, 100, false);
        $tara = $v->sir('tara', 'Țara', 2, 80, false) ?? 'Republica Moldova';
        $lat = $this->coordonata($v, 'latitudine', 'Latitudinea', -90, 90);
        $lng = $this->coordonata($v, 'longitudine', 'Longitudinea', -180, 180);
        if (($lat === null) !== ($lng === null)) {
            $v->eroare('longitudine', 'Completați ambele coordonate sau niciuna.');
        }
        $wiki = $v->sir('titlu_wikipedia', 'Titlul paginii Wikipedia', 0, 150, false);

        $existenta = $id !== null ? ($this->localitati->find($id) ?? throw new NotFoundException('Localitatea nu există.')) : null;
        if ($nume !== null) {
            foreach ($this->localitati->toate() as $alta) {
                if ($alta->id !== $id && mb_strtolower($alta->nume) === mb_strtolower($nume)) {
                    $v->eroare('nume', 'Există deja o localitate cu acest nume.');
                }
            }
        }
        $v->arunca();

        if ($existenta === null) {
            return $this->localitati->save(new Localitate((string) $nume, $regiune, $tara, $lat, $lng, $wiki));
        }
        $existenta->nume = (string) $nume;
        $existenta->regiune = $regiune;
        $existenta->tara = $tara;
        $existenta->latitudine = $lat;
        $existenta->longitudine = $lng;
        $existenta->titluWikipedia = $wiki;

        return $this->localitati->save($existenta);
    }

    public function stergeLocalitate(int $id): void
    {
        $this->localitati->find($id) ?? throw new NotFoundException('Localitatea nu există.');
        if ($this->localitati->numaraExponate($id) > 0) {
            throw new ConflictException('Localitatea are exponate asociate și nu poate fi ștearsă.');
        }
        $this->localitati->delete($id);
    }

    public static function slug(string $text): string
    {
        $text = mb_strtolower($text);
        $text = strtr($text, ['ă' => 'a', 'â' => 'a', 'î' => 'i', 'ș' => 's', 'ş' => 's', 'ț' => 't', 'ţ' => 't']);

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', $text), '-');
    }

    private function coordonata(Validator $v, string $camp, string $eticheta, int $min, int $max): ?float
    {
        $text = $v->sir($camp, $eticheta, 0, 20, false);
        if ($text === null) {
            return null;
        }
        $valoare = filter_var(str_replace(',', '.', $text), FILTER_VALIDATE_FLOAT);
        if ($valoare === false || $valoare < $min || $valoare > $max) {
            $v->eroare($camp, "{$eticheta} trebuie să fie un număr între {$min} și {$max}.");

            return null;
        }

        return (float) $valoare;
    }
}
