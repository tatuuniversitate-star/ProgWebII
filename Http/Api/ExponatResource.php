<?php

declare(strict_types=1);

namespace App\Http\Api;

use App\Domain\Comentariu;
use App\Domain\ExponatVedere;
use App\Domain\Imagine;
use App\Istorie\Cronologie;

/** Reprezentările JSON ale resurselor API. */
final class ExponatResource
{
    /** @return array<string,mixed> */
    public static function rezumat(ExponatVedere $v): array
    {
        $e = $v->exponat;

        return [
            'id' => $e->id,
            'titlu' => $e->titlu,
            'descriere' => $e->descriere,
            'data' => [
                'text' => $e->data->text,
                'an_start' => $e->data->start,
                'an_sfarsit' => $e->data->sfarsit,
                'interval' => Cronologie::formateazaInterval($e->data->start, $e->data->sfarsit),
                'precizie' => $e->data->precizie->value,
                'aproximativ' => $e->data->circa,
            ],
            'epoca' => ['id' => $e->epocaId, 'nume' => $v->epocaNume],
            'localitate' => $e->localitateId !== null ? ['id' => $e->localitateId, 'nume' => $v->localitateNume] : null,
            'etichete' => $e->etichete,
            'stare' => $e->stare->value,
            'curator' => $v->curatorNume,
            'imagine_principala' => $v->imagineId !== null ? '/imagini/' . $v->imagineId : null,
            'vizualizari' => $e->vizualizari,
            'creat_la' => $e->creatLa->format('c'),
            'actualizat_la' => $e->actualizatLa->format('c'),
            'url' => '/exponate/' . $e->id,
        ];
    }

    /**
     * @param list<Imagine> $imagini
     * @return array<string,mixed>
     */
    public static function detaliu(ExponatVedere $v, array $imagini): array
    {
        return self::rezumat($v) + [
            'imagini' => array_map(static fn(Imagine $i): array => [
                'id' => $i->id,
                'url' => '/imagini/' . $i->id,
                'text_alternativ' => $i->textAlternativ,
                'principala' => $i->principala,
                'latime' => $i->latime,
                'inaltime' => $i->inaltime,
                'mime' => $i->mime,
            ], $imagini),
            'dublin_core' => '/api/v1/exponate/' . $v->exponat->id . '/dublin-core',
        ];
    }

    /** @return array<string,mixed> */
    public static function comentariu(Comentariu $c): array
    {
        return [
            'id' => $c->id,
            'exponat_id' => $c->exponatId,
            'autor' => $c->autorNume,
            'text' => $c->text,
            'creat_la' => $c->creatLa->format('c'),
        ];
    }
}
