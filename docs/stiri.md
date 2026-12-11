# Știri Finanțări & APIA

Pagina **/finantari** afișează ultimele comunicate oficiale de la trei surse, adunate automat o dată pe oră:

| Sursă | De unde | Cum |
|---|---|---|
| **APIA** | apia.org.ro: comunicate de presă și noutăți | sitemap-ul public al site-ului (RSS-ul și API-ul APIA sunt dezactivate); fiecare pagină nouă e citită o singură dată pentru titlu, rezumat și dată |
| **MADR** | madr.ro: comunicate | feed-ul RSS oficial |
| **Fonduri UE (MIPE)** | mfe.gov.ro: „Ultimele apeluri” (toate programele) și „Anunțuri AMPDD” (Programul Dezvoltare Durabilă) | API-ul public WordPress al site-ului; listele zilnice de plăți sunt omise |

Păstrăm doar titlul, un rezumat scurt și linkul. Textul complet se deschide pe site-ul sursei. Același anunț publicat
și de MADR, și de APIA apare o singură dată. Știrile mai vechi de ~13 luni se șterg automat.

AFIR (afir.ro) nu poate fi inclus: site-ul are protecție Cloudflare care blochează orice acces automat.

## Instalare pe server (o singură dată)

1. **phpMyAdmin → SQL:** rulează `infra/migrations/2026-12-12_news.sql` (creează tabelul `news_items`).
2. **Deploy** din cPanel → Git Version Control (Update from Remote, apoi Deploy HEAD Commit).
3. **Prima încărcare, de probă:** în cPanel → Cron Jobs adaugă temporar comanda de mai jos la „Once Per Minute”,
   așteaptă un minut, verifică pagina /finantari, apoi schimbă frecvența la „Once Per Hour” (minutul 17, de exemplu):

   ```
   /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:news:fetch --no-debug >/dev/null 2>>/home/fdjucanz/agronex/var/log/news-cron.log
   ```

   Dacă celelalte cron-uri folosesc altă cale de PHP (de exemplu `/opt/cpanel/ea-php83/root/usr/bin/php`), folosește-o
   pe aceea: trebuie să fie PHP 8.3. Mediul (`APP_ENV=prod`) vine din `.env.local`, ca pentru site.

La prima rulare APIA aduce 10 comunicate; restul (până la ultimele 12 comunicate și 12 noutăți) vin la rulările
următoare, ca să nu încărcăm site-ul APIA cu multe cereri deodată.

## Dacă o sursă nu mai merge

- Pagina rămâne funcțională: arată ultimele știri salvate. Eroarea apare în `var/log/news-cron.log`
  (o linie „apia: …” / „madr: …” / „mipe: …”).
- **Eroare de certificat SSL la APIA sau MADR:** cele două site-uri nu trimit certificatul intermediar, așa că acesta
  este inclus în `config/certs/news-ca.pem`. Dacă își schimbă emitentul certificatului, fișierul trebuie actualizat
  cu noul certificat intermediar (adresa lui apare în certificatul site-ului, la „CA Issuers”).
- **„403” / „WAF Forbidden”:** site-ul sursei a blocat serverul. Se poate verifica manual rulând comanda din consolă
  cu `-v`, care afișează rezultatul fiecărei surse.
