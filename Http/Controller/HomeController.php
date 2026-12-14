<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\CriteriiCautare;
use App\Domain\Sortare;
use App\Domain\StareExponat;
use App\Http\Request;
use App\Http\Response;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;

final class HomeController extends Controller
{
    public function __construct(Context $ctx, private readonly ExponatRepository $exponate, private readonly EpocaRepository $epoci)
    {
        parent::__construct($ctx);
    }

    public function index(Request $cerere): Response
    {
        return $this->randeaza($cerere, 'home', [
            'titlu' => 'Acasă',
            'recente' => $this->exponate->cauta(new CriteriiCautare(sortare: Sortare::Recente), 1, 6)->elemente,
            'epoci' => $this->epoci->toate(),
            'numarare' => $this->exponate->numaraPeEpoca(),
            'total' => $this->exponate->numara(StareExponat::Publicat),
            'etichete' => $this->exponate->etichetePopulare(14),
        ]);
    }
}
