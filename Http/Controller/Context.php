<?php

declare(strict_types=1);

namespace App\Http\Controller;

use App\Core\Config;
use App\Core\Csrf;
use App\Core\View;
use App\Http\SessionInterface;

/** Dependențele comune ale tuturor controllerelor web. */
final readonly class Context
{
    public function __construct(
        public View $view,
        public Csrf $csrf,
        public SessionInterface $sesiune,
        public Config $config,
    ) {}
}
