<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Exception\NotFoundException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ComentariuRepository;
use App\Service\ComentariuService;

final class ComentariuController extends Controller
{
    public function __construct(Context $ctx, private readonly ComentariuService $comentarii, private readonly ComentariuRepository $repo)
    {
        parent::__construct($ctx);
    }

    public function adauga(Request $cerere, int $id): Response
    {
        $destinatie = '/exponate/' . $id . '#comentarii';
        try {
            $this->comentarii->adauga($cerere->utilizator ?? throw new NotFoundException(), $id, $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori($destinatie, $e->errors, $cerere->post);
        }

        return $this->succes($destinatie, 'Comentariul a fost publicat.');
    }

    public function modifica(Request $cerere, int $id): Response
    {
        $comentariu = $this->repo->find($id) ?? throw new NotFoundException('Comentariul nu există.');
        $destinatie = '/exponate/' . $comentariu->exponatId . '#comentarii';
        try {
            $this->comentarii->modifica($cerere->utilizator ?? throw new NotFoundException(), $id, $cerere->post);
        } catch (ValidationException $e) {
            return $this->esec($destinatie, implode(' ', $e->errors));
        }

        return $this->succes($destinatie, 'Comentariul a fost actualizat.');
    }

    public function sterge(Request $cerere, int $id): Response
    {
        $comentariu = $this->repo->find($id) ?? throw new NotFoundException('Comentariul nu există.');
        $this->comentarii->sterge($cerere->utilizator ?? throw new NotFoundException(), $id);

        return $this->succes('/exponate/' . $comentariu->exponatId . '#comentarii', 'Comentariul a fost șters.');
    }
}
