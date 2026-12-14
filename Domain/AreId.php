<?php

declare(strict_types=1);

namespace App\Domain;

use LogicException;

/**
 * Identificatorul este atribuit o singură dată, de repository, după INSERT.
 * Vizibilitatea asimetrică (private set) îl face citibil peste tot, dar
 * modificabil doar prin metoda de mai jos.
 */
trait AreId
{
    public private(set) ?int $id = null;

    public function atribuieId(int $id): void
    {
        if ($this->id !== null) {
            throw new LogicException('Entitatea are deja un identificator.');
        }
        $this->id = $id;
    }
}
