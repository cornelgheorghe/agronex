# Anunțuri fermieri și Fermier Info

Două secțiuni în care utilizatorii autentificați publică singuri, pe județe:

- **Anunțuri fermieri** (`/anunturi`): Vând / Cumpăr / Ofer / Caut, pe categorii (cereale, animale, utilaje, teren,
  servicii, locuri de muncă etc.), cu preț opțional, până la 4 poze și date de contact (telefon și/sau emailul contului).
  Un anunț stă pe site 60 de zile; autorul îl poate reînnoi.
- **Fermier Info** (`/fermier-info`): informații utile din zonă (avertizări de boli, dăunători și vreme, prețuri locale,
  sfaturi, evenimente, noutăți de la APIA/DAJ, întrebări). Nu expiră.

Listele se filtrează după zonă (județ sau una dintre cele 8 regiuni de dezvoltare: `?zona=cluj`,
`?zona=regiunea-nord-vest`), categorie, tip și text. Lista județelor și a regiunilor: `src/Community/Counties.php`;
categoriile și regulile (lungimi, 4 poze, 10 postări pe zi, 60 de zile): `src/Community/PostTypes.php`.

## Instalare (o singură dată)

phpMyAdmin → SQL → conținutul `infra/migrations/2026-12-13_posts.sql` (tabelele `posts` și `post_photos`).
Până atunci, paginile de anunțuri dau eroare; pagina principală și contul merg.

## Contul (unde se publică)

Contul meu (`/dashboard`): Anunțurile mele, Informațiile mele, Adaugă anunț, Adaugă informație. Din listă, autorul
își modifică postarea, o închide („vândut”), o redeschide (anunțul primește încă 60 de zile) sau o șterge, cu poze.

## Moderare

Postările apar imediat. La **`/admin/moderare`** (rolul `ROLE_ADMIN` sau `ROLE_SUPER_ADMIN`, vezi
`docs/autentificare.md`) se văd cele mai noi 200, cu filtre; **Ascunde** o scoate de pe site (autorul o vede marcată
și n-o mai poate modifica), **Pune înapoi** o republică, **Șterge** o elimină definitiv. Moderatorii au aceleași butoane
și pe pagina postării. Vizitatorii raportează prin linkul „Raportează” (email către adresa operatorului).

## Pozele

- Browserul le micșorează înainte de trimitere (cel mult 1600 px, plus o miniatură de 480 px, JPEG): încărcarea e
  rapidă pe telefon și serverul nu are nevoie de extensia GD.
- Serverul acceptă doar JPEG, verifică dimensiunile și taie metadatele (EXIF, XMP, IPTC, comentarii), inclusiv
  poziția GPS a locului unde a fost făcută poza.
- Fișierele stau în `~/agronex/var/data/uploads/posts/<primele 2 caractere>/<nume>.jpg` (în afara `public_html`) și
  sunt servite prin `/foto/<nume>.jpg`. Pozele unei postări ascunse nu se mai servesc (decât autorului și moderatorilor).
- Includeți `var/data/uploads` în backup.

## Curățenie

`app:privacy:cleanup` (cronul zilnic, `docs/gdpr.md`) șterge anunțurile expirate de peste 6 luni, postările închise
sau ascunse neschimbate de 6 luni și fișierele de poze pe care nu le mai folosește nicio postare.
