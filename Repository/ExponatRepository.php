<?php

declare(strict_types=1);

namespace App\Repository;

use App\Domain\CriteriiCautare;
use App\Domain\Exponat;
use App\Domain\ExponatVedere;
use App\Domain\Pagina;
use App\Domain\StareExponat;

interface ExponatRepository
{
    public function find(int $id): ?Exponat;

    public function findVedere(int $id): ?ExponatVedere;

    /** INSERT sau UPDATE, împreună cu etichetele, într-o singură tranzacție. */
    public function save(Exponat $exponat): Exponat;

    public function delete(int $id): void;

    /** @return Pagina<ExponatVedere> */
    public function cauta(CriteriiCautare $criterii, int $pagina, int $perPagina): Pagina;

    /** @return list<ExponatVedere> */
    public function cronologie(CriteriiCautare $criterii, int $limita = 300): array;

    /** @return list<ExponatVedere> */
    public function pentruExport(?int $curatorId, bool $doarPublicate, int $limita = 5000): array;

    public function incrementeazaVizualizari(int $id): void;

    public function numara(?StareExponat $stare = null, ?int $curatorId = null): int;

    /** @return list<array{id:int,titlu:string,data_text:string}> */
    public function sugestii(string $text, int $limita = 8): array;

    /** @return list<array{nume:string,total:int}> */
    public function etichetePopulare(int $limita = 20): array;

    /** @return array<int,int> epoca_id => număr de exponate publicate */
    public function numaraPeEpoca(): array;

    public function existaDuplicat(int $curatorId, string $titlu, string $dataText): bool;
}
