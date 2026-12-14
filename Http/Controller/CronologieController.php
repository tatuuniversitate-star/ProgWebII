<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\CriteriiCautare;
use App\Http\Request;
use App\Http\Response;
use App\Repository\LocalitateRepository;
use App\Service\TimelineService;

final class CronologieController extends Controller
{
    public function __construct(Context $ctx, private readonly TimelineService $cronologie, private readonly LocalitateRepository $localitati)
    {
        parent::__construct($ctx);
    }

    /** Pagina se randează complet pe server; JavaScript o actualizează apoi prin fetch (/api/v1/cronologie). */
    public function index(Request $cerere): Response
    {
        $criterii = CriteriiCautare::dinCerere($cerere->query);
        $descrescator = ($cerere->query['ordine'] ?? '') === 'desc';

        return $this->randeaza($cerere, 'cronologie', [
            'titlu' => 'Cronologie interactivă',
            'scripturi' => ['timeline.js'],
            'criterii' => $criterii,
            'descrescator' => $descrescator,
            'date' => $this->cronologie->construieste($criterii, $descrescator),
            'localitati' => $this->localitati->toate(),
        ]);
    }
}
