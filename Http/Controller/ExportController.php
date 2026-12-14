<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ExponatRepository;
use App\Service\DublinCoreService;
use App\Service\ExponatPolicy;
use App\Service\ImportExportService;

final class ExportController extends Controller
{
    public function __construct(
        Context $ctx,
        private readonly ImportExportService $importExport,
        private readonly DublinCoreService $dublinCore,
        private readonly ExponatRepository $exponate,
    ) {
        parent::__construct($ctx);
    }

    /** Arhiva publică: toate exponatele publicate, în format Dublin Core JSON. */
    public function json(Request $cerere): Response
    {
        return new Response(200, $this->importExport->exportaJson(null, true), [
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="muzeu-dublin-core.json"',
        ]);
    }

    public function dublinCore(Request $cerere, int $id): Response
    {
        $vedere = $this->exponate->findVedere($id);
        if ($vedere === null || !ExponatPolicy::poateVedea($cerere->utilizator, $vedere->exponat)) {
            throw new NotFoundException('Exponatul nu există.');
        }

        return Response::json(
            $this->dublinCore->inregistrareExponat($vedere),
            200,
            ['Content-Disposition' => 'inline; filename="exponat-' . $id . '-dublin-core.json"'],
        );
    }

    public function csv(Request $cerere): Response
    {
        $continut = $this->importExport->exportaCsv($cerere->utilizator ?? throw new NotFoundException());

        return new Response(200, $continut, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="exponate.csv"',
        ]);
    }
}
