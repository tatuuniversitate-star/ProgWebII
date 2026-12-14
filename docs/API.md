# API REST v1

Baza: `/api/v1`. Format: JSON (UTF-8). Autentificare: `Authorization: Bearer <token>`. API-ul nu folosește cookie-uri, deci nu cere token CSRF.

## Obținerea unui token

```bash
curl -s -X POST http://localhost:8000/api/v1/autentificare \
  -H 'Content-Type: application/json' \
  -d '{"email":"curator@muzeu.test","parola":"Muzeu-Demo-2026"}'
```

```json
{ "token": "mv_…", "tip": "Bearer", "expira_la": "2026-07-15T12:00:00+00:00",
  "utilizator": { "id": 2, "nume": "Curator Demo", "rol": "curator" } }
```

Tokenul se poate genera și din pagina **Contul meu**. Se păstrează doar hash-ul lui în baza de date.

## Endpoint-uri

| Metodă | Cale | Acces | Coduri de stare | Descriere |
|---|---|---|---|---|
| POST | `/autentificare` | public | 200, 401, 422, 429 | Schimbă e-mail + parolă cu un token Bearer |
| GET | `/exponate` | public | 200 | Listă paginată; filtre: `q`, `epoca`, `localitate`, `de_la`, `pana_la`, `eticheta`, `sortare`, `pagina`, `pe_pagina` (max. 50) |
| GET | `/exponate/{id}` | public* | 200, 404 | Detalii, cu imagini |
| POST | `/exponate` | curator | 201 (+`Location`), 400, 401, 403, 422 | Creează un exponat |
| PATCH | `/exponate/{id}` | curator (proprietar) / admin | 200, 400, 401, 403, 404, 422 | Actualizare parțială |
| DELETE | `/exponate/{id}` | curator (proprietar) / admin | 204, 401, 403, 404 | Șterge exponatul și imaginile |
| GET | `/exponate/{id}/dublin-core` | public* | 200, 404 | Înregistrarea Dublin Core (JSON cu `@context`) |
| GET | `/exponate/{id}/comentarii` | public* | 200, 404 | Comentariile exponatului |
| POST | `/exponate/{id}/comentarii` | autentificat | 201, 401, 404, 422, 429 | Adaugă un comentariu (max. 5/minut) |
| GET | `/epoci` | public | 200 | Epocile, cu numărul de exponate publicate |
| GET | `/localitati` | public | 200 | Localitățile |
| GET | `/cronologie` | public | 200 | Exponate ordonate cronologic, grupate pe secole; filtre ca la listă + `ordine=asc\|desc` |
| GET | `/cronologie/interpretare?data=sec. XV` | public | 200 | Cum este înțeleasă o dată scrisă liber (interval, precizie, epocă) |
| GET | `/cautare/sugestii?q=…` | public | 200 | Sugestii de titluri (min. 2 caractere) |

\* Exponatele ciornă sunt vizibile doar autorului și administratorilor (cu token); pentru ceilalți răspunsul este `404`.

## Corpul pentru creare / actualizare

```json
{
  "titlu": "Fibulă de bronz",
  "descriere": "Fibulă în formă de arc, descrisă în detaliu (minimum 10 caractere).",
  "data": "sec. II",
  "epoca_id": 2,
  "localitate_id": 3,
  "etichete": ["bronz", "roman"],
  "stare": "publicat"
}
```

`data` poate fi: `sec. XV`, `secolul al XV-lea`, `sfârșitul sec. XV`, `sec. XV-XVI`, `c. 1450`, `1450-1500`, `anii 1930`, `mil. II î.Hr.`, `27 august 1991`. Dacă `epoca_id` lipsește, epoca se deduce din dată; dacă este trimis, trebuie să se suprapună cu data.

## Format de eroare

```json
{ "eroare": { "cod": 422, "mesaj": "Datele trimise nu sunt valide.", "detalii": { "data": "Data nu este recunoscută. …" } } }
```

| Cod | Când |
|---|---|
| 400 | Corp JSON invalid |
| 401 | Token lipsă, invalid sau expirat (`WWW-Authenticate: Bearer`) |
| 403 | Rol insuficient sau obiect străin |
| 404 | Resursă inexistentă sau ciornă străină |
| 405 | Metodă nepermisă (`Allow: …`) |
| 422 | Validare eșuată, cu `detalii` pe câmpuri |
| 429 | Prea multe încercări (`Retry-After: <secunde>`) |
| 500 | Eroare internă, cu `referinta` din jurnal |

## CORS

Implicit dezactivat. Originile permise se declară în `.env` (`CORS_ORIGINS=https://client.exemplu`). Se acceptă `OPTIONS` pentru preflight.

## Colecția Postman

`docs/postman_collection.json` conține 20 de cereri cu teste automate (cod de stare, structura răspunsului, salvarea tokenului și a ID-ului creat). Importați fișierul în Postman, setați variabila `baseUrl` și rulați colecția cu **Collection Runner**.
