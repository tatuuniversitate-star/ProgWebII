<?php

declare(strict_types=1);

namespace App\Service;

use App\Core\Clock;
use App\Exception\TooManyRequestsException;
use App\Repository\LoginAttemptRepository;

/** Limitarea încercărilor eșuate într-o fereastră de timp (OWASP A07). */
final class RateLimiter
{
    public const int FEREASTRA_SECUNDE = 900;

    public function __construct(
        private readonly LoginAttemptRepository $incercari,
        private readonly Clock $clock,
    ) {}

    /** @throws TooManyRequestsException dacă s-a atins limita pentru cheia dată */
    public function verifica(string $cheie, int $maxim): void
    {
        $acum = $this->clock->acum();
        $de = $acum->modify('-' . self::FEREASTRA_SECUNDE . ' seconds');
        if ($this->incercari->numara($cheie, $de) < $maxim) {
            return;
        }
        $primul = $this->incercari->celMaiVechi($cheie, $de);
        $asteptare = $primul === null ? self::FEREASTRA_SECUNDE : max(1, $primul->getTimestamp() + self::FEREASTRA_SECUNDE - $acum->getTimestamp());

        throw new TooManyRequestsException($asteptare, 'Prea multe încercări eșuate. Reîncercați peste ' . (int) ceil($asteptare / 60) . ' minute.');
    }

    public function esec(string $cheie): void
    {
        $this->incercari->inregistreaza($cheie, $this->clock->acum());
    }

    public function reseteaza(string $cheie): void
    {
        $this->incercari->sterge($cheie);
        $this->incercari->curata($this->clock->acum()->modify('-1 day'));
    }
}
