<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;

/** Sursă de timp injectabilă (în teste se înlocuiește cu un ceas fix). */
interface Clock
{
    public function acum(): DateTimeImmutable;
}
