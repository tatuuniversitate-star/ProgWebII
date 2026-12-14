<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\LocalitateRepository;
use App\Service\CatalogService;

final class AdminLocalitatiController extends Controller
{
    public function __construct(Context $ctx, private readonly LocalitateRepository $localitati, private readonly CatalogService $catalog)
    {
        parent::__construct($ctx);
    }

    public function index(Request $cerere, ?int $id = null): Response
    {
        $editata = $id !== null ? ($this->localitati->find($id) ?? throw new NotFoundException('Localitatea nu există.')) : null;

        return $this->randeaza($cerere, 'admin/localitati', [
            'titlu' => 'Localități',
            'localitati' => $this->localitati->toate(),
            'editata' => $editata,
        ]);
    }

    public function formularEditare(Request $cerere, int $id): Response
    {
        return $this->index($cerere, $id);
    }

    public function creeaza(Request $cerere): Response
    {
        try {
            $this->catalog->salveazaLocalitate($cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/admin/localitati', $e->errors, $cerere->post);
        }

        return $this->succes('/admin/localitati', 'Localitatea a fost adăugată.');
    }

    public function actualizeaza(Request $cerere, int $id): Response
    {
        try {
            $this->catalog->salveazaLocalitate($cerere->post, $id);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/admin/localitati/' . $id . '/editeaza', $e->errors, $cerere->post);
        }

        return $this->succes('/admin/localitati', 'Localitatea a fost actualizată.');
    }

    public function sterge(Request $cerere, int $id): Response
    {
        try {
            $this->catalog->stergeLocalitate($id);
        } catch (ConflictException $e) {
            return $this->esec('/admin/localitati', $e->getMessage());
        }

        return $this->succes('/admin/localitati', 'Localitatea a fost ștearsă.');
    }
}
