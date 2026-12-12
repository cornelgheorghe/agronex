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

Reclamele stau câte una pe rând, niciodată mai multe alăturate. Paginile de cont și cele legale (confidențialitate, cookie-uri) nu au reclame.

Fiecare spațiu are mărimea rezervată dinainte, ca pagina să nu „sară” când se încarcă reclama (contează și pentru
Google: Core Web Vitals, CLS). Șablonul unui spațiu: `templates/_ad.html.twig`.

Ce se afișează depinde de `ADS_MODE`, în `.env.local` pe server:

- `off` (implicit): niciun spațiu, pagina arată ca fără reclame;
- `placeholders`: spații goale, marcate „Publicitate” și mărimea, ca să arăți unui client cum ar arăta.

Când alegem rețeaua (Google Ad Manager, AdSense sau vânzare directă), adăugăm un mod nou care pune codul ei în
aceleași spații. Înainte de reclame personalizate e nevoie de un banner de consimțământ pentru cookie (GDPR, TCF v2.2).

## SEO

- Fiecare pagină are un singur `<h1>`, titlu și descriere proprii (blocurile `title` și `description` din șablon),
  adresă canonică pe `https://agronex.ro` și etichete Open Graph pentru distribuirea pe rețele.
- Prima pagină declară site-ul și organizația în JSON-LD (schema.org).
- Știrile, apelurile și evenimentele sunt în HTML, nu încărcate din JavaScript: Google le vede direct.

## SATI (BRAT)

Auditul SATI cere înscrierea la BRAT și un script de măsurare pe toate paginile; scriptul și sigla „Trafic auditat”
se adaugă după înscriere, împreună cu bannerul de consimțământ.

## Fonturi și stiluri

Textul și titlurile folosesc Inter (licență SIL OFL, `public/fonts/OFL-Inter.txt`), găzduit pe site, nu încărcat de la
Google. Stilurile sunt generate din șabloane cu `python3 bin/build-css` (în `public/app.css`); după o schimbare de aspect,
rulează comanda și crește `assets_version` în `config/packages/twig.yaml`.
