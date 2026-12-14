<?php

declare(strict_types=1);

namespace App\Http;

use App\Domain\Acces;

final readonly class Route
{
    /**
     * @param array{0:class-string,1:string} $handler
     * @param array<string,string> $tipuri tipul fiecărui parametru de rută (int | slug | str)
     */
    public function __construct(
        public string $metoda,
        public string $tipar,
        public string $regex,
        public array $handler,
        public Acces $acces,
        public array $tipuri,
    ) {}
}
