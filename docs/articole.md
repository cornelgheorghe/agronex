# Articole, categorii și etichete

Secțiunea **Articole** (`/articole`) are comunicatele oficiale publicate integral pe AgroNex și articolele scrise de redacție.

## De unde vin

La fiecare preluare a știrilor (cron, din oră în oră: `app:news:fetch`, vezi [stiri.md](stiri.md)), fiecare comunicat
nou de la **APIA**, **MADR** și **Fonduri UE (MIPE)** devine imediat un articol publicat:

- **Textul**: cel publicat de instituție, curățat. Rămân paragrafele, subtitlurile, listele, tabelele și linkurile
  (făcute absolute). Se scot scripturile, stilurile, meniurile și pozele, ale căror drepturi nu le avem.
  APIA: widgetul de conținut al paginii; MADR: descrierea din RSS (pentru comunicatele vechi, corpul paginii);
  MIPE: conținutul postării din API-ul WordPress.
- **Sursa**: numele instituției și linkul spre original, sub text și în datele pentru Google (`isBasedOn`).
- **Categoria** și **etichetele**: după liste fixe de cuvinte (`src/Articles/Topics.php`), fără AI, deci același text
  primește mereu aceleași categorii, iar fiecare etichetă se poate verifica în text. Cel mult 6 etichete;
  APIA și MADR devin etichete doar când apar în titlu.
- **„Pe scurt”**: frazele care spun până când, câți bani, cine poate cere și unde, plus actele normative numite.
  Sunt citate cuvânt cu cuvânt din text (`src/Articles/KeyFacts.php`); nu se rescrie și nu se inventează nimic.
- **Ilustrația**: desenul AgroNex al categoriei (`/ilustratii/<categorie>.svg`).

Același comunicat publicat de MADR și de APIA devine un singur articol, după titlu. Un articol nu se preia de două ori,
deci modificările redacției rămân. Când sursa publică doar câteva rânduri (de exemplu, un anunț MIPE cu un PDF),
articolul arată rezumatul și spune că detaliile sunt în documentele de pe site-ul instituției.

Categorii: Plăți & APIA, Fonduri europene, Zootehnie, Culturi & sol, Piață & produse, Legislație, Politici agricole.

## Instalare (o singură dată)

1. phpMyAdmin → SQL → conținutul `infra/migrations/2026-12-15_articles.sql` (tabelele `articles`, `tags`, `article_tags`).
2. Deploy.
3. cPanel → Terminal: `cd ~/agronex && php bin/console app:articles:import` creează articolele comunicatelor salvate
   deja (citește din nou textul complet al fiecăruia, cel mult 60 de pagini o dată; se poate rula de mai multe ori).
   Fără această comandă, preluarea orară completează câte 5 pe oră.

## Redacția (Contul meu → Articole, `/admin/articole`, doar `ROLE_SUPER_ADMIN`)

- **Ascunde / Publică**: articolul dispare de pe site sau revine.
- **Șterge**: un comunicat preluat rămâne ca marcaj gol, ca să nu fie preluat din nou; un articol propriu se șterge de tot.
- **Modifică** un comunicat: titlul, categoria, etichetele, data și **nota redacției**, care apare deasupra textului,
  marcată „Nota redacției AgroNex”. Textul instituției nu se modifică. Nota scrisă de tine face articolul unic pentru
  Google: comunicatul în sine există și pe site-ul instituției.
- **Articol nou**: scris de la zero, semnat „Redacția AgroNex”. În caseta de text, un rând gol începe un paragraf,
  `## ` un subtitlu, `### ` un subtitlu mic, rândurile care încep cu `- ` fac o listă; `**îngroșat**` și
  `[text](https://adresa)` pentru linkuri.

Pe pagina unui articol, cât ești autentificat ca super admin, apare bara „Redacție” cu Modifică și Ascunde.

## Pe pagina articolului

Bara de progres a lecturii, distribuire (Facebook, WhatsApp, email, copiere link: doar linkuri, fără scripturi ale
rețelelor sociale), timpul de citire, mini-calculatorul APIA cu cuantumurile din `config/apia.yaml`, articole
recomandate (aceleași etichete, apoi aceeași categorie) și reclamele: trei spații „Articol sponsorizat” în text
(după primul paragraf, după al patrulea sau la final, și la sfârșit) și un MPU în coloana din dreapta
(vezi [publicitate.md](publicitate.md)).

Pentru Google: `sitemap.xml` cu toate articolele, `robots.txt`, date structurate `NewsArticle`, URL-uri cu titlul
(`/articole/<id>-<titlu>`; un titlu schimbat redirecționează 301 la noul URL).
