# GDPR și cookie-uri

## Ce trebuie făcut pe server

1. **Datele operatorului**, adică ale celui care răspunde de datele personale. Apar în Politica de confidențialitate;
   până le completezi, pagina arată „[de completat]” cu roșu. Site-ul e administrat de o persoană fizică, deci sunt
   obligatorii doar numele și un email de contact (GDPR art. 13 cere identitatea și datele de contact, nu adresa
   de domiciliu). În `.env.local`, lângă celelalte setări:

   ```
   OPERATOR_NAME="Prenume Nume"
   OPERATOR_EMAIL="date@agronex.ro"
   ```

   Pentru email e bine o adresă separată (de exemplu `date@agronex.ro` sau `contact@agronex.ro`), pe care o citești.
   Dacă înființezi mai târziu un PFA sau o firmă, adaugi și `OPERATOR_CUI="…"` și `OPERATOR_ADDRESS="sediul …"`,
   iar `OPERATOR_NAME` devine numele PFA-ului sau al firmei; politica le afișează automat.
   După modificare: `php bin/console cache:clear --env=prod` (sau șterge `var/cache/prod`).

2. **Curățenia zilnică**: un cron nou în cPanel, o dată pe zi (de exemplu la 3:30):

   ```
   30 3 * * * /usr/local/bin/php /home/fdjucanz/agronex/bin/console app:privacy:cleanup --no-debug >/dev/null 2>&1
   ```

   Șterge linkurile din emailuri și înscrierile neconfirmate mai vechi de 7 zile, încercările greșite de
   autentificare mai vechi de o zi, jurnalul de securitate (`auth_events`) mai vechi de 90 de zile, anunțurile expirate
   și postările închise sau ascunse de peste 6 luni și pozele rămase fără postare, cum promite politica.

## Ce mai trebuie verificat (o singură dată)

- La Hostico: contractul de prelucrare a datelor (DPA; de obicei e în termenii lor), unde sunt serverele (UE)
  și cât timp păstrează jurnalele de acces. Politica spune „perioada scurtă stabilită de furnizorul de găzduire”
  și că datele nu ies din Spațiul Economic European, în afară de autentificarea Google/Facebook.
- Dacă emailurile pleacă prin alt furnizor decât Hostico, el e tot „furnizor de găzduire și de email”, dar trebuie
  să fie în UE sau cu garanții de transfer.
- Ca persoană fizică cu un site mic, nu ai nevoie de responsabil cu protecția datelor (DPO) și nici de registrul complet al
  prelucrărilor, cât timp nu prelucrezi date sensibile și nu monitorizezi oameni pe scară largă. Când pornesc
  reclamele personalizate, merită revăzut.

## Cereri de la utilizatori (pe email)

Răspunzi în cel mult o lună. Cererea trebuie să vină de pe adresa contului, sau ceri o confirmare de pe ea.
Găsești contul după email (`users.email`; pentru conturile doar Google/Facebook, și `user_identities.email`):

```sql
SELECT id, email, name, created_at, last_login_at FROM users WHERE email = 'adresa@exemplu.ro';
SELECT user_id, provider, email FROM user_identities WHERE email = 'adresa@exemplu.ro';
```

**Copie a datelor** (acces, portabilitate): exportă rezultatul acestor interogări (phpMyAdmin → Export → JSON
sau CSV) și trimite-l ca atașament:

```sql
SELECT id, email, name, avatar_url, created_at, last_login_at FROM users WHERE id = 123;
SELECT provider, email, created_at, last_login_at FROM user_identities WHERE user_id = 123;
SELECT kind, title, body, created_at FROM entries WHERE owner = '123';
SELECT event, method, detail, ip, user_agent, created_at FROM auth_events WHERE user_id = 123;
SELECT id, kind, deal, category, county, locality, title, body, price, currency, price_unit, contact_name, phone, show_email, status, views, created_at, updated_at, expires_at FROM posts WHERE user_id = 123;
```

Pozele postărilor sunt fișiere în `~/agronex/var/data/uploads/posts/`: numele lor sunt în
`SELECT ph.file FROM post_photos ph JOIN posts p ON p.id = ph.post_id WHERE p.user_id = 123;` (fișierul `<nume>.jpg`,
în dosarul cu primele două caractere ale numelui).

**Ștergerea contului**: identitățile Google/Facebook, linkurile din emailuri, jurnalul de securitate și postările
contului (anunțuri, Fermier Info, cu tot cu poze) se șterg odată cu contul; fișierele pozelor le șterge curățenia
zilnică din noaptea următoare.

```sql
DELETE FROM entries WHERE owner = '123';           -- sau, dacă vrea să rămână textele:
-- UPDATE entries SET owner = 'sters' WHERE owner = '123';
DELETE FROM login_attempts WHERE email = 'adresa@exemplu.ro';
DELETE FROM email_tokens WHERE email = 'adresa@exemplu.ro';
DELETE FROM users WHERE id = 123;
```

**Corectare**: `UPDATE users SET name = '…' WHERE id = 123;`

Păstrează o evidență simplă a cererilor (data, ce s-a cerut, ce ai făcut, când ai răspuns), fără date în plus.

## Bannerul de cookie-uri

`templates/_consent.html.twig`, inclus pe toate paginile. Apare până când vizitatorul alege și se poate redeschide
din subsol („Setări cookie-uri”) sau din Politica de cookie-uri. „Refuz” e la fel de vizibil ca „Accept”, cum cer
ANSPDCP și ghidurile europene. Fără JavaScript nu apare (atunci nici scripturile opționale nu pot rula).

Alegerea se păstrează 6 luni în cookie-ul `agronex_consent`, de forma `v1.s1.m0` (statistici da, publicitate nu).
Orice script opțional adăugat de acum (SATI, Google Analytics, reclame) **trebuie** să pornească doar cu acord:

```html
<script>
  function startStats() { /* aici se încarcă scriptul SATI sau de statistici */ }
  if (window.agronexConsent && window.agronexConsent.statistics) startStats();
  document.addEventListener('agronex:consent', function (e) { if (e.detail.statistics) startStats(); });
</script>
```

Pentru reclame se folosește `marketing` în loc de `statistics`. Când adăugăm un astfel de script:

1. îl trecem în tabelul din `templates/legal/cookies.html.twig` (nume, furnizor, durată) și actualizăm data;
2. pentru Google (Analytics, AdSense, Ad Manager) setăm Google Consent Mode v2: implicit `denied`, apoi `granted`
   din evenimentul de mai sus;
3. pentru reclame Google în UE e nevoie de un CMP certificat TCF v2.2: atunci înlocuim bannerul nostru cu CMP-ul
   gratuit al Google („Privacy & messaging” din AdSense/Ad Manager) sau cu altul certificat.

## Servicii externe și date personale

Fonturile (Inter), iconițele (Lucide) și stilurile sunt pe serverul nostru: browserul vizitatorului nu încarcă nimic
de la Google Fonts, CDN-uri sau alte servicii. Prețurile (Comisia Europeană), cursul euro (BCE) și vremea
(Open-Meteo) sunt aduse de server prin cron, fără date despre vizitatori, deci nu apar în Politica de confidențialitate.
Calculatorul APIA și verificarea de eligibilitate rulează doar în browser; nimic din ce completează vizitatorul nu
ajunge la server și nu se salvează.
