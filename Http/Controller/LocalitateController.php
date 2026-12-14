<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\CriteriiCautare;
use App\Exception\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ExponatRepository;
use App\Repository\LocalitateRepository;
use App\Service\WikipediaService;

final class LocalitateController extends Controller
{
    public function __construct(
        Context $ctx,
        private readonly LocalitateRepository $localitati,
        private readonly ExponatRepository $exponate,
        private readonly WikipediaService $wikipedia,
    ) {
        parent::__construct($ctx);
    }

    public function show(Request $cerere, int $id): Response
    {
        $localitate = $this->localitati->find($id) ?? throw new NotFoundException('Localitatea nu există.');
        $rezultat = $this->exponate->cauta(new CriteriiCautare(localitateId: $id), 1, 24);

        return $this->randeaza($cerere, 'localitati/show', [
            'titlu' => $localitate->nume,
            'localitate' => $localitate,
            'rezultat' => $rezultat,
            'wikipedia' => $this->wikipedia->rezumat($localitate->titluWikipedia ?? $localitate->nume),
        ]);
    }
}
