<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Clock;
use DateTimeImmutable;
use DateTimeZone;

final class FixedClock implements Clock
{
    private DateTimeImmutable $acum;

    public function __construct(string $moment = '2026-06-15 12:00:00')
    {
        $this->acum = new DateTimeImmutable($moment, new DateTimeZone('UTC'));
    }

    public function acum(): DateTimeImmutable
    {
        return $this->acum;
    }

    public function avanseaza(string $interval): void
    {
        $this->acum = $this->acum->modify($interval);
    }
}
