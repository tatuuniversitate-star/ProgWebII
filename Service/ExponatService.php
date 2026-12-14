<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\Database;
use App\Core\LoggerInterface;
use App\Core\Validator;
use App\Domain\Epoca;
use App\Domain\Exponat;
use App\Domain\Rol;
use App\Domain\StareExponat;
use App\Domain\Utilizator;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Istorie\DataIstorica;
use App\Istorie\DateParser;
use App\Istorie\EpocaClassifier;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Repository\LocalitateRepository;
use PDO;

final class ExponatService
{
    public const int DESCRIERE_MINIM_PUBLICARE = 30;
    public const string MESAJ_DATA = 'Data nu este recunoscută. Exemple: „sec. XV”, „1453”, „c. 1450”, „sec. XV-XVI”, „anii 1930”, „mil. II î.Hr.”.';

    public function __construct(
        private readonly ExponatRepository $exponate,
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
        private readonly ImagineRepository $imagini,
        private readonly UploadService $upload,
        private readonly DateParser $parser,
        private readonly Clock $clock,
        private readonly LoggerInterface $log,
        private readonly PDO $pdo,
    ) {}

    /**
     * @param array<string,mixed> $date
     * @throws ForbiddenException
     * @throws ValidationException
     */
    public function creeaza(Utilizator $actor, array $date): Exponat
    {
        $this->cereCurator($actor);
        $valori = $this->valideaza($date, null, false);
        $acum = $this->clock->acum();
        $exponat = new Exponat(
            titlu: $valori['titlu'],
            descriere: $valori['descriere'],
            data: $valori['data'],
            epocaId: $valori['epocaId'],
            localitateId: $valori['localitateId'],
            curatorId: (int) $actor->id,
            stare: $valori['stare'],
            etichete: $valori['etichete'],
            creatLa: $acum,
            actualizatLa: $acum,
        );
        $this->exponate->save($exponat);
        $this->log->info('exponat_creat', ['exponat' => $exponat->id, 'curator' => $actor->id]);

        return $exponat;
    }

    /**
     * @param array<string,mixed> $date
     * @param bool $partial true la PATCH: câmpurile lipsă rămân neschimbate
     */
    public function actualizeaza(Utilizator $actor, int $id, array $date, bool $partial = false): Exponat
    {
        $exponat = $this->pentruEditare($actor, $id);
        $valori = $this->valideaza($date, $exponat, $partial);

        $exponat->titlu = $valori['titlu'];
        $exponat->descriere = $valori['descriere'];
        $exponat->data = $valori['data'];
        $exponat->epocaId = $valori['epocaId'];
        $exponat->localitateId = $valori['localitateId'];
        $exponat->stare = $valori['stare'];
        $exponat->etichete = $valori['etichete'];
        $exponat->actualizatLa = $this->clock->acum();
        $this->exponate->save($exponat);
        $this->log->info('exponat_actualizat', ['exponat' => $id, 'utilizator' => $actor->id]);

        return $exponat;
    }

    public function sterge(Utilizator $actor, int $id): void
    {
        $this->pentruEditare($actor, $id);
        $fisiere = array_map(static fn($i): string => $i->fisier, $this->imagini->dinExponat($id));
        Database::tranzactie($this->pdo, fn() => $this->exponate->delete($id));
        foreach ($fisiere as $fisier) {
            $this->upload->stergeFisier($fisier);
        }
        $this->log->info('exponat_sters', ['exponat' => $id, 'utilizator' => $actor->id]);
    }

    public function schimbaStare(Utilizator $actor, int $id, StareExponat $stare): Exponat
    {
        $exponat = $this->pentruEditare($actor, $id);
        if ($stare === StareExponat::Publicat && mb_strlen($exponat->descriere) < self::DESCRIERE_MINIM_PUBLICARE) {
            throw new ValidationException(['stare' => 'Pentru publicare, descrierea trebuie să aibă cel puțin ' . self::DESCRIERE_MINIM_PUBLICARE . ' de caractere.']);
        }
        $exponat->stare = $stare;
        $exponat->actualizatLa = $this->clock->acum();
        $this->exponate->save($exponat);

        return $exponat;
    }

    /**
     * Încarcă exponatul pentru modificare. Un utilizator fără drept primește 404 pentru
     * ciorne străine (nu dezvăluim că ele există) și 403 pentru exponate publicate.
     */
    public function pentruEditare(Utilizator $actor, int $id): Exponat
    {
        $this->cereCurator($actor);
        $exponat = $this->exponate->find($id);
        if ($exponat === null) {
            throw new NotFoundException('Exponatul nu există.');
        }
        if (!ExponatPolicy::poateEdita($actor, $exponat)) {
            $this->log->securitate('acces_refuzat', ['utilizator' => $actor->id, 'exponat' => $id]);
            throw $exponat->estePublicat ? new ForbiddenException('Puteți modifica doar exponatele create de dumneavoastră.') : new NotFoundException('Exponatul nu există.');
        }

        return $exponat;
    }

    private function cereCurator(Utilizator $actor): void
    {
        if (!$actor->poate(Rol::Curator)) {
            throw new ForbiddenException('Doar curatorii pot gestiona exponatele.');
        }
    }

    /**
     * @param array<string,mixed> $date
     * @return array{titlu:string,descriere:string,data:DataIstorica,epocaId:int,localitateId:?int,stare:StareExponat,etichete:list<string>}
     */
    private function valideaza(array $date, ?Exponat $existent, bool $partial): array
    {
        $v = new Validator($date);
        $are = static fn(string $camp): bool => !$partial || array_key_exists($camp, $date);

        $titlu = $are('titlu') ? $v->sir('titlu', 'Titlul', 3, 200) : $existent?->titlu;
        $descriere = $are('descriere') ? $v->sir('descriere', 'Descrierea', 10, 5000, true, true) : $existent?->descriere;

        $data = $existent?->data;
        if ($are('data')) {
            $text = $v->sir('data', 'Data', 1, 80);
            $data = null;
            if ($text !== null) {
                $data = $this->parser->parseaza($text);
                if ($data === null) {
                    $v->eroare('data', self::MESAJ_DATA);
                }
            }
        }

        $localitateId = $existent?->localitateId;
        if ($are('localitate_id')) {
            $localitateId = $v->intreg('localitate_id', 'Localitatea', 1);
            if ($localitateId !== null && $this->localitati->find($localitateId) === null) {
                $v->eroare('localitate_id', 'Localitatea aleasă nu există.');
            }
        }

        $etichete = $existent !== null ? $existent->etichete : [];
        if ($are('etichete')) {
            $etichete = $this->parseazaEtichete($date['etichete'] ?? [], $v);
        }

        $stare = $existent->stare ?? StareExponat::Draft;
        if ($are('stare')) {
            $text = $v->alegere('stare', 'Starea', ['draft', 'publicat'], false);
            $stare = $text !== null ? StareExponat::from($text) : ($existent->stare ?? StareExponat::Draft);
        }
        if ($stare === StareExponat::Publicat && $descriere !== null && mb_strlen($descriere) < self::DESCRIERE_MINIM_PUBLICARE) {
            $v->eroare('stare', 'Pentru publicare, descrierea trebuie să aibă cel puțin ' . self::DESCRIERE_MINIM_PUBLICARE . ' de caractere.');
        }

        $epocaId = $existent?->epocaId;
        if ($data !== null) {
            $cerut = $are('epoca_id') ? $v->intreg('epoca_id', 'Epoca', 1) : null;
            $epocaId = $this->hotarasteEpoca($v, $data, $cerut, $existent, $partial && !array_key_exists('epoca_id', $date));
        }

        $v->arunca();
        if ($titlu === null || $descriere === null || $data === null || $epocaId === null) {
            throw new ValidationException(['titlu' => 'Datele exponatului sunt incomplete.']);
        }

        return [
            'titlu' => $titlu,
            'descriere' => $descriere,
            'data' => $data,
            'epocaId' => $epocaId,
            'localitateId' => $localitateId,
            'stare' => $stare,
            'etichete' => $etichete,
        ];
    }

    /**
     * Epoca aleasă de utilizator trebuie să se suprapună cu data exponatului; dacă nu a ales
     * nimic, epoca se deduce automat din dată (interdisciplinar: încadrare cronologică).
     */
    private function hotarasteEpoca(Validator $v, DataIstorica $data, ?int $cerut, ?Exponat $existent, bool $pastreazaDacaPotrivita): ?int
    {
        $epoci = $this->epoci->toate();
        if ($cerut !== null) {
            $aleasa = array_find($epoci, static fn(Epoca $e): bool => $e->id === $cerut);
            if ($aleasa === null) {
                $v->eroare('epoca_id', 'Epoca aleasă nu există.');

                return null;
            }
            if (!EpocaClassifier::seSuprapune($aleasa, $data)) {
                $v->eroare('epoca_id', "Data „{$data->text}” nu se încadrează în epoca „{$aleasa->nume}”.");

                return null;
            }

            return $cerut;
        }
        if ($pastreazaDacaPotrivita && $existent !== null) {
            $curenta = array_find($epoci, static fn(Epoca $e): bool => $e->id === $existent->epocaId);
            if ($curenta !== null && EpocaClassifier::seSuprapune($curenta, $data)) {
                return $existent->epocaId;
            }
        }
        if (!EpocaClassifier::areEpoca($data, $epoci)) { // array_any: măcar o epocă trebuie să acopere data
            $v->eroare('data', 'Data nu se încadrează în nicio epocă definită. Cereți administratorului să adauge epoca potrivită.');

            return null;
        }
        $dedusa = EpocaClassifier::pentru($data, $epoci);
        if ($dedusa === null || $dedusa->id === null) {
            $v->eroare('data', 'Data nu se încadrează în nicio epocă definită. Cereți administratorului să adauge epoca potrivită.');

            return null;
        }

        return $dedusa->id;
    }

    /** @return list<string> */
    private function parseazaEtichete(mixed $brut, Validator $v): array
    {
        if (is_string($brut)) {
            $brut = preg_split('/[,;\n]+/', $brut) ?: [];
        }
        if (!is_array($brut)) {
            $v->eroare('etichete', 'Etichetele trebuie date ca listă.');

            return [];
        }
        if (!array_all($brut, static fn(mixed $eticheta): bool => is_string($eticheta))) { // array_all: toate elementele trebuie să fie text
            $v->eroare('etichete', 'Fiecare etichetă trebuie să fie text.');

            return [];
        }
        $curate = [];
        foreach ($brut as $eticheta) {
            $eticheta = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $eticheta)));
            if ($eticheta === '') {
                continue;
            }
            if (preg_match('/^[\p{L}\p{N}][\p{L}\p{N} \-]{0,39}$/u', $eticheta) !== 1) {
                $v->eroare('etichete', 'Etichetele pot conține litere, cifre, spații și cratime (maximum 40 de caractere).');

                return [];
            }
            $curate[$eticheta] = $eticheta;
        }
        if (count($curate) > 10) {
            $v->eroare('etichete', 'Un exponat poate avea cel mult 10 etichete.');
        }

        return array_values($curate);
    }
}
