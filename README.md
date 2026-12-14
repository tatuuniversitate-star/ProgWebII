# Muzeul Virtual — arhivă digitală

Proiect final individual la disciplina **Programare Web II** (PHP 8.4+), **Tema 13: Muzeu virtual și arhivă digitală**.
Disciplina conexă: **Istorie**.

Aplicația gestionează exponate cu imagini, epoci și localități. Curatorii le descriu după standardul **Dublin Core** și le publică, iar vizitatorii le comentează.
Utilizatorii au la dispoziție o **cronologie interactivă** și căutare după mai multe criterii. Datele aproximative („sec. XV”, „c. 1450”, „anii 1930”) sunt interpretate ca intervale de ani și ordonate cronologic.

## Cuprins
1. [Funcționalități](#funcționalități)
2. [Cerințe](#cerințe)
3. [Instalare și pornire locală](#instalare-și-pornire-locală)
4. [Conturi demonstrative](#conturi-demonstrative)
5. [Teste și calitatea codului](#teste-și-calitatea-codului)
6. [Rulare în container (Docker)](#rulare-în-container-docker)
7. [Publicare pe un server](#publicare-pe-un-server)
8. [Structura proiectului](#structura-proiectului)
9. [Documentație](#documentație)

## Funcționalități

| Zonă | Ce face |
|---|---|
| **Colecția** | Listă cu căutare după text (titlu, descriere, metadate, etichete, localitate), epocă, localitate, interval de ani, subiect; sortare; paginare; sugestii „live” (fetch) |
| **Cronologie interactivă** | Exponate ordonate cronologic și grupate pe secole; filtrele actualizează lista fără reîncărcare (fetch către API) |
| **Exponat** | Galerie de imagini, datare cu interval, epocă, localitate, etichete, tabel cu metadatele Dublin Core, comentarii |
| **Dublin Core** | Cele 15 elemente; valori implicite din fișa exponatului; export JSON (un exponat sau toată arhiva); import JSON |
| **Localități** | Pagină cu rezumat din Wikipedia (API extern, prin cURL, cu cache) și hartă |
| **Curator** | CRUD exponate, încărcare imagini, metadate, publicare / retragere, import JSON, export CSV și JSON |
| **Administrator** | Utilizatori și roluri, epoci istorice, localități |
| **Cont** | Profil, schimbarea parolei, tokenuri pentru API |
| **API REST v1** | 14 endpoint-uri, autentificare cu token Bearer, coduri de stare corecte |
| **Securitate** | CSRF, antete (CSP strict), limitarea încercărilor, „ține-mă minte” sigur, încărcări securizate, jurnal de securitate |

## Cerințe

- PHP **8.4** sau mai nou (recomandat 8.5) cu extensiile `pdo`, `pdo_mysql` (sau `pdo_sqlite`), `curl`, `mbstring`, `fileinfo`
- **Composer** 2
- **MySQL 8 / MariaDB 10.6+** (pentru dezvoltare rapidă se poate folosi și SQLite, fără server)

## Instalare și pornire locală

```bash
composer install
cp .env.example .env          # apoi editați .env (în Windows: copy .env.example .env)
php bin/migrate.php           # creează tabelele și epocile istorice
php bin/seed.php              # (opțional) conturi și 11 exponate demonstrative
composer serve                # sau: php -S localhost:8000 -t public
```

Deschideți <http://localhost:8000>.

### Baza de date

**SQLite** (implicit în `.env.example`, nu cere server):

```
DB_DSN="sqlite:var/muzeu.sqlite"
```

**MySQL / MariaDB**:

```sql
CREATE DATABASE muzeu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'muzeu_app'@'localhost' IDENTIFIED BY 'o-parola-lunga-si-unica';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES ON muzeu.* TO 'muzeu_app'@'localhost';
```

```
DB_DSN="mysql:host=127.0.0.1;port=3306;dbname=muzeu;charset=utf8mb4"
DB_USER=muzeu_app
DB_PASS=o-parola-lunga-si-unica
```

Pe un server de producție, după migrare, utilizatorului aplicației i se pot retrage drepturile `CREATE, ALTER, DROP, INDEX` (migrările se rulează cu un cont separat).

### Variabile de mediu importante

| Variabilă | Rol |
|---|---|
| `APP_ENV` | `development` / `production` (în producție erorile nu se afișează) |
| `APP_URL` | adresa publică, folosită în identificatorii Dublin Core și la redirecționarea HTTPS |
| `DB_DSN`, `DB_USER`, `DB_PASS` | conexiunea la baza de date |
| `FORCE_HTTPS`, `COOKIE_SECURE`, `TRUST_PROXY` | `true` în producție (vezi comentariile din `.env.example`) |
| `CORS_ORIGINS` | originile permise pentru API (gol = fără CORS) |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_MAX_ATTEMPTS_IP` | pragurile de blocare |
| `UPLOAD_MAX_BYTES`, `UPLOAD_DIR` | limita și directorul imaginilor (în afara `public/`) |
| `WIKIPEDIA_LANG` | `ro` sau `en` |

Fișierul `.env` nu se pune în Git. Variabilele din mediul real (Docker, server) au prioritate.

## Conturi demonstrative

După `php bin/seed.php` (refuzat automat dacă `APP_ENV=production`), parola pentru toate este `Muzeu-Demo-2026`:

| E-mail | Rol |
|---|---|
| `admin@muzeu.test` | administrator |
| `curator@muzeu.test` | curator (proprietarul exponatelor demonstrative) |
| `vizitator@muzeu.test` | vizitator (poate comenta) |

Conturile noi create prin înregistrare sunt întotdeauna **vizitatori**; doar administratorul poate schimba rolul.
Exponatele demonstrative sunt date ilustrative (descrieri scurte, fără imagini); imaginile se încarcă din panoul curatorului.

## Teste și calitatea codului

```bash
composer test        # PHPUnit: teste unitare, de integrare (SQLite în memorie) și funcționale (cereri prin Kernel)
composer cs          # PHP-CS-Fixer (PER-CS / PSR-12)
composer cs-fix      # aplică automat corecturile de stil
composer stan        # PHPStan, nivel 5
composer check       # toate trei
```

Suita are **295 de metode de test** (peste 480 de cazuri cu seturile de date) și acoperă: algoritmul interdisciplinar
(`DateParser`, `Cronologie`, `EpocaClassifier`, `RomanNumeral`), Dublin Core, Repository (căutare, filtre, sortare, paginare, many-to-many, tranzacții),
autentificare (blocare, „ține-mă minte”, rotirea tokenurilor), încărcări, import/export, controlul accesului (matrice de roluri, IDOR, CSRF),
API-ul REST (toate codurile de stare), XSS, injecții SQL și tratarea erorilor.

Aceeași suită poate rula și pe **MySQL/MariaDB**:

```bash
TEST_DB_DSN="mysql:host=127.0.0.1;dbname=muzeu_test;charset=utf8mb4" TEST_DB_USER=root composer test
```

(baza `muzeu_test` se golește la fiecare test, deci nu folosiți o bază cu date reale).

**Postman:** importați `docs/postman_collection.json`, setați `baseUrl` și rulați colecția (20 de cereri cu teste automate).

## Rulare în container (Docker)

```bash
docker compose up --build
```

Aplicația pornește pe <http://localhost:8080>, cu MariaDB; migrările se rulează automat. Opțional, `docker compose exec app php bin/seed.php` (doar cu `APP_ENV` diferit de `production`).
Imaginile, baza de date și jurnalele sunt în volume. Parolele din `docker-compose.yml` sunt exemple: schimbați-le înainte de orice publicare.

## Publicare pe un server

1. `composer install --no-dev --optimize-autoloader`
2. Rădăcina web (DocumentRoot / `root`) = directorul `public/`; restul proiectului rămâne în afara ei.
3. `.env` cu `APP_ENV=production`, `APP_URL=https://…`, `FORCE_HTTPS=true`, `COOKIE_SECURE=true`, parole reale pentru baza de date.
4. `php bin/migrate.php`
5. Drepturi de scriere pentru serverul web doar pe `var/` și `storage/uploads/`.
6. Certificat TLS (de exemplu Let's Encrypt). Pe Apache este necesar `mod_rewrite` (`public/.htaccess` este inclus).
7. Pe Nginx: `try_files $uri /index.php$is_args$args;` și transmiterea antetului `Authorization` către PHP-FPM (`fastcgi_param HTTP_AUTHORIZATION $http_authorization;`).

## Structura proiectului

```
bin/            migrate.php, seed.php, rute.php (tabelul rutelor)
config/         routes.php (toate rutele, cu nivelul de acces)
docker/         configurare Apache/PHP și script de pornire pentru container
docs/           audit OWASP, API, arhitectură (ER, clase, rute), colecția Postman, schema SQL
migrations/     scripturi SQL pentru MySQL și SQLite
public/         index.php (front controller), .htaccess, assets/ (CSS, JS)
src/
  Core/         configurare, container, validare, view, CSRF, jurnal, migrări
  Domain/       entități, enum-uri, obiecte-valoare
  Exception/    excepții proprii
  Http/         Kernel, Router, Request/Response, sesiuni, controllere web și API
  Istorie/      DateParser, DataIstorica, Cronologie, EpocaClassifier, RomanNumeral
  Repository/   interfețe și implementări PDO
  Service/      logica de business
storage/uploads/  imaginile încărcate (în afara webroot)
templates/      șabloane PHP
tests/          Unit, Integration, Functional, Support
var/            jurnale și baza SQLite (necomise în Git)
```

## Documentație

- [`docs/ARHITECTURA.md`](docs/ARHITECTURA.md): straturi, diagrama ER, diagrama de clase, tabelul rutelor, componenta istorică, maparea Dublin Core
- [`docs/AUDIT_OWASP.md`](docs/AUDIT_OWASP.md): auditul OWASP Top 10:2025 (A01–A10), cu fișierele și testele aferente
- [`docs/API.md`](docs/API.md): specificația API-ului REST
- [`docs/ACOPERIRE_CERINTE.md`](docs/ACOPERIRE_CERINTE.md): fiecare cerință a proiectului → unde este implementată
- [`docs/schema.sql`](docs/schema.sql): scriptul SQL complet
