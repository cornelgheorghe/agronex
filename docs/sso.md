# Autentificare SSO — configurare

AgroNex nu are parole: conturile se creează și se accesează prin Google sau Facebook.
Un furnizor apare pe pagina `/login` doar după ce are cheile setate. Îi poți activa pe rând.

## 1. Baza de date (o singură dată)

În cPanel → phpMyAdmin → baza de date AgroNex → tabul **SQL**, rulează conținutul fișierului
`infra/migrations/2026-12-11_sso_users.sql`. Poate fi rulat de mai multe ori fără efecte.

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
3. **Credentials → Create credentials → OAuth client ID**, tip *Web application*, Authorized redirect URI de mai sus.
4. Copiază *Client ID* și *Client secret*.

### Facebook
1. https://developers.facebook.com → **Create App** → *Authenticate and request data from users with Facebook Login*.
2. **Facebook Login → Settings**: Valid OAuth Redirect URIs = adresa de mai sus; *Enforce HTTPS* activ.
3. **App settings → Basic**: App domains `agronex.ro`, Privacy Policy URL, categorie, icon. Copiază *App ID* și *App Secret*.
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

Dacă pe server există `.env.local.php` (generat cu `composer dump-env`), acesta are prioritate și trebuie regenerat
sau completat cu aceleași chei. După modificare, golește cache-ul (`var/cache/prod`), ca la deploy.

## 5. Cum funcționează

- `/connect/{furnizor}` trimite utilizatorul la furnizor, cu `state`, plus `nonce` și PKCE la Google, păstrate
  într-un cookie semnat, valabil 10 minute.
- `/connect/{furnizor}/check` primește răspunsul și verifică `state`. Apoi schimbă codul pe token direct cu furnizorul
  și, la Google, verifică emitentul, audiența, expirarea și `nonce` din ID token. La Facebook profilul se citește din Graph API. Contul se găsește sau se creează (`App\Security\AccountLinker`).
- O metodă nouă de logare se leagă automat de un cont existent cu același email **doar dacă furnizorul confirmă
  că emailul este verificat**. Altfel utilizatorul primește un mesaj și trebuie să intre cu metoda inițială.
- Conturi: tabela `users`. Metode de logare legate: tabela `user_identities` (furnizor + id-ul stabil al utilizatorului la furnizor).
