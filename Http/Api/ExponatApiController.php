<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Domain\CriteriiCautare;
use App\Exception\NotFoundException;
use App\Exception\UnauthorizedException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ComentariuRepository;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Service\ComentariuService;
use App\Service\DublinCoreService;
use App\Service\ExponatPolicy;
use App\Service\ExponatService;

final class ExponatApiController
{
    public function __construct(
        private readonly ExponatRepository $exponate,
        private readonly ExponatService $serviciu,
        private readonly ImagineRepository $imagini,
        private readonly ComentariuRepository $comentarii,
        private readonly ComentariuService $serviciuComentarii,
        private readonly DublinCoreService $dublinCore,
    ) {}

    /** GET /api/v1/exponate?q=&epoca=&localitate=&de_la=&pana_la=&eticheta=&sortare=&pagina=&pe_pagina= */
    public function lista(Request $cerere): Response
    {
        $criterii = CriteriiCautare::dinCerere($cerere->query);
        $pagina = filter_var($cerere->query['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
        $perPagina = filter_var($cerere->query['pe_pagina'] ?? 20, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 50]]) ?: 20;
        $rezultat = $this->exponate->cauta($criterii, $pagina, $perPagina);

        return Response::json([
            'date' => array_map(ExponatResource::rezumat(...), $rezultat->elemente),
            'meta' => [
                'pagina' => $rezultat->pagina,
                'pe_pagina' => $rezultat->perPagina,
                'total' => $rezultat->total,
                'total_pagini' => $rezultat->totalPagini(),
            ],
        ]);
    }

    public function unul(Request $cerere, int $id): Response
    {
        $vedere = $this->exponate->findVedere($id);
        if ($vedere === null || !ExponatPolicy::poateVedea($cerere->utilizator, $vedere->exponat)) {
            throw new NotFoundException('Exponatul nu există.');
        }

        return Response::json(['date' => ExponatResource::detaliu($vedere, $this->imagini->dinExponat($id))]);
    }

    public function creeaza(Request $cerere): Response
    {
        $exponat = $this->serviciu->creeaza($cerere->utilizator ?? throw new UnauthorizedException(), $cerere->json());
        $vedere = $this->exponate->findVedere((int) $exponat->id) ?? throw new NotFoundException();

        return Response::json(
            ['date' => ExponatResource::detaliu($vedere, [])],
            201,
            ['Location' => '/api/v1/exponate/' . $exponat->id],
        );
    }

    /** PATCH: actualizare parțială (doar câmpurile trimise se schimbă). */
    public function actualizeaza(Request $cerere, int $id): Response
    {
        $this->serviciu->actualizeaza($cerere->utilizator ?? throw new UnauthorizedException(), $id, $cerere->json(), true);
        $vedere = $this->exponate->findVedere($id) ?? throw new NotFoundException();

        return Response::json(['date' => ExponatResource::detaliu($vedere, $this->imagini->dinExponat($id))]);
    }

    public function sterge(Request $cerere, int $id): Response
    {
        $this->serviciu->sterge($cerere->utilizator ?? throw new UnauthorizedException(), $id);

        return Response::noContent();
    }

    public function dublinCore(Request $cerere, int $id): Response
    {
        $vedere = $this->exponate->findVedere($id);
        if ($vedere === null || !ExponatPolicy::poateVedea($cerere->utilizator, $vedere->exponat)) {
            throw new NotFoundException('Exponatul nu există.');
        }

        return Response::json($this->dublinCore->inregistrareExponat($vedere));
    }

    public function comentarii(Request $cerere, int $id): Response
    {
        $exponat = $this->exponate->find($id);
        if ($exponat === null || !ExponatPolicy::poateVedea($cerere->utilizator, $exponat)) {
            throw new NotFoundException('Exponatul nu există.');
        }

        return Response::json(['date' => array_map(ExponatResource::comentariu(...), $this->comentarii->dinExponat($id))]);
    }

    public function adaugaComentariu(Request $cerere, int $id): Response
    {
        $comentariu = $this->serviciuComentarii->adauga($cerere->utilizator ?? throw new UnauthorizedException(), $id, $cerere->json());

        return Response::json(['date' => ExponatResource::comentariu($comentariu)], 201);
    }
}
