<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\ImportException;
use App\Http\Request;
use App\Http\Response;
use App\Service\ImportExportService;

final class ImportController extends Controller
{
    public function __construct(Context $ctx, private readonly ImportExportService $importExport)
    {
        parent::__construct($ctx);
    }

    public function formular(Request $cerere): Response
    {
        return $this->randeaza($cerere, 'curator/import', [
            'titlu' => 'Import din JSON',
            'raport' => $this->ctx->sesiune->pullFlash('raport_import'),
            'maxInregistrari' => ImportExportService::MAX_INREGISTRARI,
        ]);
    }

    public function importa(Request $cerere): Response
    {
        $fisier = $cerere->fisiere['fisier'] ?? null;
        if (!is_array($fisier) || ($fisier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($fisier['tmp_name'] ?? null)) {
            return $this->esec('/curator/import', 'Alegeți un fișier JSON de importat.');
        }
        $tmp = $fisier['tmp_name'];
        if (!is_uploaded_file($tmp) || (int) filesize($tmp) > ImportExportService::MAX_BYTES) {
            return $this->esec('/curator/import', 'Fișierul lipsește sau depășește 2 MB.');
        }

        try {
            $raport = $this->importExport->importaJson($cerere->utilizator ?? throw new \LogicException(), (string) file_get_contents($tmp));
        } catch (ImportException $e) {
            $this->ctx->sesiune->flash('raport_import', ['erori' => array_slice($e->errors, 0, 30), 'sarite' => []]);

            return $this->esec('/curator/import', $e->getMessage());
        }
        $this->ctx->sesiune->flash('raport_import', ['erori' => [], 'sarite' => $raport->sarite]);

        return $this->succes('/curator', 'Au fost importate ' . $raport->create() . ' exponate, create ca ciorne. Verificați-le și publicați-le.');
    }
}
