# Publicitate, SEO și măsurarea traficului

## Spațiile de reclamă

Paginile au spații rezervate în mărimile standard IAB, pe care le cer agențiile și rețelele de publicitate:

| Spațiu | Mărime | Unde |
|---|---|---|
| `billboard` | 970 × 250 (pe telefon 320 × 100) | sus, sub meniu |
| `mpu` | 300 × 250 | coloana din dreapta (pe telefon, între secțiuni) |
| `native` | articol sponsorizat | între programe și organizații |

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

## Fontul titlurilor

Source Serif 4 (licență SIL OFL, `public/fonts/OFL-SourceSerif4.txt`), găzduit pe site, nu încărcat de la Google:
doar literele folosite în română, 48 KB. Textul folosește fontul sistemului (fără descărcare).
După o schimbare de aspect, rulează `python3 bin/build-css` și crește `assets_version` în `config/packages/twig.yaml`.
