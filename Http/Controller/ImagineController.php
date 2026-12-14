<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Service\ExponatPolicy;
use App\Service\UploadService;

/** Servește imaginile din storage/ (în afara webroot), după verificarea dreptului de acces la exponat. */
final class ImagineController extends Controller
{
    public function __construct(
        Context $ctx,
        private readonly ImagineRepository $imagini,
        private readonly ExponatRepository $exponate,
        private readonly UploadService $upload,
    ) {
        parent::__construct($ctx);
    }

    public function show(Request $cerere, int $id): Response
    {
        $imagine = $this->imagini->find($id) ?? throw new NotFoundException('Imaginea nu există.');
        $exponat = $this->exponate->find($imagine->exponatId);
        if ($exponat === null || !ExponatPolicy::poateVedea($cerere->utilizator, $exponat)) {
            throw new NotFoundException('Imaginea nu există.');
        }
        $cale = $this->upload->cale($imagine->fisier) ?? throw new NotFoundException('Fișierul imaginii lipsește.');

        $etag = '"' . $imagine->fisier . '"';
        $antete = [
            'ETag' => $etag,
            'Cache-Control' => $exponat->estePublicat ? 'public, max-age=86400' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];
        if (($cerere->antet('If-None-Match') ?? '') === $etag) {
            return new Response(304, '', $antete);
        }

        return new Response(200, '', $antete + [
            'Content-Type' => $imagine->mime,
            'Content-Length' => (string) filesize($cale),
            'Content-Disposition' => 'inline',
        ], $cale);
    }
}
