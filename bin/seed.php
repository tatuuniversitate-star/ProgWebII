#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Bootstrap;
use App\Core\Clock;
use App\Domain\ElementDublinCore;
use App\Domain\Localitate;
use App\Domain\Metadata;
use App\Domain\Rol;
use App\Domain\Utilizator;
use App\Repository\LocalitateRepository;
use App\Repository\MetadataRepository;
use App\Repository\UtilizatorRepository;
use App\Service\AuthService;
use App\Service\ExponatService;

require dirname(__DIR__) . '/vendor/autoload.php';

$config = Bootstrap::config(dirname(__DIR__));
if ($config->esteProductie() && !in_array('--force', $argv, true)) {
    fwrite(STDERR, "Refuz: APP_ENV=production. Datele demonstrative au parole publice; nu le încărcați în producție.\n");
    exit(1);
}
$c = Bootstrap::container($config);
$utilizatori = $c->get(UtilizatorRepository::class);
$localitati = $c->get(LocalitateRepository::class);
$metadate = $c->get(MetadataRepository::class);
$auth = $c->get(AuthService::class);
$exponate = $c->get(ExponatService::class);
$acum = $c->get(Clock::class)->acum();

if ($utilizatori->findByEmail('admin@muzeu.test') !== null) {
    echo "Datele demonstrative există deja.\n";
    exit(0);
}

const PAROLA_DEMO = 'Muzeu-Demo-2026';
$conturi = [];
foreach ([['Administrator Demo', 'admin@muzeu.test', Rol::Admin], ['Curator Demo', 'curator@muzeu.test', Rol::Curator], ['Vizitator Demo', 'vizitator@muzeu.test', Rol::Vizitator]] as [$nume, $email, $rol]) {
    $conturi[$rol->value] = $utilizatori->save(new Utilizator($nume, $email, $auth->hash(PAROLA_DEMO), $rol, $acum));
}

$loc = [];
foreach ([
    ['Chișinău', 'municipiul Chișinău', 'Republica Moldova', 47.0105, 28.8638, 'Chișinău'],
    ['Soroca', 'raionul Soroca', 'Republica Moldova', 48.1550, 28.2958, 'Soroca'],
    ['Orhei', 'raionul Orhei', 'Republica Moldova', 47.3831, 28.8236, 'Orhei'],
    ['Cahul', 'raionul Cahul', 'Republica Moldova', 45.9042, 28.1944, 'Cahul'],
    ['Bender', 'Transnistria', 'Republica Moldova', 46.8228, 29.4714, 'Tighina'],
    ['Bălți', 'municipiul Bălți', 'Republica Moldova', 47.7617, 27.9289, 'Bălți'],
    ['Iași', 'județul Iași', 'România', 47.1585, 27.6014, 'Iași'],
] as [$nume, $regiune, $tara, $lat, $lng, $wiki]) {
    $loc[$nume] = $localitati->save(new Localitate($nume, $regiune, $tara, $lat, $lng, $wiki))->id;
}

$curator = $conturi['curator'];
$demo = [
    ['Unelte de silex de pe valea Prutului', 'Set de lame și răzuitoare de silex, descoperite în straturi de locuire preistorică. Piesele arată tehnici de cioplire folosite de comunitățile de vânători-culegători.', 'mil. V î.Hr.', 'Cahul', ['silex', 'preistorie', 'arheologie'], [['creator', 'Comunitate preistorică necunoscută'], ['format', 'silex; lungime 4–9 cm'], ['identifier', 'MV-2026-001']]],
    ['Vas ceramic pictat (cultura Cucuteni–Tripolie)', 'Vas cu decor spiralat pictat în trei culori, ilustrativ pentru ceramica neolitică din spațiul carpato-nistrean.', 'mil. IV î.Hr.', 'Chișinău', ['ceramică', 'cucuteni', 'preistorie'], [['format', 'ceramică pictată; înălțime 24 cm'], ['rights', 'CC BY 4.0']]],
    ['Denar roman de argint', 'Monedă de argint emisă în timpul Imperiului Roman, găsită într-un tezaur de la nordul Dunării. Ilustrează circulația monetară în regiune.', 'sec. II', 'Orhei', ['numismatică', 'roman', 'monedă'], [['type', 'PhysicalObject'], ['format', 'argint; diametru 19 mm']]],
    ['Piatră de zidărie din fortificația Soroca', 'Bloc de piatră cioplit din zidurile cetății de pe Nistru, ridicată în a doua parte a secolului al XV-lea pe vremea lui Ștefan cel Mare.', 'sfârșitul sec. XV', 'Soroca', ['cetate', 'fortificații', 'evul mediu'], [['creator', 'Meșteri constructori din Țara Moldovei'], ['source', 'Cetatea Soroca']]],
    ['Sigiliu domnesc de ceară', 'Amprentă de sigiliu domnesc atașată unui act de cancelarie. Arată modul în care erau validate documentele medievale.', 'mijlocul sec. XVI', 'Iași', ['sigiliu', 'document', 'cancelarie'], [['language', 'la']]],
    ['Icoană pe lemn cu Maica Domnului', 'Icoană pictată pe lemn de tei, în tehnica tempera cu ou, provenind dintr-o biserică de sat.', 'prima jumătate a sec. XVIII', 'Bălți', ['icoană', 'artă bisericească', 'lemn'], [['format', 'tempera pe lemn; 45 × 33 cm']]],
    ['Harta Basarabiei după anexarea din 1812', 'Hartă tipărită care redă noile limite administrative ale Basarabiei după încheierea păcii de la București.', '1812', 'Chișinău', ['cartografie', 'basarabia', 'hartă'], [['type', 'Image'], ['rights', 'domeniu public']]],
    ['Costum popular de sărbătoare', 'Ie din pânză de in cu broderie în cruciuliță și fotă țesută în război, purtate la sărbători în satele din centrul Moldovei.', 'sec. XIX', 'Orhei', ['costum popular', 'țesături', 'etnografie'], [['creator', 'Meșteri populari din Orhei']]],
    ['Ceas de buzunar cu lanț', 'Ceas mecanic de buzunar cu capac, purtat de un negustor al vremii. Mecanismul necesită întoarcere zilnică.', 'c. 1900', 'Bender', ['ceas', 'obiecte personale', 'mecanică'], [['format', 'alamă și email; diametru 48 mm']]],
    ['Aparat de radio de producție sovietică', 'Radioreceptor cu lămpi, în carcasă de lemn, folosit în gospodării în a doua parte a secolului XX.', 'anii 1960', 'Chișinău', ['radio', 'tehnologie', 'epoca sovietică'], [['identifier', 'MV-2026-010']]],
    ['Afiș al sesiunii Declarației de Independență', 'Afiș tipărit cu ocazia proclamării independenței Republicii Moldova, păstrat în arhiva digitală a muzeului.', '27 august 1991', 'Chișinău', ['independență', 'afiș', 'istorie recentă'], [['type', 'StillImage'], ['rights', 'CC BY-SA 4.0']]],
];
foreach ($demo as [$titlu, $descriere, $data, $oras, $etichete, $meta]) {
    $e = $exponate->creeaza($curator, [
        'titlu' => $titlu,
        'descriere' => $descriere,
        'data' => $data,
        'localitate_id' => $loc[$oras],
        'etichete' => $etichete,
        'stare' => 'publicat',
    ]);
    foreach ($meta as [$element, $valoare]) {
        $metadate->save(new Metadata((int) $e->id, ElementDublinCore::from($element), $valoare));
    }
}

echo "Date demonstrative încărcate: 3 conturi, " . count($loc) . " localități, " . count($demo) . " exponate.\n";
echo "Conturi (parola pentru toate: " . PAROLA_DEMO . "):\n  admin@muzeu.test\n  curator@muzeu.test\n  vizitator@muzeu.test\n";
