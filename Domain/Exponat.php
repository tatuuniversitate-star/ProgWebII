<?php

declare(strict_types=1);

namespace App\Domain;

use App\Istorie\DataIstorica;
use DateTimeImmutable;
use InvalidArgumentException;

final class Exponat
{
    use AreId;

    public string $titlu {
        set {
            $curat = trim($value);
            if ($curat === '') {
                throw new InvalidArgumentException('Titlul exponatului nu poate fi gol.');
            }
            $this->titlu = $curat;
        }
    }

    public string $descriere {
        set => trim($value);
    }

    public bool $estePublicat {
        get => $this->stare === StareExponat::Publicat;
    }

    /** Se modifică doar prin înregistrarea unei vizualizări. */
    public private(set) int $vizualizari;

    /** @param list<string> $etichete */
    public function __construct(
        string $titlu,
        string $descriere,
        public DataIstorica $data,
        public int $epocaId,
        public ?int $localitateId,
        public readonly int $curatorId,
        public StareExponat $stare,
        public array $etichete,
        public readonly DateTimeImmutable $creatLa,
        public DateTimeImmutable $actualizatLa,
        int $vizualizari = 0,
        ?int $id = null,
    ) {
        $this->titlu = $titlu;
        $this->descriere = $descriere;
        $this->vizualizari = $vizualizari;
        if ($id !== null) {
            $this->id = $id;
        }
    }

    public function inregistreazaVizualizare(): void
    {
        ++$this->vizualizari;
    }
}
