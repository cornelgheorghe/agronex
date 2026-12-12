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
- La înregistrare **nu se creează încă niciun cont**. Parola aleasă (doar hash-ul ei) stă lângă linkul de confirmare,
  în `email_tokens`. Contul apare abia când proprietarul adresei deschide linkul (valabil 48 h, o singură dată). Astfel
  nimeni nu poate ocupa adresa altcuiva.
- Paginile nu dezvăluie dacă o adresă are deja cont. Mesajul de pe ecran e mereu „verifică-ți emailul”, iar emailul
  îi spune proprietarului ce să facă.
- Se trimit cel mult 3 emailuri pe oră către aceeași adresă. După 5 parole greșite în 15 minute, contul se blochează
  temporar (tabela `login_attempts`); resetarea parolei deblochează.
- Cine a intrat până acum doar cu Google sau Facebook își poate seta o parolă din „Ai uitat parola?”.
- Linkurile sunt stocate doar ca hash SHA-256. Parolele sunt salvate cu algoritmul implicit al Symfony (bcrypt sau argon2).

### Google / Facebook

- `/connect/{furnizor}` trimite utilizatorul la furnizor, cu `state`, plus `nonce` și PKCE la Google, păstrate
  într-un cookie semnat, valabil 10 minute.
- `/connect/{furnizor}/check` primește răspunsul și verifică `state`. Apoi schimbă codul pe token direct cu furnizorul
  și, la Google, verifică emitentul, audiența, expirarea și `nonce` din ID token. La Facebook profilul se citește din Graph API. Contul se găsește sau se creează (`App\Security\AccountLinker`).
- O metodă nouă de logare se leagă automat de un cont existent cu același email **doar dacă furnizorul confirmă
  că emailul este verificat**. Altfel utilizatorul primește un mesaj și trebuie să intre cu metoda inițială.
- Conturi: tabela `users`. Metode de logare legate: tabela `user_identities` (furnizor + id-ul stabil al utilizatorului la furnizor).
