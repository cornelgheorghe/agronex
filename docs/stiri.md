# Finanțări: apeluri, știri și programe

Pagina **/finantari** are trei secțiuni, toate actualizate automat o dată pe oră din surse oficiale:

1. **Apeluri de finanțare pentru agricultură**, cu stare (deschis / în curând / închis), termen, buget, beneficiari
   și link la ghidul solicitantului, plus **programele** din care se lansează (PS PAC 2023-2027, PNDR, PAP,
   INVESTALIM, Programul Apicol, Programul Vitivinicol, AGRIP). Sursa: portalul guvernamental
   [oportunitati-ue.gov.ro](https://oportunitati-ue.gov.ro) (MIPE), prin API-ul său public și paginile fiecărui
   apel/program. Comanda: `app:funding:fetch`.
2. **Știri**, de la trei surse (comanda `app:news:fetch`):

| Sursă | De unde | Cum |
|---|---|---|
| **APIA** | apia.org.ro: comunicate de presă și noutăți | sitemap-ul public al site-ului (RSS-ul și API-ul APIA sunt dezactivate); fiecare pagină nouă e citită o singură dată pentru titlu, rezumat, dată și text |
| **MADR** | madr.ro: comunicate | feed-ul RSS oficial |
| **Fonduri UE (MIPE)** | mfe.gov.ro: „Ultimele apeluri” (toate programele) și „Anunțuri AMPDD” (Programul Dezvoltare Durabilă) | API-ul public WordPress al site-ului; listele zilnice de plăți sunt omise |

Fiecare știre nouă devine imediat un **articol AgroNex**, cu textul complet, sursa și link spre original (vezi
[articole.md](articole.md)). Același anunț publicat și de MADR, și de APIA apare o singură dată. Înregistrările din
tabelul `news_items` mai vechi de ~13 luni se șterg automat; articolele rămân.

Apelurile gestionate direct de Comisia Europeană (de exemplu AGRIP) nu apar în listă: pe portal ele trimit doar spre
site-ul Comisiei, fără termene. Apelurile regionale pentru primării (Programe Regionale) sunt omise intenționat.

AFIR (afir.ro) nu poate fi citit direct: site-ul are protecție Cloudflare care blochează orice acces automat. Apelurile AFIR (DR-uri) apar
totuși, prin portalul oportunitati-ue.gov.ro, cu link la pagina AFIR a fiecărui ghid.

## Instalare pe server (o singură dată)

1. **phpMyAdmin → SQL:** rulează `infra/migrations/2026-12-12_news.sql` (tabelul `news_items`),
   `infra/migrations/2026-12-12b_funding.sql` (tabelele `funding_programs` și `funding_calls`) și
   `infra/migrations/2026-12-12c_events.sql` (tabelul `portal_events`, pentru pagina /evenimente).
2. **Deploy** din cPanel → Git Version Control (Update from Remote, apoi Deploy HEAD Commit).
3. **Prima încărcare, de probă:** în cPanel → Cron Jobs adaugă temporar comanda de mai jos la „Once Per Minute”,
   așteaptă un minut, verifică paginile /finantari și /evenimente, apoi schimbă frecvența la „Once Per Hour” (minutul 17, de exemplu):

   ```
   /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:news:fetch --no-debug -v >> /home/fdjucanz/agronex/var/news-cron.log 2>&1; /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:funding:fetch --no-debug -v >> /home/fdjucanz/agronex/var/news-cron.log 2>&1; /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:events:fetch --no-debug -v >> /home/fdjucanz/agronex/var/news-cron.log 2>&1; /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:market:fetch --no-debug -v >> /home/fdjucanz/agronex/var/news-cron.log 2>&1
   ```

   (O singură linie de cron, cu cele patru comenzi despărțite de `;`, ca fiecare să ruleze și dacă una dă eroare.)

   Dacă celelalte cron-uri folosesc altă cale de PHP (de exemplu `/opt/cpanel/ea-php83/root/usr/bin/php`), folosește-o
   pe aceea: trebuie să fie PHP 8.4 (cerut de Symfony 8.1). Mediul (`APP_ENV=prod`) vine din `.env.local`, ca pentru site.
   Logul e scris direct în `var/` (folderul `var/log` nu există pe server; dacă folderul din redirecționare lipsește,
   comanda nici nu pornește).

La prima rulare portalul de finanțări aduce programele și primele 30 de apeluri, restul la rularea următoare; fiecare
pagină de apel e recitită doar când portalul o modifică. APIA aduce la prima rulare 10 comunicate; restul (până la ultimele 12 comunicate și 12 noutăți) vin la rulările
următoare, ca să nu încărcăm site-ul APIA cu multe cereri deodată.

## Dacă o sursă nu mai merge

- Pagina rămâne funcțională: arată ultimele știri salvate. Fiecare rulare scrie în `var/news-cron.log`
  câte o linie pe sursă („apia: 3 new” sau mesajul de eroare).
- **Eroare de certificat SSL la APIA sau MADR:** cele două site-uri nu trimit certificatul intermediar, așa că acesta
  este inclus în `config/certs/news-ca.pem`. Dacă își schimbă emitentul certificatului, fișierul trebuie actualizat
  cu noul certificat intermediar (adresa lui apare în certificatul site-ului, la „CA Issuers”).
- **„403” / „WAF Forbidden”:** site-ul sursei a blocat serverul. Se poate verifica manual rulând comanda din consolă
  cu `-v`, care afișează rezultatul fiecărei surse.

## Prețuri, curs și vreme (pagina /piata și homepage)

`app:market:fetch` (în aceeași linie de cron) aduce trei lucruri și le salvează în `var/data/market.json`,
fără bază de date:

- **Prețuri cereale și oleaginoase:** Comisia Europeană, Agri-food Data Portal
  (`ec.europa.eu/agrifood/api`, prețurile raportate de România, săptămânal). Datele Comisiei se pot refolosi
  cu citarea sursei, care apare sub tabel.
- **Cursul euro:** Banca Centrală Europeană (`data-api.ecb.europa.eu`, cursul de referință zilnic).
- **Vremea și umiditatea solului** pentru cinci regiuni: Open-Meteo (`api.open-meteo.com`), licență CC BY 4.0,
  atribuirea apare sub widget. **Atenție:** varianta gratuită a Open-Meteo este doar pentru uz necomercial.
  Când pornesc reclamele (vezi `publicitate.md`), site-ul devine comercial și trebuie un abonament API Open-Meteo
  sau altă sursă de prognoză.

Toate cererile pleacă de pe server; browserul vizitatorului nu contactează niciun serviciu extern. Dacă o sursă
nu răspunde, rămân valorile salvate: prețurile cel mult 21 de zile, cursul 7 zile, vremea 12 ore. După aceea,
căsuțele respective dispar de pe pagină, în loc să arate date vechi.

Sumele pe hectar APIA (calculatorul și pagina /apia) nu vin dintr-un cron: sunt în `config/apia.yaml`, cu actul
oficial din care provin. La o campanie nouă se actualizează fișierul.
