#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Core\Clock;
use App\Core\Migrator;

require dirname(__DIR__) . '/vendor/autoload.php';

$baza = dirname(__DIR__);
$config = Bootstrap::config($baza);
$container = Bootstrap::container($config);

$migrator = new Migrator($container->get(PDO::class), $baza . '/migrations', $container->get(Clock::class));
$aplicate = $migrator->ruleaza();

echo $aplicate === []
    ? "Baza de date este la zi.\n"
    : "Migrări aplicate:\n  - " . implode("\n  - ", $aplicate) . "\n";
