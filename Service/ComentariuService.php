<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Core\LoggerInterface;
use App\Core\Validator;
use App\Domain\Comentariu;
use App\Domain\Rol;
use App\Domain\Utilizator;
use App\Exception\ForbiddenException;
use App\Exception\NotFoundException;
use App\Exception\TooManyRequestsException;
use App\Repository\ComentariuRepository;
use App\Repository\ExponatRepository;

final class ComentariuService
{
    /** Limită de business: cel mult atâtea comentarii pe minut de la același utilizator (anti-spam, OWASP A06). */
    public const int MAXIM_PE_MINUT = 5;

    public function __construct(
        private readonly ComentariuRepository $comentarii,
        private readonly ExponatRepository $exponate,
        private readonly Clock $clock,
        private readonly LoggerInterface $log,
    ) {}

    /** @param array<string,mixed> $date */
    public function adauga(Utilizator $autor, int $exponatId, array $date): Comentariu
    {
        $exponat = $this->exponate->find($exponatId);
        if ($exponat === null || !ExponatPolicy::poateVedea($autor, $exponat) || !$exponat->estePublicat) {
            throw new NotFoundException('Exponatul nu există.');
        }
        $v = new Validator($date);
        $text = $v->sir('text', 'Comentariul', 3, 1000, true, true);
        $v->arunca();

        $acum = $this->clock->acum();
        if ($this->comentarii->numaraDeLa((int) $autor->id, $acum->modify('-1 minute')) >= self::MAXIM_PE_MINUT) {
            $this->log->securitate('comentarii_limita', ['utilizator' => $autor->id]);
            throw new TooManyRequestsException(60, 'Ați trimis prea multe comentarii. Așteptați un minut.');
        }

        return $this->comentarii->save(new Comentariu($exponatId, (int) $autor->id, (string) $text, $acum, $autor->nume));
    }

    /**
     * Doar autorul își poate modifica un comentariu (nici administratorul nu rescrie cuvintele altcuiva).
     *
     * @param array<string,mixed> $date
     */
    public function modifica(Utilizator $autor, int $comentariuId, array $date): Comentariu
    {
        $comentariu = $this->comentarii->find($comentariuId) ?? throw new NotFoundException('Comentariul nu există.');
        if ($comentariu->utilizatorId !== $autor->id) {
            $this->log->securitate('acces_refuzat', ['utilizator' => $autor->id, 'comentariu' => $comentariuId]);
            throw new ForbiddenException('Puteți modifica doar propriile comentarii.');
        }
        $v = new Validator($date);
        $text = $v->sir('text', 'Comentariul', 3, 1000, true, true);
        $v->arunca();
        $this->comentarii->actualizeaza($comentariuId, (string) $text);

        return new Comentariu($comentariu->exponatId, $comentariu->utilizatorId, (string) $text, $comentariu->creatLa, $comentariu->autorNume, $comentariuId);
    }

    public function sterge(Utilizator $actor, int $comentariuId): void
    {
        $comentariu = $this->comentarii->find($comentariuId);
        if ($comentariu === null) {
            throw new NotFoundException('Comentariul nu există.');
        }
        $exponat = $this->exponate->find($comentariu->exponatId);
        $poate = $comentariu->utilizatorId === $actor->id
            || $actor->esteAdmin()
            || ($actor->poate(Rol::Curator) && $exponat !== null && $exponat->curatorId === $actor->id);
        if (!$poate) {
            $this->log->securitate('acces_refuzat', ['utilizator' => $actor->id, 'comentariu' => $comentariuId]);
            throw new ForbiddenException('Nu puteți șterge acest comentariu.');
        }
        $this->comentarii->delete($comentariuId);
    }
}
