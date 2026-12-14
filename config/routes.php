<?php

declare(strict_types=1);

use App\Domain\Acces;
use App\Http\Api\AuthApiController;
use App\Http\Api\ExponatApiController;
use App\Http\Api\ReferinteApiController;
use App\Http\Controller\AdminEpociController;
use App\Http\Controller\AdminLocalitatiController;
use App\Http\Controller\AdminUtilizatoriController;
use App\Http\Controller\AuthController;
use App\Http\Controller\ComentariuController;
use App\Http\Controller\ContController;
use App\Http\Controller\CronologieController;
use App\Http\Controller\CuratorExponatController;
use App\Http\Controller\CuratorMediaController;
use App\Http\Controller\ExponatController;
use App\Http\Controller\ExportController;
use App\Http\Controller\HomeController;
use App\Http\Controller\ImagineController;
use App\Http\Controller\ImportController;
use App\Http\Controller\LocalitateController;
use App\Http\Router;

/**
 * Tabelul rutelor. Fiecare rută declară explicit nivelul de acces (Acces::Public,
 * Autentificat, Curator sau Admin), deci nu există rută „uitată” fără protecție.
 */
return static function (Router $r): void {
    // — Pagini publice —
    $r->get('/', [HomeController::class, 'index'], Acces::Public);
    $r->get('/exponate', [ExponatController::class, 'index'], Acces::Public);
    $r->get('/exponate/{id:int}', [ExponatController::class, 'show'], Acces::Public);
    $r->get('/exponate/{id:int}/dublin-core.json', [ExportController::class, 'dublinCore'], Acces::Public);
    $r->get('/cronologie', [CronologieController::class, 'index'], Acces::Public);
    $r->get('/localitati/{id:int}', [LocalitateController::class, 'show'], Acces::Public);
    $r->get('/imagini/{id:int}', [ImagineController::class, 'show'], Acces::Public);
    $r->get('/export/exponate.json', [ExportController::class, 'json'], Acces::Public);

    // — Autentificare —
    $r->get('/autentificare', [AuthController::class, 'formularLogin'], Acces::Public);
    $r->post('/autentificare', [AuthController::class, 'login'], Acces::Public);
    $r->get('/inregistrare', [AuthController::class, 'formularInregistrare'], Acces::Public);
    $r->post('/inregistrare', [AuthController::class, 'inregistreaza'], Acces::Public);
    $r->post('/deconectare', [AuthController::class, 'logout'], Acces::Autentificat);

    // — Utilizator autentificat —
    $r->post('/exponate/{id:int}/comentarii', [ComentariuController::class, 'adauga'], Acces::Autentificat);
    $r->post('/comentarii/{id:int}', [ComentariuController::class, 'modifica'], Acces::Autentificat);
    $r->post('/comentarii/{id:int}/sterge', [ComentariuController::class, 'sterge'], Acces::Autentificat);
    $r->post('/cont/profil', [ContController::class, 'actualizeazaProfil'], Acces::Autentificat);
    $r->post('/cont/parola', [ContController::class, 'schimbaParola'], Acces::Autentificat);
    $r->get('/cont', [ContController::class, 'index'], Acces::Autentificat);
    $r->post('/cont/tokenuri', [ContController::class, 'creeazaToken'], Acces::Autentificat);
    $r->post('/cont/tokenuri/{id:int}/sterge', [ContController::class, 'revoca'], Acces::Autentificat);

    // — Curator —
    $r->get('/curator', [CuratorExponatController::class, 'index'], Acces::Curator);
    $r->get('/curator/exponate/nou', [CuratorExponatController::class, 'formularNou'], Acces::Curator);
    $r->post('/curator/exponate', [CuratorExponatController::class, 'creeaza'], Acces::Curator);
    $r->get('/curator/exponate/{id:int}/editeaza', [CuratorExponatController::class, 'formularEditare'], Acces::Curator);
    $r->post('/curator/exponate/{id:int}', [CuratorExponatController::class, 'actualizeaza'], Acces::Curator);
    $r->post('/curator/exponate/{id:int}/sterge', [CuratorExponatController::class, 'sterge'], Acces::Curator);
    $r->post('/curator/exponate/{id:int}/stare', [CuratorExponatController::class, 'schimbaStarea'], Acces::Curator);
    $r->post('/curator/exponate/{id:int}/imagini', [CuratorMediaController::class, 'incarcaImagine'], Acces::Curator);
    $r->post('/curator/imagini/{id:int}', [CuratorMediaController::class, 'actualizeazaImagine'], Acces::Curator);
    $r->post('/curator/imagini/{id:int}/sterge', [CuratorMediaController::class, 'stergeImagine'], Acces::Curator);
    $r->post('/curator/imagini/{id:int}/principala', [CuratorMediaController::class, 'seteazaPrincipala'], Acces::Curator);
    $r->post('/curator/exponate/{id:int}/metadate', [CuratorMediaController::class, 'adaugaMetadata'], Acces::Curator);
    $r->post('/curator/metadate/{id:int}', [CuratorMediaController::class, 'actualizeazaMetadata'], Acces::Curator);
    $r->post('/curator/metadate/{id:int}/sterge', [CuratorMediaController::class, 'stergeMetadata'], Acces::Curator);
    $r->get('/curator/import', [ImportController::class, 'formular'], Acces::Curator);
    $r->post('/curator/import', [ImportController::class, 'importa'], Acces::Curator);
    $r->get('/export/exponate.csv', [ExportController::class, 'csv'], Acces::Curator);

    // — Administrator —
    $r->get('/admin/utilizatori', [AdminUtilizatoriController::class, 'index'], Acces::Admin);
    $r->post('/admin/utilizatori/{id:int}/rol', [AdminUtilizatoriController::class, 'schimbaRol'], Acces::Admin);
    $r->post('/admin/utilizatori/{id:int}/sterge', [AdminUtilizatoriController::class, 'sterge'], Acces::Admin);
    $r->get('/admin/epoci', [AdminEpociController::class, 'index'], Acces::Admin);
    $r->get('/admin/epoci/{id:int}/editeaza', [AdminEpociController::class, 'formularEditare'], Acces::Admin);
    $r->post('/admin/epoci', [AdminEpociController::class, 'creeaza'], Acces::Admin);
    $r->post('/admin/epoci/{id:int}', [AdminEpociController::class, 'actualizeaza'], Acces::Admin);
    $r->post('/admin/epoci/{id:int}/sterge', [AdminEpociController::class, 'sterge'], Acces::Admin);
    $r->get('/admin/localitati', [AdminLocalitatiController::class, 'index'], Acces::Admin);
    $r->get('/admin/localitati/{id:int}/editeaza', [AdminLocalitatiController::class, 'formularEditare'], Acces::Admin);
    $r->post('/admin/localitati', [AdminLocalitatiController::class, 'creeaza'], Acces::Admin);
    $r->post('/admin/localitati/{id:int}', [AdminLocalitatiController::class, 'actualizeaza'], Acces::Admin);
    $r->post('/admin/localitati/{id:int}/sterge', [AdminLocalitatiController::class, 'sterge'], Acces::Admin);

    // — API REST v1 (JSON, autentificare cu token Bearer) —
    $r->post('/api/v1/autentificare', [AuthApiController::class, 'autentificare'], Acces::Public);
    $r->get('/api/v1/exponate', [ExponatApiController::class, 'lista'], Acces::Public);
    $r->get('/api/v1/exponate/{id:int}', [ExponatApiController::class, 'unul'], Acces::Public);
    $r->post('/api/v1/exponate', [ExponatApiController::class, 'creeaza'], Acces::Curator);
    $r->patch('/api/v1/exponate/{id:int}', [ExponatApiController::class, 'actualizeaza'], Acces::Curator);
    $r->delete('/api/v1/exponate/{id:int}', [ExponatApiController::class, 'sterge'], Acces::Curator);
    $r->get('/api/v1/exponate/{id:int}/dublin-core', [ExponatApiController::class, 'dublinCore'], Acces::Public);
    $r->get('/api/v1/exponate/{id:int}/comentarii', [ExponatApiController::class, 'comentarii'], Acces::Public);
    $r->post('/api/v1/exponate/{id:int}/comentarii', [ExponatApiController::class, 'adaugaComentariu'], Acces::Autentificat);
    $r->get('/api/v1/epoci', [ReferinteApiController::class, 'epoci'], Acces::Public);
    $r->get('/api/v1/localitati', [ReferinteApiController::class, 'localitati'], Acces::Public);
    $r->get('/api/v1/cronologie', [ReferinteApiController::class, 'cronologie'], Acces::Public);
    $r->get('/api/v1/cronologie/interpretare', [ReferinteApiController::class, 'interpreteazaData'], Acces::Public);
    $r->get('/api/v1/cautare/sugestii', [ReferinteApiController::class, 'sugestii'], Acces::Public);
};
