# AgroHub — MVP local

## Pornire
Necesită Docker Engine și Docker Compose v2. Din directorul proiectului:

```bash
docker compose up --build -d
docker compose logs -f app
```
Accesează http://localhost:8080 . Cont demo: `demo@agrohub.ro` / `AgroHub2026!`.
Oprire: `docker compose down`. Resetare date (distructiv): `docker compose down -v`.

## Arhitectură
Nginx → Symfony Controller → Service → Repository (Doctrine DBAL/MySQL) sau Microservice client → catalog HTTP separat. Catalogul este un serviciu PHP independent cu date demonstrative read-only. API: `/api/v1/organizations`, `/api/v1/funding`, `/api/v1/events`. Pentru modificări PHP: `docker compose up -d --build app`. Aspectul folosește clase Tailwind în șabloane; după orice schimbare de șablon sau de `assets/app.css` rulează `python3 bin/build-css` (generează `public/app.css`, fără Node sau CDN) și crește `assets_version` din `config/packages/twig.yaml`.

## Limite MVP
Nu include admin. Autentificare cu un cont demo în memorie, nu înregistrare multi-utilizator. Dashboard salvează înregistrări private (profil, proiecte, servicii, evenimente, mesaje), dar nu sincronizează catalogul public. Mesajele sunt notițe private, nu livrare între utilizatori. Forumul permite postări pe categorii, fără fire de răspuns. Documentele sunt descrieri, nu fișiere. Evenimentele au date și înscrieri locale, nu calendar interactiv; înscrierile repetate nu sunt deduplicate. Statistici: vizualizări pentru organizația demo, fără contacte. Finanțările și organizațiile sunt fictive. Doctrine DBAL, nu ORM. Nu este pregătit pentru producție. Nu există teste end-to-end executate; verifică pornirea în Docker.
