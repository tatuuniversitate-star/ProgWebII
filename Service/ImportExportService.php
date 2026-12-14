<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Database;
use App\Core\LoggerInterface;
use App\Domain\ElementDublinCore;
use App\Domain\Localitate;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Domain\Utilizator;
use App\Exception\ForbiddenException;
use App\Exception\ImportException;
use App\Exception\ValidationException;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\LocalitateRepository;
use App\Repository\MetadataRepository;
use JsonException;
use PDO;

/**
 * Import și export de exponate în format JSON (Dublin Core) și export CSV.
 * Importul este „totul sau nimic”: o singură tranzacție, iar orice eroare o anulează.
 */
final class ImportExportService
{
    public const int MAX_INREGISTRARI = 500;
    public const int MAX_BYTES = 2097152;

    public function __construct(
        private readonly ExponatRepository $exponate,
        private readonly ExponatService $serviciu,
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
        private readonly MetadataRepository $metadate,
        private readonly DublinCoreService $dublinCore,
        private readonly Clock $clock,
        private readonly LoggerInterface $log,
        private readonly PDO $pdo,
    ) {}

    /** Exportul public conține doar exponatele publicate. */
    public function exportaJson(?Utilizator $actor = null, bool $doarPublicate = true): string
    {
        $curator = !$doarPublicate && $actor !== null && !$actor->esteAdmin() ? $actor->id : null;
        $vederi = $this->exponate->pentruExport($curator, $doarPublicate);
        $colectie = $this->dublinCore->colectie($vederi, $this->clock->acum()->format('c'));

        return json_encode($colectie, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
    }

    /** CSV cu BOM UTF-8 (diacriticele se văd corect în Excel); celulele text sunt protejate împotriva „formula injection”. */
    public function exportaCsv(Utilizator $actor): string
    {
        if (!$actor->poate(Rol::Curator)) {
            throw new ForbiddenException('Exportul CSV este rezervat curatorilor.');
        }
        $vederi = $this->exponate->pentruExport($actor->esteAdmin() ? null : $actor->id, false);

        $flux = fopen('php://temp', 'r+');
        if ($flux === false) {
            throw new \RuntimeException('Nu se poate crea fluxul temporar pentru CSV.');
        }
        fwrite($flux, "\xEF\xBB\xBF");
        fputcsv($flux, ['id', 'titlu', 'data', 'an_start', 'an_sfarsit', 'epoca', 'localitate', 'etichete', 'stare', 'curator', 'adaugat_la', 'url'], ',', '"', '');
        foreach ($vederi as $v) {
            $e = $v->exponat;
            fputcsv($flux, [
                $e->id,
                self::celulaSigura($e->titlu),
                self::celulaSigura($e->data->text),
                $e->data->start,
                $e->data->sfarsit,
                self::celulaSigura($v->epocaNume),
                self::celulaSigura((string) $v->localitateNume),
                self::celulaSigura(implode('; ', $e->etichete)),
                $e->stare->value,
                self::celulaSigura($v->curatorNume),
                $e->creatLa->format('Y-m-d H:i:s'),
                $this->dublinCore->url((int) $e->id),
            ], ',', '"', '');
        }
        rewind($flux);
        $continut = (string) stream_get_contents($flux);
        fclose($flux);

        return $continut;
    }

    /**
     * Importă exponate dintr-un document JSON cu înregistrări Dublin Core. Exponatele importate
     * sunt create ca ciorne, pentru a fi verificate de curator înainte de publicare.
     *
     * @throws ImportException
     */
    public function importaJson(Utilizator $actor, string $continut): ImportRaport
    {
        if (!$actor->poate(Rol::Curator)) {
            throw new ForbiddenException('Importul este rezervat curatorilor.');
        }
        if (strlen($continut) > self::MAX_BYTES) {
            throw new ImportException('Fișierul depășește limita de 2 MB.');
        }
        try {
            $document = json_decode($continut, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new ImportException('Fișierul nu este JSON valid: ' . $e->getMessage());
        }
        $inregistrari = is_array($document) && isset($document['inregistrari']) && is_array($document['inregistrari'])
            ? $document['inregistrari']
            : $document;
        if (!is_array($inregistrari) || $inregistrari === [] || !array_is_list($inregistrari)) {
            throw new ImportException('Documentul trebuie să conțină o listă de înregistrări (sau cheia „inregistrari”).');
        }
        if (count($inregistrari) > self::MAX_INREGISTRARI) {
            throw new ImportException('Se pot importa cel mult ' . self::MAX_INREGISTRARI . ' de înregistrări o dată.');
        }

        $localitati = $this->localitati->toate();
        $epoci = $this->epoci->toate();

        $ids = [];
        $sarite = [];
        $erori = [];
        Database::tranzactie($this->pdo, function () use ($actor, $inregistrari, $localitati, $epoci, &$ids, &$sarite, &$erori): void {
            foreach ($inregistrari as $index => $inregistrare) {
                $nr = $index + 1;
                if (!is_array($inregistrare)) {
                    $erori[] = "Înregistrarea {$nr}: nu este un obiect JSON.";
                    continue;
                }
                try {
                    $pregatit = $this->pregateste($inregistrare, $localitati, $epoci);
                } catch (ValidationException $e) {
                    $erori[] = "Înregistrarea {$nr}: " . implode(' ', $e->errors);
                    continue;
                }
                if ($this->exponate->existaDuplicat((int) $actor->id, (string) $pregatit['date']['titlu'], (string) $pregatit['date']['data'])) {
                    $sarite[] = "Înregistrarea {$nr} („{$pregatit['date']['titlu']}”) există deja.";
                    continue;
                }
                try {
                    $exponat = $this->serviciu->creeaza($actor, $pregatit['date']);
                    foreach ($pregatit['metadate'] as [$element, $valoare, $limba]) {
                        $this->metadate->save(new Metadata((int) $exponat->id, $element, $valoare, $limba));
                    }
                    $ids[] = (int) $exponat->id;
                } catch (ValidationException $e) {
                    $erori[] = "Înregistrarea {$nr}: " . implode(' ', $e->errors);
                }
            }
            if ($erori !== []) {
                // Aruncarea anulează tranzacția: nu se importă nimic dacă măcar o înregistrare este greșită.
                throw new ImportException('Importul a fost anulat: ' . count($erori) . ' înregistrări au erori.', $erori);
            }
        });
        $this->log->info('import_json', ['curator' => $actor->id, 'create' => count($ids), 'sarite' => count($sarite)]);

        return new ImportRaport($ids, $sarite);
    }

    /**
     * Transformă o înregistrare Dublin Core în datele pentru ExponatService + metadate suplimentare.
     *
     * @param array<mixed> $inregistrare
     * @param list<Localitate> $localitati
     * @param list<\App\Domain\Epoca> $epoci
     * @return array{date:array<string,mixed>,metadate:list<array{0:ElementDublinCore,1:string,2:?string}>}
     */
    private function pregateste(array $inregistrare, array $localitati, array $epoci): array
    {
        $elemente = [];
        foreach ($inregistrare as $cheie => $valoare) {
            $element = is_string($cheie) ? ElementDublinCore::dinCheie($cheie) : null;
            if ($element === null) {
                continue; // câmpurile din afara standardului (@id, muzeu:perioada) se ignoră; data se reciește din dc:date
            }
            $valori = is_array($valoare) ? $valoare : [$valoare];
            foreach ($valori as $v) {
                if (!is_string($v) && !is_int($v) && !is_float($v)) {
                    throw new ValidationException([$element->value => "Elementul {$element->prefixat()} trebuie să conțină text."]);
                }
                $elemente[$element->value][] = trim((string) $v);
            }
        }

        $titluri = $elemente['title'] ?? [];
        $descrieri = $elemente['description'] ?? [];
        $date = $elemente['date'] ?? [];
        if ($titluri === [] || $descrieri === [] || $date === []) {
            throw new ValidationException(['dc' => 'Sunt obligatorii elementele dc:title, dc:description și dc:date.']);
        }

        $localitateId = null;
        $numeLocalitate = null;
        foreach ($elemente['coverage'] ?? [] as $acoperire) {
            $gasita = array_find($localitati, static fn(Localitate $l): bool => mb_strtolower($l->nume) === mb_strtolower($acoperire));
            if ($gasita !== null) {
                $localitateId = $gasita->id;
                $numeLocalitate = $gasita->nume;
                break;
            }
        }

        $metadate = [];
        $numeEpoci = array_map(static fn($e): string => mb_strtolower($e->nume), $epoci);
        $suplimentare = [
            'title' => array_slice($titluri, 1),
            'description' => array_slice($descrieri, 1),
            'date' => array_slice($date, 1),
        ];
        foreach ($elemente as $nume => $valori) {
            $element = ElementDublinCore::from($nume);
            if ($element === ElementDublinCore::Subject) {
                continue; // devine etichete
            }
            $de_salvat = $suplimentare[$nume] ?? $valori;
            if ($element === ElementDublinCore::Coverage) {
                // localitatea și epoca sunt deduse din câmpurile exponatului, nu se dublează
                $de_salvat = array_values(array_filter(
                    $valori,
                    static fn(string $c): bool => mb_strtolower($c) !== mb_strtolower((string) $numeLocalitate) && !in_array(mb_strtolower($c), $numeEpoci, true),
                ));
            }
            foreach ($de_salvat as $valoare) {
                $eroare = $this->dublinCore->valideaza($element, $valoare);
                if ($eroare !== null) {
                    throw new ValidationException([$element->value => "{$element->prefixat()}: {$eroare}"]);
                }
                $metadate[] = [$element, $valoare, null];
            }
        }

        return [
            'date' => [
                'titlu' => $titluri[0],
                'descriere' => $descrieri[0],
                'data' => $date[0],
                'localitate_id' => $localitateId,
                'etichete' => $elemente['subject'] ?? [],
                'stare' => 'draft',
            ],
            'metadate' => $metadate,
        ];
    }

    /** Un text care începe cu = + - @ (sau tab/CR) ar fi interpretat ca formulă de Excel: îl prefixăm cu apostrof. */
    public static function celulaSigura(string $valoare): string
    {
        return preg_match('/^[=+\-@\t\r]/', $valoare) === 1 ? "'" . $valoare : $valoare;
    }
}
