<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\ConflictException;
use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\EpocaRepository;
use App\Service\CatalogService;

final class AdminEpociController extends Controller
{
    public function __construct(Context $ctx, private readonly EpocaRepository $epoci, private readonly CatalogService $catalog)
    {
        parent::__construct($ctx);
    }

    public function index(Request $cerere, ?int $id = null): Response
    {
        $editata = $id !== null ? ($this->epoci->find($id) ?? throw new NotFoundException('Epoca nu există.')) : null;

        return $this->randeaza($cerere, 'admin/epoci', [
            'titlu' => 'Epoci istorice',
            'epoci' => $this->epoci->toate(),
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
            $this->catalog->salveazaEpoca($cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/admin/epoci', $e->errors, $cerere->post);
        }

        return $this->succes('/admin/epoci', 'Epoca a fost adăugată.');
    }

    public function actualizeaza(Request $cerere, int $id): Response
    {
        try {
            $this->catalog->salveazaEpoca($cerere->post, $id);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/admin/epoci/' . $id . '/editeaza', $e->errors, $cerere->post);
        }

        return $this->succes('/admin/epoci', 'Epoca a fost actualizată.');
    }

    public function sterge(Request $cerere, int $id): Response
    {
        try {
            $this->catalog->stergeEpoca($id);
        } catch (ConflictException $e) {
            return $this->esec('/admin/epoci', $e->getMessage());
        }

        return $this->succes('/admin/epoci', 'Epoca a fost ștearsă.');
    }
}
