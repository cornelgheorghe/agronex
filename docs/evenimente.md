# Evenimente agricole

Pagina **/evenimente** pune în ordinea datei două feluri de evenimente:

| Ce | De unde | Cum se actualizează |
|---|---|---|
| **Târguri și conferințe** agricole (INDAGRA, AgriPlanta, Agri Trade Summit...) | `config/evenimente.yaml`, completat de noi | manual, cu deploy |
| **Sesiuni de informare** despre finanțări pentru agricultură, alimentație, pescuit și dezvoltare rurală | calendarul [oportunitati-ue.gov.ro](https://oportunitati-ue.gov.ro/evenimente/) (MIPE), prin API-ul lui public | automat, în fiecare oră (`app:events:fetch`, în același cron cu știrile: `docs/stiri.md`) |

Calendarul portalului are în mare parte evenimente de cercetare și cultură (Horizon Europe, Erasmus+): păstrăm doar
pe cele care au în titlu sau în etichete un cuvânt din agricultură (agricol, fermier, rural, pescuit, alimentar,
PAC, AFIR, APIA, LEADER...) sau cel puțin trei astfel de cuvinte în descriere. Sunt câteva pe an.

Târgurile nu publică datele într-o formă care poate fi citită automat, de aceea le adăugăm de mână. Evenimentele
trecute rămân pe pagină încă 4 luni, la „Au avut loc recent”.

## Cum adaugi un târg sau o conferință

1. Verifică data pe site-ul **organizatorului** (sau în calendarul centrului expozițional: Romexpo publică un PDF cu
   tot anul). Nu folosi date din liste de târguri de pe alte site-uri: sunt deseori estimate.
2. Adaugă în `config/evenimente.yaml`, cu un comentariu care spune unde ai verificat data:

   ```yaml
   # agriplanta.ro: „AgriPlanta Show 2027 – 4-6 Iunie 2027, Fundulea, Jud. Călărași”
   - titlu: AgriPlanta Show 2027
     tip: targ                 # targ | conferinta | sesiune
     inceput: 2027-06-04
     sfarsit: 2027-06-06       # doar dacă ține mai multe zile
     ora: "09:00"              # doar dacă e anunțată
     loc: Fundulea, județul Călărași
     organizator: ...          # opțional
     link: https://www.agriplanta.ro/
     descriere: 1-2 propoziții.
     confirmat: false          # doar dacă organizatorul n-a anunțat încă data exactă
   ```

3. Commit, push, deploy. Pagina citește fișierul la fiecare afișare: nu trebuie golit cache-ul.

O intrare greșită (dată invalidă, tip necunoscut, link fără https) nu apare pe pagină, iar motivul se scrie în logul
site-ului; celelalte evenimente apar în continuare.

Evenimentele trecute pot rămâne în fișier: dispar singure de pe pagină după 4 luni. Curăță-le din când în când.
