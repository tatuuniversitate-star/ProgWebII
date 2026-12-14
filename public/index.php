<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Core\LoggerInterface;
use App\Http\Request;

$bazaProiect = dirname(__DIR__);
require $bazaProiect . '/vendor/autoload.php';

try {
    $config = Bootstrap::config($bazaProiect);
    $container = Bootstrap::container($config);
    Bootstrap::inregistreazaErori($config, $container->get(LoggerInterface::class));

    $cerere = Request::dinGlobale($config->bool('TRUST_PROXY'));
    $raspuns = Bootstrap::kernel($container)->trateaza($cerere);
    $raspuns->trimite($cerere->metoda === 'HEAD');
} catch (Throwable $e) {
    // Pornirea a eșuat (de exemplu .env lipsă sau baza de date indisponibilă): nu dezvăluim detalii.
    error_log('Pornirea aplicației a eșuat: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Aplicația nu a putut porni. Verificați configurația (.env) și jurnalul serverului.';
}
