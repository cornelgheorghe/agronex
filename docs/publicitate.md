# Publicitate, SEO și măsurarea traficului

## Spațiile de reclamă

Paginile au spații rezervate în mărimile standard IAB, pe care le cer agențiile și rețelele de publicitate:

| Spațiu | Mărime |
|---|---|
| `billboard` | 970 × 250 (pe telefon 320 × 100) |
| `leaderboard` | 728 × 90 (pe telefon 320 × 100) |
| `mpu` | 300 × 250 |
| `halfpage` | 300 × 600, lângă conținut, rămâne pe ecran la derulare (pe telefon 300 × 250, sub conținut) |
| `native` | articol sponsorizat, pe toată lățimea |

Unde sunt:

| Pagina | Zone (de sus în jos) |
|---|---|
| Acasă | billboard sub bara de module · native după APIA · billboard după Fonduri · leaderboard după Piață · halfpage lângă evenimente (4 evenimente pe două coloane) · leaderboard la final |
| /apia | billboard · native după calculator · leaderboard după cuantumuri · leaderboard la final |
| /piata | billboard · leaderboard între prețuri și meteo · leaderboard la final |
| /finantari | billboard · leaderboard după listă · native înainte de știri · leaderboard la final |
| /evenimente | billboard · halfpage în coloana din dreapta, lângă agendă · native după a doua lună |
| /cautare | leaderboard deasupra rezultatelor · leaderboard după ele (doar când există rezultate) |
| /anunturi, /fermier-info | leaderboard deasupra filtrelor · halfpage în coloana din dreapta |
| pagina unui anunț sau a unei informații | mpu sub caseta de contact |
| /articole, o categorie, o etichetă | leaderboard deasupra listei · mpu în coloana din dreapta |
| pagina unui articol | native după primul paragraf · native după al patrulea (la textele scurte, la final) · native la sfârșit · mpu în coloana din dreapta |

Reclamele stau câte una pe rând, niciodată mai multe alăturate. Paginile de cont și cele legale (confidențialitate, cookie-uri) nu au reclame.

Fiecare spațiu are mărimea rezervată dinainte, ca pagina să nu „sară” când se încarcă reclama (contează și pentru
Google: Core Web Vitals, CLS). Șablonul unui spațiu: `templates/_ad.html.twig`.

Ce se afișează depinde de `ADS_MODE`, în `.env.local` pe server:

- `off` (implicit): niciun spațiu, pagina arată ca fără reclame;
- `placeholders`: spații goale, marcate „Publicitate” și mărimea, ca să arăți unui client cum ar arăta;
- `direct`: reclamele vândute direct, administrate din site (mai jos).

## Reclame vândute direct (`ADS_MODE=direct`)

**Instalare (o singură dată):**
1. phpMyAdmin → SQL → conținutul `infra/migrations/2026-12-14_ads.sql` (tabelele `ads` și `ad_stats`).
2. cPanel → File Manager → `/home/fdjucanz/agronex/.env.local` → linia `ADS_MODE=direct` (în locul celei vechi, dacă
   există). Nu e nevoie de deploy: valoarea se citește din `.env.local` la fiecare cerere.

**Folosire:** Contul meu → **Reclame** (`/admin/reclame`, doar `ROLE_SUPER_ADMIN`):
- **Campanie nouă**: numele campaniei, clientul, formatul, imaginea (și, opțional, varianta pentru telefon), linkul,
  paginile (nimic bifat = toate), perioada (inclusiv ultima zi), ponderea și „Activă”.
- Imaginile se verifică la încărcare: JPG, PNG, GIF sau WebP, cel mult 1 MB, în proporțiile formatului și cel puțin
  la mărimea lui (dublul e binevenit). Stau în `~/agronex/var/data/uploads/ads/` (de inclus în backup) și sunt servite
  prin `/reclama/<nume>`.
- **Raport**: afișările și clicurile pe zile, cu buton de tipărire / salvare PDF, de trimis clientului.
- Mai multe campanii pe același format și aceeași pagină se rotesc, după pondere; aceeași campanie nu apare de două
  ori pe o pagină.

**Cum se numără:** o afișare la fiecare pagină pe care apare reclama, un clic la fiecare trecere prin `/r/<id>` (linkul
reclamei, marcat `rel="sponsored"`). Nu se numără roboții, previzualizările de linkuri, preîncărcările și
administratorii site-ului (`ROLE_ADMIN` și `ROLE_SUPER_ADMIN`). Nu se păstrează nimic despre vizitatori, deci reclamele
nu au nevoie de acordul pentru cookie-uri.

**Spațiile goale:** `halfpage` și `mpu` arată reclama AgroNex „Promovează-ți afacerea”, cu link spre `/publicitate`
(pagina de ofertă pentru clienți); `billboard`, `leaderboard` și `native` nu ocupă loc când nu au campanie.

Pentru Google AdSense sau Ad Manager ar trebui un mod nou și un banner de consimțământ certificat de Google (TCF v2.2).

## SEO

- Fiecare pagină are un singur `<h1>`, titlu și descriere proprii (blocurile `title` și `description` din șablon),
  adresă canonică pe `https://agronex.ro` și etichete Open Graph pentru distribuirea pe rețele.
- Prima pagină declară site-ul și organizația în JSON-LD (schema.org).
- Știrile, apelurile și evenimentele sunt în HTML, nu încărcate din JavaScript: Google le vede direct.
- Articolele au date structurate `NewsArticle`, sunt în `sitemap.xml` (anunțat în `robots.txt`) și au URL cu titlul
  (vezi [articole.md](articole.md)).

## SATI (BRAT)

Auditul SATI cere înscrierea la BRAT și un script de măsurare pe toate paginile; scriptul și sigla „Trafic auditat”
se adaugă după înscriere, împreună cu bannerul de consimțământ.

## Fonturi și stiluri

Textul și titlurile folosesc Inter (licență SIL OFL, `public/fonts/OFL-Inter.txt`), găzduit pe site, nu încărcat de la
Google. Stilurile sunt generate din șabloane cu `python3 bin/build-css` (în `public/app.css`); după o schimbare de aspect,
rulează comanda și crește `assets_version` în `config/packages/twig.yaml`.
