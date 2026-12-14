<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Validator;
use App\Domain\ElementDublinCore;
use App\Domain\Metadata;
use App\Exception\NotFoundException;
use App\Exception\UploadException;
use App\Exception\ValidationException;
use App\Http\Request;
use App\Http\Response;
use App\Repository\ImagineRepository;
use App\Repository\MetadataRepository;
use App\Service\DublinCoreService;
use App\Service\ExponatService;
use App\Service\UploadService;

/** Imaginile și metadatele Dublin Core ale unui exponat; fiecare acțiune verifică proprietarul exponatului. */
final class CuratorMediaController extends Controller
{
    private const int MAX_METADATE = 60;

    public function __construct(
        Context $ctx,
        private readonly ExponatService $exponate,
        private readonly UploadService $upload,
        private readonly ImagineRepository $imagini,
        private readonly MetadataRepository $metadate,
        private readonly DublinCoreService $dublinCore,
    ) {
        parent::__construct($ctx);
    }

    public function incarcaImagine(Request $cerere, int $id): Response
    {
        $actor = $cerere->utilizator ?? throw new \LogicException();
        $this->exponate->pentruEditare($actor, $id);
        $destinatie = '/curator/exponate/' . $id . '/editeaza#imagini';
        $fisier = $cerere->fisiere['imagine'] ?? [];
        try {
            $this->upload->salveaza(
                $id,
                is_array($fisier) ? $fisier : [],
                is_string($cerere->post['text_alternativ'] ?? null) ? $cerere->post['text_alternativ'] : null,
                !empty($cerere->post['principala']),
            );
        } catch (UploadException $e) {
            return $this->esec($destinatie, $e->getMessage());
        }

        return $this->succes($destinatie, 'Imaginea a fost încărcată.');
    }

    public function stergeImagine(Request $cerere, int $id): Response
    {
        $imagine = $this->imagini->find($id) ?? throw new NotFoundException('Imaginea nu există.');
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $imagine->exponatId);

        $this->imagini->delete($id);
        $this->upload->stergeFisier($imagine->fisier);
        if ($imagine->principala) {
            $ramase = $this->imagini->dinExponat($imagine->exponatId);
            if ($ramase !== [] && $ramase[0]->id !== null) {
                $this->imagini->seteazaPrincipala($imagine->exponatId, $ramase[0]->id);
            }
        }

        return $this->succes('/curator/exponate/' . $imagine->exponatId . '/editeaza#imagini', 'Imaginea a fost ștearsă.');
    }

    public function seteazaPrincipala(Request $cerere, int $id): Response
    {
        $imagine = $this->imagini->find($id) ?? throw new NotFoundException('Imaginea nu există.');
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $imagine->exponatId);
        $this->imagini->seteazaPrincipala($imagine->exponatId, $id);

        return $this->succes('/curator/exponate/' . $imagine->exponatId . '/editeaza#imagini', 'Imaginea principală a fost schimbată.');
    }

    public function adaugaMetadata(Request $cerere, int $id): Response
    {
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $id);
        $destinatie = '/curator/exponate/' . $id . '/editeaza#metadate';

        try {
            [$element, $valoare, $limba] = $this->valideazaMetadata($cerere->post, count($this->metadate->dinExponat($id)) >= self::MAX_METADATE);
        } catch (ValidationException $e) {
            return $this->inapoiCuErori($destinatie, $e->errors, $cerere->post);
        }

        $this->metadate->save(new Metadata($id, $element, $valoare, $limba));

        return $this->succes($destinatie, 'Metadata a fost adăugată.');
    }

    public function actualizeazaMetadata(Request $cerere, int $id): Response
    {
        $metadata = $this->metadate->find($id) ?? throw new NotFoundException('Metadata nu există.');
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $metadata->exponatId);
        $destinatie = '/curator/exponate/' . $metadata->exponatId . '/editeaza#metadate';
        try {
            [$element, $valoare, $limba] = $this->valideazaMetadata($cerere->post, false);
        } catch (ValidationException $e) {
            return $this->esec($destinatie, implode(' ', $e->errors));
        }
        $this->metadate->update(new Metadata($metadata->exponatId, $element, $valoare, $limba, $id));

        return $this->succes($destinatie, 'Metadata a fost actualizată.');
    }

    public function actualizeazaImagine(Request $cerere, int $id): Response
    {
        $imagine = $this->imagini->find($id) ?? throw new NotFoundException('Imaginea nu există.');
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $imagine->exponatId);
        $destinatie = '/curator/exponate/' . $imagine->exponatId . '/editeaza#imagini';

        $v = new Validator($cerere->post);
        $text = $v->sir('text_alternativ', 'Textul alternativ', 0, 255, false);
        try {
            $v->arunca();
        } catch (ValidationException $e) {
            return $this->esec($destinatie, implode(' ', $e->errors));
        }
        $this->imagini->actualizeazaTextAlternativ($id, (string) $text);

        return $this->succes($destinatie, 'Textul alternativ a fost actualizat.');
    }

    /**
     * @param array<string,mixed> $date
     * @return array{0:ElementDublinCore,1:string,2:?string}
     * @throws ValidationException
     */
    private function valideazaMetadata(array $date, bool $limitaAtinsa): array
    {
        $v = new Validator($date);
        $nume = $v->alegere('element', 'Elementul', array_map(static fn(ElementDublinCore $e): string => $e->value, ElementDublinCore::cases()));
        $valoare = $v->sir('valoare', 'Valoarea', 1, 1000, true, true);
        $limba = $v->sir('limba', 'Limba', 0, 12, false);
        $element = $nume !== null ? ElementDublinCore::from($nume) : null;
        if ($element !== null && $valoare !== null && ($eroare = $this->dublinCore->valideaza($element, $valoare, $limba)) !== null) {
            $v->eroare('valoare', $eroare);
        }
        if ($limitaAtinsa) {
            $v->eroare('valoare', 'Un exponat poate avea cel mult ' . self::MAX_METADATE . ' de valori de metadate.');
        }
        $v->arunca();

        return [$element ?? throw new \LogicException(), (string) $valoare, $limba];
    }

    public function stergeMetadata(Request $cerere, int $id): Response
    {
        $metadata = $this->metadate->find($id) ?? throw new NotFoundException('Metadata nu există.');
        $this->exponate->pentruEditare($cerere->utilizator ?? throw new \LogicException(), $metadata->exponatId);
        $this->metadate->delete($id);

        return $this->succes('/curator/exponate/' . $metadata->exponatId . '/editeaza#metadate', 'Metadata a fost ștearsă.');
    }
}
