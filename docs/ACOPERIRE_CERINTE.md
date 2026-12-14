# Acoperirea cerințelor proiectului final

Corespondența dintre cerințele din planul proiectului final (secțiunea 1) și implementare.

| # | Cerință | Unde este îndeplinită |
|---|---|---|
| 1 | PHP 8.4+, MySQL/MariaDB, Composer PSR-4, PSR-12, Git | `composer.json` (`App\` → `src/`, `Tests\` → `tests/`), `.php-cs-fixer.dist.php` (`@PER-CS`), migrări MySQL în `migrations/mysql/`. Depozitul Git și istoricul de commit-uri se creează de student (vezi nota de mai jos). |
| 2 | Front controller, rutare cu parametri, MVC, Repository, migrări | `public/index.php`, `src/Http/Router.php` (`{id:int}`), `src/Http/Kernel.php`, controllere în `src/Http/Controller`, șabloane în `templates/`, repository-uri în `src/Repository`, `src/Core/Migrator.php` |
| 3 | POO modern: enum, interfață, abstract/trait, readonly, property hooks / vizibilitate asimetrică, `array_find` etc. | Tabelul din [`ARHITECTURA.md`, secțiunea 7](ARHITECTURA.md) |
| 4 | ≥ 6 tabele cu chei străine, many-to-many, tranzacție, JOIN, paginare, sortare, PDO pregătit | 13 tabele (`migrations/mysql/001_schema.sql`); `exponat_eticheta` (many-to-many); tranzacții în `Database::tranzactie`, `PdoExponatRepository::save`, `ImportExportService::importaJson`; JOIN-uri în `PdoExponatRepository::SELECT_VEDERE`; `Pagina`, `Sortare`; `PdoRepository::ruleaza` |
| 5 | Înregistrare, autentificare, `password_hash`, ≥ 2 roluri, „ține-mă minte”, deconectare | `AuthService`, `AuthController`, `Rol` (vizitator / curator / admin), `Kernel::utilizatorDinSesiune` |
| 6 | PRG, `filter_var`, repopulare, escapare | `Controller::inapoiCuErori` (PRG cu mesaje flash), `Validator` (`filter_var`), șabloane (`e()`) |
| 7 | Încărcare securizată; import/export CSV sau JSON | `UploadService` (MIME din conținut, dimensiune, nume aleatoriu, `storage/`), `ImportExportService` (JSON Dublin Core import/export, CSV export) |
| 8 | API REST ≥ 5 endpoint-uri, token, pagină dinamică prin fetch, API extern prin cURL | `config/routes.php` (14 endpoint-uri `/api/v1`), `TokenService`, `public/assets/timeline.js`, `app.js`, `form.js`; `CurlHttpClient` + `WikipediaService` |
| 9 | CSRF, antete, secrete în `.env`, limitarea încercărilor, jurnal, excepții proprii | `Csrf`, `SecurityHeaders`, `Env`, `RateLimiter`, `FileLogger`, `src/Exception/` |
| 10 | ≥ 15 teste PHPUnit (inclusiv algoritmul), publicare / container | 295 de metode în `tests/`; `Dockerfile`, `docker-compose.yml` |

## Cerințele specifice temei 13

| Cerință | Implementare |
|---|---|
| Entități minime: utilizatori, exponate, epoci, localități, imagini, metadate, comentarii | Toate există, cu CRUD (creare, citire, modificare, ștergere); în plus `etichete`, `exponat_eticheta` și tabelele de securitate |
| Curatorii publică exponatele | Stări `draft` / `publicat`, regula de publicare, panoul `/curator` |
| Vizitatorii comentează | `ComentariuService` (cu limită de 5/minut), modificare și ștergere de către autor |
| Cronologie interactivă | `/cronologie` + `/api/v1/cronologie`, `timeline.js` |
| Căutare după mai multe criterii | `CriteriiCautare` + `PdoExponatRepository::conditii()` |
| Metadate Dublin Core și export JSON | `DublinCoreService`, `ExportController`, `/api/v1/exponate/{id}/dublin-core` |
| Ordonare cronologică cu date aproximative | `DateParser`, `DataIstorica`, `Cronologie::compara()` |

## Livrabilele etapelor

| Etapa | Livrabil | Fișier |
|---|---|---|
| E3 | Diagrama ER, schema BD, scriptul SQL | `docs/ARHITECTURA.md`, `docs/schema.sql` |
| E3 | Diagrama de clase, tabelul rutelor | `docs/ARHITECTURA.md` |
| E4 | Audit OWASP Top 10:2025 | `docs/AUDIT_OWASP.md` |
| E4 | Specificația API-ului și colecția Postman | `docs/API.md`, `docs/postman_collection.json` |
| E5 | Teste, analiză statică, container | `tests/`, `phpstan.neon`, `Dockerfile` |

## Notă despre Git

Planul cere un depozit cu cel puțin 20 de commit-uri distribuite pe parcursul semestrului, iar profesorul verifică istoricul la fiecare etapă.
Acest proiect nu include un istoric Git: depozitul trebuie inițializat și alimentat cu commit-uri reale (`git init`, apoi `git add` / `git commit` pe măsură ce parcurgeți și înțelegeți fiecare parte). O ordine naturală de commit-uri:
infrastructura (`Core`, `Http`) → baza de date (`migrations`, `Repository`) → componenta istorică (`Istorie` + teste) → autentificare → exponate → imagini și metadate → import/export → API → securitate → teste → Docker și documentație.

## Pregătirea pentru susținere

La susținere profesorul alege orice fragment de cod și cere explicații. Fragmentele cel mai probabil alese și locul lor:

| Întrebare probabilă | Unde se găsește răspunsul |
|---|---|
| Cum transformi „sec. XV” într-un interval? | `DateParser::secol()`, `limiteSecol()`; `DateParserTest` |
| Cum ordonezi date aproximative? | `Cronologie::compara()` (perechea început–sfârșit) |
| Cum se alege epoca unui exponat? | `EpocaClassifier::pentru()` |
| De ce nu există SQL injection? | `PdoRepository::ruleaza`, `PdoExponatRepository::conditii`, `Sortare::sql` |
| Cum funcționează „ține-mă minte”? | `AuthService::emiteRemember` / `dinCookieRemember` |
| Cum previi IDOR? | `ExponatService::pentruEditare`, `ExponatPolicy` |
| Unde este tranzacția? | `Database::tranzactie`, `PdoExponatRepository::save`, `ImportExportService::importaJson` |
| Cum validezi o imagine încărcată? | `UploadService::salveaza` |
| Cum se protejează formularele de CSRF? | `Csrf`, `Kernel::verificaCsrf` |
| Ce face un property hook? | `Utilizator::$email`, `Exponat::$titlu`, `DataIstorica::$mijloc` |
