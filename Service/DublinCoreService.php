<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Config;
use App\Domain\ElementDublinCore;
use App\Domain\ExponatVedere;
use App\Domain\Metadata;
use App\Istorie\Cronologie;
use App\Repository\ImagineRepository;
use App\Repository\MetadataRepository;

/**
 * Descrierea exponatelor după standardul Dublin Core (DCMES 1.1, 15 elemente) și
 * exportul înregistrărilor în JSON (cu context JSON-LD).
 *
 * Elementele se obțin din două surse: câmpurile exponatului (titlu, descriere,
 * dată, etichete, localitate, epocă) și metadatele introduse de curator. Pentru
 * elementele pe care curatorul nu le-a completat se folosesc valori implicite
 * rezonabile (identificator = adresa paginii, tip = PhysicalObject, limbă = ro).
 */
final class DublinCoreService
{
    public function __construct(
        private readonly Config $config,
        private readonly MetadataRepository $metadate,
        private readonly ImagineRepository $imagini,
    ) {}

    public function url(int $id): string
    {
        return rtrim($this->config->string('APP_URL', 'http://localhost:8000'), '/') . '/exponate/' . $id;
    }

    /**
     * @param list<Metadata> $metadate
     * @param list<string> $tipuriMime
     * @return array<string,list<string>> elementele Dublin Core, cu cheile prefixate (dc:title ...)
     */
    public function elemente(ExponatVedere $vedere, array $metadate, array $tipuriMime): array
    {
        $exponat = $vedere->exponat;
        $explicite = [];
        foreach ($metadate as $m) {
            $explicite[$m->element->value][] = $m->valoare;
        }
        $rez = [];

        $rez[ElementDublinCore::Title->value] = [$exponat->titlu, ...($explicite['title'] ?? [])];
        $rez[ElementDublinCore::Description->value] = [$exponat->descriere, ...($explicite['description'] ?? [])];
        $rez[ElementDublinCore::Date->value] = [$exponat->data->text, ...($explicite['date'] ?? [])];
        $rez[ElementDublinCore::Subject->value] = [...$exponat->etichete, ...($explicite['subject'] ?? [])];

        $acoperire = $vedere->localitateNume !== null ? [$vedere->localitateNume, $vedere->epocaNume] : [$vedere->epocaNume];
        $rez[ElementDublinCore::Coverage->value] = [...$acoperire, ...($explicite['coverage'] ?? [])];

        $rez[ElementDublinCore::Identifier->value] = $explicite['identifier'] ?? [$this->url((int) $exponat->id)];
        $rez[ElementDublinCore::Type->value] = $explicite['type'] ?? ['PhysicalObject'];
        $rez[ElementDublinCore::Language->value] = $explicite['language'] ?? ['ro'];
        $rez[ElementDublinCore::Publisher->value] = $explicite['publisher'] ?? [$this->config->string('APP_NAME', 'Muzeul Virtual')];
        $rez[ElementDublinCore::Format->value] = $explicite['format'] ?? $tipuriMime;

        foreach ([ElementDublinCore::Creator, ElementDublinCore::Contributor, ElementDublinCore::Source, ElementDublinCore::Relation, ElementDublinCore::Rights] as $element) {
            $rez[$element->value] = $explicite[$element->value] ?? [];
        }

        $rezultat = [];
        foreach (ElementDublinCore::cases() as $element) {
            $valori = array_values(array_unique(array_filter($rez[$element->value] ?? [], static fn(string $v): bool => $v !== '')));
            if ($valori !== []) {
                $rezultat[$element->prefixat()] = $valori;
            }
        }

        return $rezultat;
    }

    /**
     * Înregistrarea JSON a unui exponat (fără context; contextul se adaugă la nivel de document).
     *
     * @param list<Metadata> $metadate
     * @param list<string> $tipuriMime
     * @return array<string,mixed>
     */
    public function inregistrare(ExponatVedere $vedere, array $metadate, array $tipuriMime): array
    {
        $data = $vedere->exponat->data;

        return ['@id' => $this->url((int) $vedere->exponat->id)]
            + $this->elemente($vedere, $metadate, $tipuriMime)
            + ['muzeu:perioada' => [
                'an_start' => $data->start,
                'an_sfarsit' => $data->sfarsit,
                'precizie' => $data->precizie->value,
                'aproximativ' => $data->circa,
                'interval' => Cronologie::formateazaInterval($data->start, $data->sfarsit),
                'epoca' => $vedere->epocaNume,
            ]];
    }

    /** @return array<string,mixed> înregistrarea unui singur exponat, cu @context */
    public function inregistrareExponat(ExponatVedere $vedere): array
    {
        $id = (int) $vedere->exponat->id;
        $metadate = $this->metadate->dinExponat($id);
        $mime = $this->imagini->tipuriMime([$id])[$id] ?? [];

        return ['@context' => $this->context()] + $this->inregistrare($vedere, $metadate, $mime);
    }

    /**
     * Colecția de exponate, cu două interogări pentru toate (metadate și imagini).
     *
     * @param list<ExponatVedere> $vederi
     * @return array<string,mixed>
     */
    public function colectie(array $vederi, string $generatLa): array
    {
        $ids = array_map(static fn(ExponatVedere $v): int => (int) $v->exponat->id, $vederi);
        $metadate = $this->metadate->dinExponate($ids);
        $mime = $this->imagini->tipuriMime($ids);

        $inregistrari = [];
        foreach ($vederi as $vedere) {
            $id = (int) $vedere->exponat->id;
            $inregistrari[] = $this->inregistrare($vedere, $metadate[$id] ?? [], $mime[$id] ?? []);
        }

        return [
            '@context' => $this->context(),
            'titlu' => $this->config->string('APP_NAME', 'Muzeul Virtual') . ' — arhivă digitală',
            'standard' => 'Dublin Core Metadata Element Set, versiunea 1.1 (ISO 15836)',
            'generat_la' => $generatLa,
            'total' => count($inregistrari),
            'inregistrari' => $inregistrari,
        ];
    }

    /** @return array<string,string> */
    public function context(): array
    {
        return [
            'dc' => ElementDublinCore::NAMESPACE_URI,
            'muzeu' => rtrim($this->config->string('APP_URL', 'http://localhost:8000'), '/') . '/ns/muzeu#',
        ];
    }

    /** Întoarce mesajul de eroare sau null dacă valoarea este acceptabilă pentru element. */
    public function valideaza(ElementDublinCore $element, string $valoare, ?string $limba = null): ?string
    {
        $valoare = trim($valoare);
        if ($valoare === '') {
            return 'Valoarea nu poate fi goală.';
        }
        if (mb_strlen($valoare) > 1000) {
            return 'Valoarea poate avea cel mult 1000 de caractere.';
        }
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $valoare) === 1) {
            return 'Valoarea conține caractere nepermise.';
        }
        if ($element === ElementDublinCore::Type && !in_array($valoare, ElementDublinCore::TIPURI_DCMI, true)) {
            return 'Tipul trebuie să fie din vocabularul DCMI: ' . implode(', ', ElementDublinCore::TIPURI_DCMI) . '.';
        }
        if ($element === ElementDublinCore::Language && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $valoare) !== 1) {
            return 'Limba trebuie să fie un cod ISO 639 (de exemplu ro, en, la).';
        }
        if ($limba !== null && $limba !== '' && preg_match('/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})*$/', $limba) !== 1) {
            return 'Codul limbii valorii nu este valid (de exemplu ro, en).';
        }

        return null;
    }
}
