<?php

declare(strict_types=1);

namespace App\Service;

use App\Domain\CriteriiCautare;
use App\Domain\ExponatVedere;
use App\Istorie\Cronologie;
use App\Repository\EpocaRepository;
use App\Repository\ExponatRepository;

/** Construiește datele cronologiei interactive: exponate ordonate cronologic și grupate pe secole. */
final class TimelineService
{
    public function __construct(
        private readonly ExponatRepository $exponate,
        private readonly EpocaRepository $epoci,
    ) {}

    /**
     * @return array{total:int,limite:array{min:?int,max:?int},epoci:list<array<string,mixed>>,grupuri:list<array<string,mixed>>}
     */
    public function construieste(CriteriiCautare $criterii, bool $descrescator = false): array
    {
        $vederi = $this->exponate->cronologie($criterii);
        $sortate = Cronologie::sorteaza($vederi, static fn(ExponatVedere $v) => $v->exponat->data, !$descrescator);
        $grupate = Cronologie::grupeazaPeSecole($sortate, static fn(ExponatVedere $v) => $v->exponat->data);

        $grupuri = [];
        foreach ($grupate as $eticheta => $elemente) {
            $grupuri[] = [
                'eticheta' => $eticheta,
                'exponate' => array_map(self::element(...), $elemente),
            ];
        }

        $ani = array_map(static fn(ExponatVedere $v): int => $v->exponat->data->mijloc, $sortate);
        $epoci = array_map(static fn($e): array => [
            'id' => $e->id,
            'nume' => $e->nume,
            'slug' => $e->slug,
            'an_start' => $e->anStart,
            'an_sfarsit' => $e->anSfarsit,
        ], $this->epoci->toate());

        return [
            'total' => count($sortate),
            'limite' => ['min' => $ani === [] ? null : min($ani), 'max' => $ani === [] ? null : max($ani)],
            'epoci' => $epoci,
            'grupuri' => $grupuri,
        ];
    }

    /** @return array<string,mixed> */
    private static function element(ExponatVedere $v): array
    {
        $e = $v->exponat;

        return [
            'id' => $e->id,
            'titlu' => $e->titlu,
            'data_text' => $e->data->text,
            'interval' => Cronologie::formateazaInterval($e->data->start, $e->data->sfarsit),
            'an_start' => $e->data->start,
            'an_sfarsit' => $e->data->sfarsit,
            'aproximativ' => $e->data->circa || $e->data->durata() > 1,
            'epoca' => $v->epocaNume,
            'localitate' => $v->localitateNume,
            'imagine' => $v->imagineId !== null ? '/imagini/' . $v->imagineId : null,
            'url' => '/exponate/' . $e->id,
        ];
    }
}
