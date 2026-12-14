<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\CriteriiCautare;
use App\Domain\Sortare;
use App\Exception\NotFoundException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ComentariuRepository;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Repository\LocalitateRepository;
use App\Repository\MetadataRepository;
use App\Service\DublinCoreService;
use App\Service\ExponatPolicy;

final class ExponatController extends Controller
{
    public function __construct(
        Context $ctx,
        private readonly ExponatRepository $exponate,
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
        private readonly ImagineRepository $imagini,
        private readonly MetadataRepository $metadate,
        private readonly ComentariuRepository $comentarii,
        private readonly DublinCoreService $dublinCore,
    ) {
        parent::__construct($ctx);
    }

    public function index(Request $cerere): Response
    {
        $criterii = CriteriiCautare::dinCerere($cerere->query);
        $pagina = filter_var($cerere->query['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;
        $rezultat = $this->exponate->cauta($criterii, $pagina, 12);

        return $this->randeaza($cerere, 'exponate/index', [
            'titlu' => 'Colecția',
            'criterii' => $criterii,
            'rezultat' => $rezultat,
            'epoci' => $this->epoci->toate(),
            'localitati' => $this->localitati->toate(),
            'sortari' => Sortare::cases(),
            'parametri' => array_filter(
                [
                    'q' => $criterii->q,
                    'epoca' => $criterii->epocaId,
                    'localitate' => $criterii->localitateId,
                    'de_la' => $criterii->deLa,
                    'pana_la' => $criterii->panaLa,
                    'eticheta' => $criterii->eticheta,
                    'sortare' => $criterii->sortare === Sortare::Cronologic ? null : $criterii->sortare->value,
                ],
                static fn(mixed $v): bool => $v !== null,
            ),
        ]);
    }

    public function show(Request $cerere, int $id): Response
    {
        $vedere = $this->exponate->findVedere($id);
        // O ciornă străină se comportă ca un exponat inexistent (nu dezvăluim că există).
        if ($vedere === null || !ExponatPolicy::poateVedea($cerere->utilizator, $vedere->exponat)) {
            throw new NotFoundException('Exponatul căutat nu există sau nu este publicat.');
        }
        if ($vedere->exponat->estePublicat) {
            $this->exponate->incrementeazaVizualizari($id);
        }
        $metadate = $this->metadate->dinExponat($id);
        $imagini = $this->imagini->dinExponat($id);
        $mime = array_values(array_unique(array_map(static fn($i): string => $i->mime, $imagini)));

        return $this->randeaza($cerere, 'exponate/show', [
            'titlu' => $vedere->exponat->titlu,
            'vedere' => $vedere,
            'imagini' => $imagini,
            'dublinCore' => $this->dublinCore->elemente($vedere, $metadate, $mime),
            'comentarii' => $this->comentarii->dinExponat($id),
            'poateEdita' => ExponatPolicy::poateEdita($cerere->utilizator, $vedere->exponat),
        ]);
    }
}
