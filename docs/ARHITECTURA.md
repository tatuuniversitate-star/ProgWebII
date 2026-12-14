# Arhitectura aplicației

## 1. Privire de ansamblu

Aplicația este un monolit PHP 8.4 fără framework, organizat în straturi:

```
Cerere HTTP ──► public/index.php (front controller)
                  │
                  ▼
              Kernel ── Router (rută + nivel de acces) ── sesiune / token Bearer ── verificare acces ── CSRF
                  │
                  ▼
        Controller (subțire) ──► Service (reguli de business, validare, tranzacții)
                  │                        │
                  ▼                        ▼
         View (șablon PHP)         Repository (PDO, interogări pregătite)
                                           │
                                           ▼
                                    MySQL / MariaDB (sau SQLite)
```

| Strat | Director | Rol |
|---|---|---|
| Nucleu | `src/Core` | `Config`, `Env`, `Container` (autowiring), `Database`, `Migrator`, `Validator`, `View`, `Csrf`, `FileLogger` |
| HTTP | `src/Http` | `Request`, `Response`, `Router`, `Kernel`, `SecurityHeaders`, sesiuni (`SessionInterface`) |
| Controllere | `src/Http/Controller`, `src/Http/Api` | Citesc cererea, apelează serviciile, aleg răspunsul (HTML sau JSON) |
| Servicii | `src/Service` | `ExponatService`, `AuthService`, `UploadService`, `ImportExportService`, `DublinCoreService`, `TimelineService`, `WikipediaService` etc. |
| Domeniu | `src/Domain` | Entități, enum-uri (`Rol`, `StareExponat`, `ElementDublinCore`, `Acces`, …), obiecte-valoare |
| Persistență | `src/Repository` | Interfețe + implementări PDO |
| Componenta istorică | `src/Istorie` | `DateParser`, `DataIstorica`, `Cronologie`, `EpocaClassifier`, `RomanNumeral` |
| Excepții | `src/Exception` | Ierarhie cu cod HTTP |

Dependențele se injectează prin constructor. `Container` le rezolvă automat prin Reflection, iar interfețele (`ExponatRepository`, `SessionInterface`, `HttpClient`, `Clock`, `LoggerInterface`) se leagă de implementări în `Bootstrap::container()`. În teste, aceleași interfețe primesc implementări false (sesiune în memorie, client HTTP fals, ceas fix).

## 2. Diagrama entitate–relație

```mermaid
erDiagram
    UTILIZATORI ||--o{ EXPONATE : "este curator"
    EPOCI ||--o{ EXPONATE : "încadrează"
    LOCALITATI |o--o{ EXPONATE : "provine din"
    EXPONATE ||--o{ IMAGINI : "are"
    EXPONATE ||--o{ METADATE : "este descris prin"
    EXPONATE ||--o{ COMENTARII : "primește"
    UTILIZATORI ||--o{ COMENTARII : "scrie"
    EXPONATE ||--o{ EXPONAT_ETICHETA : ""
    ETICHETE ||--o{ EXPONAT_ETICHETA : ""
    UTILIZATORI ||--o{ TOKENURI_API : "deține"
    UTILIZATORI ||--o{ SESIUNI_PERSISTENTE : "are"

    UTILIZATORI {
        int id PK
        string nume
        string email UK
        string parola_hash
        string rol "vizitator | curator | admin"
        datetime creat_la
    }
    EPOCI {
        int id PK
        string nume UK
        string slug UK
        int an_start
        int an_sfarsit
    }
    LOCALITATI {
        int id PK
        string nume UK
        string regiune
        string tara
        decimal latitudine
        decimal longitudine
        string titlu_wikipedia
    }
    EXPONATE {
        int id PK
        string titlu
        text descriere
        string data_text "ex. sec. XV"
        int an_start
        int an_sfarsit
        string data_precizie
        bool data_circa
        int epoca_id FK
        int localitate_id FK
        int curator_id FK
        string stare "draft | publicat"
        int vizualizari
    }
    IMAGINI {
        int id PK
        int exponat_id FK
        string fisier UK "nume aleatoriu"
        string mime
        int latime
        int inaltime
        string text_alternativ
        bool principala
    }
    METADATE {
        int id PK
        int exponat_id FK
        string element "unul din cele 15 Dublin Core"
        string valoare
        string limba
    }
    COMENTARII {
        int id PK
        int exponat_id FK
        int utilizator_id FK
        string text
    }
    ETICHETE {
        int id PK
        string nume UK
    }
    EXPONAT_ETICHETA {
        int exponat_id PK
        int eticheta_id PK
    }
```

Tabele auxiliare (securitate și infrastructură): `tokenuri_api` (hash SHA-256), `sesiuni_persistente` („ține-mă minte”: selector + hash de validator), `incercari_login` (limitarea încercărilor), `cache_api` (răspunsurile Wikipedia), `migrations`.

Cheile străine folosesc `ON DELETE RESTRICT` pentru epocă, localitate și curator (nu se pot șterge resursele în uz), și `ON DELETE CASCADE` pentru imagini, metadate, comentarii, legături cu etichete și tokenuri. `CHECK` pe rol, stare, precizie, interval de ani și cele 15 elemente Dublin Core.

## 3. Componenta interdisciplinară (Istorie)

### 3.1 Date aproximative → intervale de ani

`DateParser::parseaza()` transformă un text liber într-un `DataIstorica` (început, sfârșit, precizie, „circa”). Anii î.Hr. sunt negativi (1 î.Hr. = −1; nu există anul 0).

| Formă acceptată | Exemple | Rezultat |
|---|---|---|
| Secol | `sec. XV`, `secolul al XV-lea` | 1401–1500 |
| Secol î.Hr. | `sec. III î.Hr.` | −300…−201 |
| Interval de secole | `sec. XV-XVI` | 1401–1600 |
| Parte dintr-un secol | `sfârșitul sec. XV`, `prima jumătate a sec. XIV`, `mijlocul sec. XVI` | 1476–1500, 1301–1350, 1541–1560 |
| Mileniu | `mil. II`, `mileniul al III-lea î.Hr.` | 1001–2000, −3000…−2001 |
| An | `1453`, `44 î.Hr.` | 1453, −44 |
| „Circa” | `c. 1450`, `circa 1450` | 1440–1460 (toleranță ±10 ani) |
| Deceniu | `anii 1930` | 1930–1939 |
| Interval de ani | `1450-1500`, `între 1450 și 1500`, `300-200 î.Hr.` | ca atare |
| Dată exactă | `1453-05-29`, `29.05.1453`, `27 august 1991` | anul respectiv |

Formulele: secolul *N* d.Hr. = [(*N*−1)·100+1, *N*·100]; secolul *N* î.Hr. = [−*N*·100, −(*N*−1)·100−1]; mileniul *M* d.Hr. = [(*M*−1)·1000+1, *M*·1000]. Părțile dintr-un secol sunt fracțiuni ale celor 100 de ani (început = primul sfert, sfârșit = ultimul sfert, mijloc = 40%–60%, prima/a doua jumătate). Cifrele romane se validează strict (`IIII`, `VX`, `IC` sunt respinse). Valorile imposibile (anul 0, `sec. XXXV`, intervale inversate, `anii 1935`) returnează `null`, iar formularul afișează un mesaj cu exemple.

### 3.2 Ordonarea cronologică

Elementele se ordonează după perechea (început, sfârșit): `Cronologie::compara()`. Astfel, „începutul sec. XV” (1401–1425) vine înaintea lui „sec. XV” (1401–1500), iar „c. 1450” (1440–1460) vine după ele. Gruparea pe secole folosește mijlocul intervalului (`DataIstorica::$mijloc`, o proprietate virtuală cu property hook). Anii dinaintea lui 3000 î.Hr. se grupează sub „înainte de 3000 î.Hr.”.

### 3.3 Încadrarea în epocă

`EpocaClassifier::pentru()` alege epoca ce conține mijlocul intervalului; dacă mijlocul cade într-un gol, o alege pe cea cu suprapunerea cea mai mare. Dacă utilizatorul alege manual o epocă, aceasta trebuie să se suprapună cu data (altfel eroare de validare). Epocile (Preistorie, Antichitate, Evul Mediu până în 1600, Epoca modernă 1601–1917, Epoca contemporană) sunt o periodizare didactică și pot fi modificate de administrator, fără suprapuneri.

### 3.4 Metadate Dublin Core

Descrierea urmează *Dublin Core Metadata Element Set 1.1* (15 elemente simple, ISO 15836), exportată ca JSON cu context JSON-LD.

| Element | Sursa în aplicație |
|---|---|
| `dc:title` | `exponate.titlu` + titluri alternative din `metadate` |
| `dc:description` | `exponate.descriere` + valori suplimentare |
| `dc:date` | `exponate.data_text` (forma originală, ex. „sec. XV”) |
| `dc:subject` | etichetele exponatului (relația many-to-many) |
| `dc:coverage` | localitatea și epoca |
| `dc:identifier` | din metadate, altfel URL-ul paginii exponatului |
| `dc:type` | din metadate (vocabularul DCMI Type), altfel `PhysicalObject` |
| `dc:language` | din metadate, altfel `ro` |
| `dc:publisher` | din metadate, altfel numele aplicației |
| `dc:format` | din metadate, altfel tipurile MIME ale imaginilor |
| `dc:creator`, `contributor`, `source`, `relation`, `rights` | doar din metadatele introduse de curator |

Înregistrarea conține și un bloc `muzeu:perioada` (an_start, an_sfarsit, precizie, aproximativ, epocă), o extensie în afara standardului, ignorată la import (data se reinterpretează din `dc:date`).

## 4. Fluxul unei cereri

1. `public/index.php` creează `Request` din variabilele globale și apelează `Kernel::trateaza()`.
2. `Router::potriveste()` găsește ruta și parametrii tipați (`{id:int}`); altfel `404` / `405`.
3. Utilizatorul se stabilește din token Bearer (rutele `/api/`) sau din sesiune / cookie „ține-mă minte”.
4. Se verifică nivelul de acces al rutei (`Acces::Public | Autentificat | Curator | Admin`): anonimii sunt redirecționați la autentificare, ceilalți primesc `403`.
5. La cererile web care modifică date se verifică tokenul CSRF.
6. Controllerul apelează serviciul; excepțiile (`ValidationException`, `ForbiddenException` …) se transformă în răspunsuri.
7. `SecurityHeaders` adaugă antetele de securitate (și CORS pentru API); `Response::trimite()` emite răspunsul.

Formularele web urmează ciclul **PRG**: la eroare, erorile și valorile introduse (fără parole) se păstrează în sesiune ca mesaje „flash” și formularul se reafișează după un redirect.

## 5. Tabelul rutelor

Generat cu `php bin/rute.php`.

| Metodă | Cale | Acces | Controller::acțiune |
|---|---|---|---|
| GET | `/` | Public | HomeController::index |
| GET | `/exponate` | Public | ExponatController::index |
| GET | `/exponate/{id:int}` | Public | ExponatController::show |
| GET | `/exponate/{id:int}/dublin-core.json` | Public | ExportController::dublinCore |
| GET | `/cronologie` | Public | CronologieController::index |
| GET | `/localitati/{id:int}` | Public | LocalitateController::show |
| GET | `/imagini/{id:int}` | Public | ImagineController::show |
| GET | `/export/exponate.json` | Public | ExportController::json |
| GET | `/autentificare` | Public | AuthController::formularLogin |
| POST | `/autentificare` | Public | AuthController::login |
| GET | `/inregistrare` | Public | AuthController::formularInregistrare |
| POST | `/inregistrare` | Public | AuthController::inregistreaza |
| POST | `/deconectare` | Autentificat | AuthController::logout |
| POST | `/exponate/{id:int}/comentarii` | Autentificat | ComentariuController::adauga |
| POST | `/comentarii/{id:int}` | Autentificat | ComentariuController::modifica |
| POST | `/comentarii/{id:int}/sterge` | Autentificat | ComentariuController::sterge |
| POST | `/cont/profil` | Autentificat | ContController::actualizeazaProfil |
| POST | `/cont/parola` | Autentificat | ContController::schimbaParola |
| GET | `/cont` | Autentificat | ContController::index |
| POST | `/cont/tokenuri` | Autentificat | ContController::creeazaToken |
| POST | `/cont/tokenuri/{id:int}/sterge` | Autentificat | ContController::revoca |
| GET | `/curator` | Curator | CuratorExponatController::index |
| GET | `/curator/exponate/nou` | Curator | CuratorExponatController::formularNou |
| POST | `/curator/exponate` | Curator | CuratorExponatController::creeaza |
| GET | `/curator/exponate/{id:int}/editeaza` | Curator | CuratorExponatController::formularEditare |
| POST | `/curator/exponate/{id:int}` | Curator | CuratorExponatController::actualizeaza |
| POST | `/curator/exponate/{id:int}/sterge` | Curator | CuratorExponatController::sterge |
| POST | `/curator/exponate/{id:int}/stare` | Curator | CuratorExponatController::schimbaStarea |
| POST | `/curator/exponate/{id:int}/imagini` | Curator | CuratorMediaController::incarcaImagine |
| POST | `/curator/imagini/{id:int}` | Curator | CuratorMediaController::actualizeazaImagine |
| POST | `/curator/imagini/{id:int}/sterge` | Curator | CuratorMediaController::stergeImagine |
| POST | `/curator/imagini/{id:int}/principala` | Curator | CuratorMediaController::seteazaPrincipala |
| POST | `/curator/exponate/{id:int}/metadate` | Curator | CuratorMediaController::adaugaMetadata |
| POST | `/curator/metadate/{id:int}` | Curator | CuratorMediaController::actualizeazaMetadata |
| POST | `/curator/metadate/{id:int}/sterge` | Curator | CuratorMediaController::stergeMetadata |
| GET | `/curator/import` | Curator | ImportController::formular |
| POST | `/curator/import` | Curator | ImportController::importa |
| GET | `/export/exponate.csv` | Curator | ExportController::csv |
| GET | `/admin/utilizatori` | Admin | AdminUtilizatoriController::index |
| POST | `/admin/utilizatori/{id:int}/rol` | Admin | AdminUtilizatoriController::schimbaRol |
| POST | `/admin/utilizatori/{id:int}/sterge` | Admin | AdminUtilizatoriController::sterge |
| GET | `/admin/epoci` | Admin | AdminEpociController::index |
| GET | `/admin/epoci/{id:int}/editeaza` | Admin | AdminEpociController::formularEditare |
| POST | `/admin/epoci` | Admin | AdminEpociController::creeaza |
| POST | `/admin/epoci/{id:int}` | Admin | AdminEpociController::actualizeaza |
| POST | `/admin/epoci/{id:int}/sterge` | Admin | AdminEpociController::sterge |
| GET | `/admin/localitati` | Admin | AdminLocalitatiController::index |
| GET | `/admin/localitati/{id:int}/editeaza` | Admin | AdminLocalitatiController::formularEditare |
| POST | `/admin/localitati` | Admin | AdminLocalitatiController::creeaza |
| POST | `/admin/localitati/{id:int}` | Admin | AdminLocalitatiController::actualizeaza |
| POST | `/admin/localitati/{id:int}/sterge` | Admin | AdminLocalitatiController::sterge |
| POST | `/api/v1/autentificare` | Public | AuthApiController::autentificare |
| GET | `/api/v1/exponate` | Public | ExponatApiController::lista |
| GET | `/api/v1/exponate/{id:int}` | Public | ExponatApiController::unul |
| POST | `/api/v1/exponate` | Curator | ExponatApiController::creeaza |
| PATCH | `/api/v1/exponate/{id:int}` | Curator | ExponatApiController::actualizeaza |
| DELETE | `/api/v1/exponate/{id:int}` | Curator | ExponatApiController::sterge |
| GET | `/api/v1/exponate/{id:int}/dublin-core` | Public | ExponatApiController::dublinCore |
| GET | `/api/v1/exponate/{id:int}/comentarii` | Public | ExponatApiController::comentarii |
| POST | `/api/v1/exponate/{id:int}/comentarii` | Autentificat | ExponatApiController::adaugaComentariu |
| GET | `/api/v1/epoci` | Public | ReferinteApiController::epoci |
| GET | `/api/v1/localitati` | Public | ReferinteApiController::localitati |
| GET | `/api/v1/cronologie` | Public | ReferinteApiController::cronologie |
| GET | `/api/v1/cronologie/interpretare` | Public | ReferinteApiController::interpreteazaData |
| GET | `/api/v1/cautare/sugestii` | Public | ReferinteApiController::sugestii |

## 6. Diagrama de clase (simplificată)

```mermaid
classDiagram
    class Kernel { +trateaza(Request) Response }
    class Router { +adauga() +potriveste() Route }
    class Controller { <<abstract>> #randeaza() #succes() #inapoiCuErori() }
    class ExponatService { +creeaza() +actualizeaza() +sterge() +schimbaStare() }
    class ExponatRepository { <<interface>> +find() +cauta() +save() +delete() }
    class PdoExponatRepository
    class PdoRepository { <<abstract>> #ruleaza() }
    class Exponat { +titlu : hook +estePublicat : virtual +vizualizari : private set }
    class DataIstorica { +start +sfarsit +mijloc : virtual }
    class DateParser { +parseaza(string) DataIstorica }
    class EpocaClassifier { +pentru() Epoca }
    class DublinCoreService { +elemente() +inregistrare() +colectie() }
    class ImportExportService { +exportaJson() +exportaCsv() +importaJson() }
    class AuthService { +autentifica() +inregistreaza() +emiteRemember() }
    class SessionInterface { <<interface>> }

    Kernel --> Router
    Kernel --> SessionInterface
    Controller <|-- ExponatController
    ExponatController --> ExponatRepository
    ExponatService --> ExponatRepository
    ExponatService --> DateParser
    ExponatService --> EpocaClassifier
    ExponatRepository <|.. PdoExponatRepository
    PdoRepository <|-- PdoExponatRepository
    Exponat --> DataIstorica
    ImportExportService --> ExponatService
    ImportExportService --> DublinCoreService
    SessionInterface <|.. NativeSession
    SessionInterface <|.. ArraySession
```

## 7. Facilități PHP 8.4 folosite

| Facilitate | Unde |
|---|---|
| `enum` cu metode | `Rol`, `Acces`, `StareExponat`, `Precizie`, `Sortare`, `ElementDublinCore` |
| Interfețe proprii | `ExponatRepository`, `UtilizatorRepository`, `SessionInterface`, `HttpClient`, `LoggerInterface`, `Clock` |
| Clasă abstractă | `PdoRepository`, `Controller` |
| Trait-uri | `AreId` (id cu `private(set)`), `LogeazaNivele` |
| `readonly` | `Request`, `DataIstorica`, `ExponatVedere`, `Pagina`, `HttpResponse`, `Cookie` |
| Property hooks | `Utilizator::$nume/$email/$initiala`, `Exponat::$titlu/$descriere/$estePublicat`, `DataIstorica::$mijloc` |
| Vizibilitate asimetrică | `AreId::$id`, `Utilizator::$parolaHash`, `Exponat::$vizualizari`, `Request::$utilizator` |
| `array_find` / `array_any` / `array_all` | `EpocaClassifier`, `ExponatService`, `CatalogService`, `ImportExportService` |
| Constante tipate | `ElementDublinCore::NAMESPACE_URI`, `SecurityHeaders::CSP` |
