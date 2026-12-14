<?php

declare(strict_types=1);

namespace App\Service;

final readonly class ImportRaport
{
    /**
     * @param list<int> $ids exponatele create
     * @param list<string> $sarite înregistrările ignorate (duplicate)
     */
    public function __construct(public array $ids, public array $sarite) {}

    public function create(): int
    {
        return count($this->ids);
    }
}
