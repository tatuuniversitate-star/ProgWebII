<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\LoggerInterface;
use App\Domain\Rol;
use App\Domain\Utilizator;
use App\Exception\ConflictException;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Repository\UtilizatorRepository;

/** Administrarea conturilor, rezervată administratorilor. */
final class UtilizatorService
{
    public function __construct(
        private readonly UtilizatorRepository $utilizatori,
        private readonly LoggerInterface $log,
    ) {}

    public function schimbaRol(Utilizator $actor, int $id, Rol $rol): Utilizator
    {
        $this->cereAdmin($actor);
        $tinta = $this->utilizatori->find($id) ?? throw new NotFoundException('Utilizatorul nu există.');
        if ($tinta->id === $actor->id) {
            throw new ConflictException('Nu vă puteți schimba propriul rol.');
        }
        $tinta->rol = $rol;
        $this->utilizatori->save($tinta);
        $this->log->securitate('rol_schimbat', ['admin' => $actor->id, 'utilizator' => $id, 'rol' => $rol->value]);

        return $tinta;
    }

    public function sterge(Utilizator $actor, int $id): void
    {
        $this->cereAdmin($actor);
        $tinta = $this->utilizatori->find($id) ?? throw new NotFoundException('Utilizatorul nu există.');
        if ($tinta->id === $actor->id) {
            throw new ConflictException('Nu vă puteți șterge propriul cont.');
        }
        if ($this->utilizatori->numaraExponate($id) > 0) {
            throw new ConflictException('Utilizatorul are exponate; mutați-le sau ștergeți-le mai întâi.');
        }
        $this->utilizatori->delete($id);
        $this->log->securitate('cont_sters', ['admin' => $actor->id, 'utilizator' => $id]);
    }

    private function cereAdmin(Utilizator $actor): void
    {
        if (!$actor->esteAdmin()) {
            throw new ForbiddenException('Doar administratorii pot gestiona conturile.');
        }
    }
}
