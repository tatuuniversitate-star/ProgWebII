<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Domain\CriteriiCautare;
use App\Domain\Epoca;
use App\Domain\Localitate;
use App\Http\Request;
use App\Http\Response;
use App\Istorie\Cronologie;
use App\Istorie\DateParser;
use App\Istorie\EpocaClassifier;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\LocalitateRepository;
use App\Service\TimelineService;

/** Resurse de referință și date pentru paginile dinamice: epoci, localități, cronologie, sugestii, interpretarea datelor. */
final class ReferinteApiController
{
    public function __construct(
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
        private readonly ExponatRepository $exponate,
        private readonly TimelineService $cronologie,
        private readonly DateParser $parser,
    ) {}

    public function epoci(Request $cerere): Response
    {
        $numarare = $this->exponate->numaraPeEpoca();

        return Response::json(['date' => array_map(static fn(Epoca $e): array => [
            'id' => $e->id,
            'nume' => $e->nume,
            'slug' => $e->slug,
            'an_start' => $e->anStart,
            'an_sfarsit' => $e->anSfarsit,
            'descriere' => $e->descriere,
            'exponate_publicate' => $numarare[(int) $e->id] ?? 0,
        ], $this->epoci->toate())]);
    }

    public function localitati(Request $cerere): Response
    {
        return Response::json(['date' => array_map(static fn(Localitate $l): array => [
            'id' => $l->id,
            'nume' => $l->nume,
            'regiune' => $l->regiune,
            'tara' => $l->tara,
            'latitudine' => $l->latitudine,
            'longitudine' => $l->longitudine,
        ], $this->localitati->toate())]);
    }

    /** GET /api/v1/cronologie?epoca=&localitate=&de_la=&pana_la=&q=&ordine=asc|desc */
    public function cronologie(Request $cerere): Response
    {
        $criterii = CriteriiCautare::dinCerere($cerere->query);

        return Response::json($this->cronologie->construieste($criterii, ($cerere->query['ordine'] ?? '') === 'desc'));
    }

    /** GET /api/v1/cautare/sugestii?q=… — sugestii de titluri pentru căutarea „live”. */
    public function sugestii(Request $cerere): Response
    {
        $q = is_string($cerere->query['q'] ?? null) ? trim($cerere->query['q']) : '';
        if (mb_strlen($q) < 2) {
            return Response::json(['sugestii' => []]);
        }

        return Response::json(['sugestii' => $this->exponate->sugestii(mb_substr($q, 0, 100))]);
    }

    /** GET /api/v1/cronologie/interpretare?data=sec. XV — cum este înțeleasă o dată scrisă liber. */
    public function interpreteazaData(Request $cerere): Response
    {
        $text = is_string($cerere->query['data'] ?? null) ? $cerere->query['data'] : '';
        $data = $this->parser->parseaza($text);
        if ($data === null) {
            return Response::json(['valida' => false]);
        }
        $epoca = EpocaClassifier::pentru($data, $this->epoci->toate());

        return Response::json([
            'valida' => true,
            'an_start' => $data->start,
            'an_sfarsit' => $data->sfarsit,
            'interval' => Cronologie::formateazaInterval($data->start, $data->sfarsit),
            'precizie' => $data->precizie->eticheta(),
            'aproximativ' => $data->circa,
            'epoca' => $epoca?->nume,
        ]);
    }
}
