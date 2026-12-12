# Autentificare — configurare

Pe AgroNex intri în două feluri, iar un cont le poate avea pe amândouă:
- **Google sau Facebook** (SSO): contul se creează automat la prima logare. Un buton apare pe `/login` și
  pe `/inregistrare` doar după ce furnizorul are cheile setate, deci îi poți activa pe rând.
- **Email + parolă**: pe `/inregistrare`, cu confirmarea adresei printr-un link trimis pe email. Pentru parola uitată
  există `/parola-uitata`.

## 1. Baza de date (o singură dată)

În cPanel → phpMyAdmin → baza de date AgroNex → tabul **SQL**, rulează în ordine conținutul fișierelor:
1. `infra/migrations/2026-12-11_sso_users.sql`, care poate fi rulat de mai multe ori fără efecte;
2. `infra/migrations/2026-12-11b_password_accounts.sql`, care se rulează **o singură dată**. Dacă îl rulezi a doua oară,
   apare eroarea „Duplicate column name 'password_hash'”, care e inofensivă.

## 2. Adrese de întoarcere (redirect URI)

Fiecare furnizor cere adresa exactă la care trimite utilizatorul înapoi:

| Furnizor  | Redirect URI                                   |
|-----------|------------------------------------------------|
| Google    | `https://agronex.ro/connect/google/check`      |
| Facebook  | `https://agronex.ro/connect/facebook/check`    |

Dacă site-ul se deschide și pe `www.agronex.ro`, ori redirecționezi `www` spre `agronex.ro`, ori adaugi și varianta cu `www`.

## 3. Cheile fiecărui furnizor

### Google
1. https://console.cloud.google.com → proiect nou „AgroNex”.
2. **APIs & Services → OAuth consent screen**: tip *External*, nume aplicație AgroNex, logo, email de suport,
   domeniu `agronex.ro`, link la politica de confidențialitate. Scopes: `openid`, `email`, `profile`. Publică aplicația (*In production*).
   - Logo: pătrat 120 × 120 px, PNG, sub 1 MB (emblema din `public/favicon.svg`). Încărcarea unui logo cere verificarea
     brandului de către Google (câteva zile); fără logo, aplicația cu scopes de bază merge fără verificare.
   - Home page: `https://agronex.ro`
   - Privacy policy: `https://agronex.ro/politica-de-confidentialitate` (secțiunea „Datele primite de la Google și
     Facebook” acoperă cerințele Google API Services User Data Policy / Limited Use)
   - Terms of service: `https://agronex.ro/termeni-si-conditii`
   - Authorized domains: `agronex.ro`
3. **Credentials → Create credentials → OAuth client ID**, tip *Web application*, Authorized redirect URI de mai sus.
4. Copiază *Client ID* și *Client secret*.

### Facebook
1. https://developers.facebook.com → **Create App** → *Authenticate and request data from users with Facebook Login*.
2. **Facebook Login → Settings**: Valid OAuth Redirect URIs = adresa de mai sus; *Enforce HTTPS* activ.
3. **App settings → Basic**: App domains `agronex.ro`, Privacy Policy URL (`https://agronex.ro/politica-de-confidentialitate`),
   Terms of Service URL (`https://agronex.ro/termeni-si-conditii`), categorie, icon (1024 × 1024 px). Copiază *App ID* și *App Secret*.
4. Permisiunile `email` și `public_profile` nu cer review. Pentru publicul larg aplicația trebuie trecută în modul *Live*,
   ceea ce poate cere **verificarea business** în Meta Business Manager.


## 4. Variabilele pe server

În `/home/fdjucanz/agronex/.env.local` (nu se pune în git) adaugă doar furnizorii pe care îi activezi:

```
OAUTH_GOOGLE_CLIENT_ID=...
OAUTH_GOOGLE_CLIENT_SECRET=...
OAUTH_FACEBOOK_CLIENT_ID=...
OAUTH_FACEBOOK_CLIENT_SECRET=...
```

Pentru emailurile de cont (confirmare, resetare parolă). Hostico dezactivează funcția PHP `mail()`, așa că
emailurile pleacă prin SMTP, din căsuța `noreply@agronex.ro` (creată în cPanel → Email Accounts):

```
MAILER_HOST=127.0.0.1
MAILER_PORT=587
MAILER_USER=noreply@agronex.ro
MAILER_PASSWORD=parola-casutei-noreply
```

- `127.0.0.1` = serverul de mail de pe aceeași mașină; conexiunea nu iese din server. Dacă nu merge, varianta a doua
  este `MAILER_HOST=mail.agronex.ro` cu `MAILER_PORT=465` (SSL).
- Dacă parola conține `#`, `$`, `"` sau spații, pune valoarea între apostrofuri: `MAILER_PASSWORD='...'`.
- `MAILER_FROM` (implicit `AgroNex <noreply@agronex.ro>`) trebuie să fie aceeași adresă ca `MAILER_USER`.
- Dacă un email nu pleacă, motivul apare în `error_log` ca „Account email could not be sent: …”.

Verifică în cPanel → Email Deliverability că SPF și DKIM sunt valide pentru `agronex.ro`, altfel emailurile pot
ajunge în Spam.

Dacă pe server există `.env.local.php` (generat cu `composer dump-env`), acesta are prioritate și trebuie regenerat
sau completat cu aceleași chei. După modificare, golește cache-ul (`var/cache/prod`), ca la deploy.

## 5. Cum funcționează

### Email + parolă
- La înregistrare se cere **doar adresa de email** și nu se creează încă niciun cont. Linkul din email (valabil 48 h)
  deschide pagina „Alege-ți parola”; contul se creează abia când formularul de acolo este trimis, cu parola aleasă de
  cine are acces la căsuța de email. Astfel nimeni nu poate face un cont pe adresa altcuiva cu o parolă știută de el,
  iar un program care scanează linkurile din emailuri (Outlook Safe Links etc.) nu creează nimic deschizând linkul.
- Paginile nu dezvăluie dacă o adresă are deja cont. Mesajul de pe ecran e mereu „verifică-ți emailul”, iar emailul
  îi spune proprietarului ce să facă.
- Se trimit cel mult 3 emailuri pe oră către aceeași adresă, cel mult 10 cereri (înregistrare sau resetare) pe oră de
  la aceeași adresă IP și cel mult 100 de emailuri de cont pe oră în total, ca să nu se consume cota de email a găzduirii.
- După 5 parole greșite în 15 minute **de la același IP** pentru o adresă, logarea se blochează temporar pentru acel IP
  (tabela `login_attempts`); un străin nu poate bloca astfel contul altcuiva. Peste 50 de încercări pe adresă sau 30 pe
  IP în 15 minute blochează oricum. Resetarea parolei deblochează.
- Un cont inexistent sau fără parolă răspunde la fel de încet ca o parolă greșită (se verifică o parolă de formă), ca
  timpul de răspuns să nu arate cine are cont.
- Cine a intrat până acum doar cu Google sau Facebook își poate seta o parolă din „Ai uitat parola?”.
- Linkurile sunt stocate doar ca hash SHA-256. Parolele sunt salvate cu algoritmul implicit al Symfony (bcrypt sau argon2).

### Google / Facebook

- `/connect/{furnizor}` trimite utilizatorul la furnizor, cu `state`, plus `nonce` și PKCE la Google, păstrate
  într-un cookie semnat, valabil 10 minute.
- `/connect/{furnizor}/check` primește răspunsul și verifică `state`. Apoi schimbă codul pe token direct cu furnizorul
  și, la Google, verifică emitentul, audiența, expirarea și `nonce` din ID token. La Facebook profilul se citește din Graph API. Contul se găsește sau se creează (`App\Security\AccountLinker`).
- O metodă nouă de logare se leagă automat de un cont existent cu același email **doar dacă furnizorul garantează
  cine deține adresa**: la Google, adresele @gmail.com și cele ale unui domeniu Google Workspace (`hd`); Facebook
  niciodată. Altfel utilizatorul primește un mesaj și trebuie să intre cu metoda inițială. Un cont nou primește totuși
  adresa, dacă furnizorul spune că e verificată.
- La Google se verifică și `azp` (tokenul trebuie emis pentru clientul AgroNex). La Facebook, schimbul codului se face
  prin POST, iar tokenul de acces merge în antet, ca secretul aplicației și tokenul să nu apară în adrese sau loguri.

### Protecții ale întregului site

- În producție, site-ul răspunde doar pentru `agronex.ro` și `www.agronex.ro` (`trusted_hosts`, în
  `config/packages/framework.yaml`): o cerere cu alt antet Host primește 400, deci nimeni nu poate face ca emailul de
  resetare să trimită spre alt site. `www.agronex.ro` se mută permanent pe `agronex.ro`.
- Antete pe toate paginile (`App\EventSubscriber\SecurityHeadersSubscriber`): paginile nu pot fi încadrate în alt site
  (`frame-ancestors 'none'`, `X-Frame-Options: DENY`), `nosniff`, `Referrer-Policy`, `Permissions-Policy` și, pe HTTPS,
  HSTS (un an).
- Conturi: tabela `users`. Metode de logare legate: tabela `user_identities` (furnizor + id-ul stabil al utilizatorului la furnizor).

## Jurnalul de securitate (audit)

Fiecare autentificare reușită sau eșuată, deconectare și schimbare de cont (cont creat, email confirmat, metodă
Google/Facebook legată, cerere de resetare, parolă schimbată) se scrie în tabela `auth_events`, cu metoda, adresa IP,
browserul și ora. Se păstrează 90 de zile (`app:privacy:cleanup`) și se șterge odată cu contul.

- O încercare eșuată cu o adresă care are cont apare în jurnalul acelui cont. Pentru o adresă fără cont se păstrează
  doar IP-ul și browserul, nu și adresa tastată.
- Scrierea în jurnal nu blochează niciodată logarea: dacă tabela lipsește, evenimentul ajunge doar în logul PHP.

**Instalare (o singură dată):** phpMyAdmin → SQL → conținutul `infra/migrations/2026-12-12d_auth_events.sql`.

**Unde se vede:** doar proprietarul site-ului (rolul `ROLE_SUPER_ADMIN`), la **`/admin/securitate`** (Contul meu →
Jurnal de securitate): toate conturile, cu filtre (perioadă, eveniment, email, IP) și adresele cu cele mai multe
încercări eșuate. Utilizatorii obișnuiți și moderatorii nu îl văd.

**Rolurile** se dau din phpMyAdmin, după ce persoana a intrat o dată în cont, apoi ea iese din cont și intră din nou:

| Rol | Ce poate | SQL |
|---|---|---|
| `ROLE_SUPER_ADMIN` | tot: jurnalul de securitate și moderarea postărilor | `UPDATE users SET roles = 'ROLE_USER,ROLE_SUPER_ADMIN' WHERE email = 'adresa-ta@exemplu.ro';` |
| `ROLE_ADMIN` | doar moderarea postărilor (`/admin/moderare`) | `UPDATE users SET roles = 'ROLE_USER,ROLE_ADMIN' WHERE email = 'moderator@exemplu.ro';` |
| `ROLE_USER` | cont obișnuit (implicit) | `UPDATE users SET roles = 'ROLE_USER' WHERE email = '...';` |

- În terminal (cPanel → Terminal):

  ```
  cd ~/agronex && php bin/console app:auth:audit              # ultimele 7 zile
  php bin/console app:auth:audit --days=1 --failed            # încercările eșuate din ultima zi
  php bin/console app:auth:audit --email=adresa@exemplu.ro    # un singur cont
  php bin/console app:auth:audit --ip=1.2.3.4                 # o singură adresă IP
  ```
