<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Domain\CriteriiCautare;
use App\Domain\ElementDublinCore;
use App\Domain\Sortare;
use App\Domain\StareExponat;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;
use App\Repository\ImagineRepository;
use App\Repository\LocalitateRepository;
use App\Repository\MetadataRepository;
use App\Service\ExponatService;

/** Panoul curatorului: CRUD pe exponate. Curatorii văd doar exponatele lor, administratorii pe toate. */
final class CuratorExponatController extends Controller
{
    public function __construct(
        Context $ctx,
        private readonly ExponatService $serviciu,
        private readonly ExponatRepository $exponate,
        private readonly EpocaRepository $epoci,
        private readonly LocalitateRepository $localitati,
        private readonly ImagineRepository $imagini,
        private readonly MetadataRepository $metadate,
    ) {
        parent::__construct($ctx);
    }

    public function index(Request $cerere): Response
    {
        $actor = $cerere->utilizator;
        $curatorId = $actor !== null && !$actor->esteAdmin() ? $actor->id : null;
        $stare = StareExponat::tryFrom((string) ($cerere->query['stare'] ?? ''));
        $criterii = new CriteriiCautare(
            q: is_string($cerere->query['q'] ?? null) && trim($cerere->query['q']) !== '' ? mb_substr(trim($cerere->query['q']), 0, 100) : null,
            stare: $stare,
            curatorId: $curatorId,
            sortare: Sortare::Recente,
        );
        $pagina = filter_var($cerere->query['pagina'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]) ?: 1;

        return $this->randeaza($cerere, 'curator/index', [
            'titlu' => 'Panoul curatorului',
            'rezultat' => $this->exponate->cauta($criterii, $pagina, 15),
            'stareFiltru' => $stare,
            'q' => $criterii->q,
            'totalPublicate' => $this->exponate->numara(StareExponat::Publicat, $curatorId),
            'totalCiorne' => $this->exponate->numara(StareExponat::Draft, $curatorId),
            'esteAdmin' => $actor?->esteAdmin() ?? false,
        ]);
    }

    public function formularNou(Request $cerere): Response
    {
        return $this->randeaza($cerere, 'curator/form', [
            'titlu' => 'Exponat nou',
            'scripturi' => ['form.js'],
            'exponat' => null,
            'epoci' => $this->epoci->toate(),
            'localitati' => $this->localitati->toate(),
            'imagini' => [],
            'metadate' => [],
            'elemente' => ElementDublinCore::cases(),
        ]);
    }

    public function creeaza(Request $cerere): Response
    {
        try {
            $exponat = $this->serviciu->creeaza($cerere->utilizator ?? throw new \LogicException(), $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/curator/exponate/nou', $e->errors, $cerere->post);
        }

        return $this->succes('/curator/exponate/' . $exponat->id . '/editeaza', 'Exponatul a fost creat. Puteți adăuga acum imagini și metadate Dublin Core.');
    }

    public function formularEditare(Request $cerere, int $id): Response
    {
        $exponat = $this->serviciu->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $id);

        return $this->randeaza($cerere, 'curator/form', [
            'titlu' => 'Modificare: ' . $exponat->titlu,
            'scripturi' => ['form.js'],
            'exponat' => $exponat,
            'epoci' => $this->epoci->toate(),
            'localitati' => $this->localitati->toate(),
            'imagini' => $this->imagini->dinExponat($id),
            'metadate' => $this->metadate->dinExponat($id),
            'elemente' => ElementDublinCore::cases(),
        ]);
    }

    public function actualizeaza(Request $cerere, int $id): Response
    {
        try {
            $this->serviciu->actualizeaza($cerere->utilizator ?? throw new \LogicException(), $id, $cerere->post);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori('/curator/exponate/' . $id . '/editeaza', $e->errors, $cerere->post);
        }

        return $this->succes('/curator/exponate/' . $id . '/editeaza', 'Modificările au fost salvate.');
    }

    public function sterge(Request $cerere, int $id): Response
    {
        $this->serviciu->sterge($cerere->utilizator ?? throw new \LogicException(), $id);

        return $this->succes('/curator', 'Exponatul a fost șters.');
    }

    public function schimbaStarea(Request $cerere, int $id): Response
    {
        $stare = StareExponat::tryFrom((string) ($cerere->post['stare'] ?? ''));
        if ($stare === null) {
            return $this->esec('/curator/exponate/' . $id . '/editeaza', 'Starea cerută nu este validă.');
        }
        try {
            $this->serviciu->schimbaStare($cerere->utilizator ?? throw new \LogicException(), $id, $stare);
        } catch (ValidationException $e) {
            return $this->esec('/curator/exponate/' . $id . '/editeaza', implode(' ', $e->errors));
        }

        return $this->succes('/curator/exponate/' . $id . '/editeaza', $stare === StareExponat::Publicat ? 'Exponatul este acum publicat.' : 'Exponatul a fost retras (ciornă).');
    }
}
