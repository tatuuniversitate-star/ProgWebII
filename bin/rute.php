#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Http\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

/** Afișează tabelul rutelor (Markdown), generat direct din config/routes.php. */
$router = new Router();
(require dirname(__DIR__) . '/config/routes.php')($router);

echo "| Metodă | Cale | Acces | Controller::acțiune |\n|---|---|---|---|\n";
foreach ($router->rute() as $ruta) {
    $controller = substr((string) strrchr($ruta->handler[0], '\\'), 1);
    echo sprintf("| %s | `%s` | %s | %s::%s |\n", $ruta->metoda, $ruta->tipar, $ruta->acces->name, $controller, $ruta->handler[1]);
}
