# Izmene za Figmu – usklađivanje sa sajtom (28.11.2026)

Figma frejmovi su izvezeni u `docs/dizajn/*.png` (ime fajla = ime frejma). Snimci sajta (1440 i 390 px, posle prijave,
podaci iz `seed.sql`) su u `docs/dizajn/sajt/`. Snimci stanja imaju u imenu stanje, npr. `Prijava-greska-racunar.png`.
Napomena za snimke telefona: donja traka menija je fiksirana, pa se na snimku cele strane vidi na sredini – u Figmi ide na dno.

**Već urađeno u Figmi 28.11. (ne raditi ponovo):** „Kviz“ u bočnom meniju na 11 studentskih ekrana za računar; „Dnevnik“ u
admin meniju (Admin-racunar, Admin-jelovnik-racunar, Admin-uplate-racunar); u zaglavlju „Akademija strukovnih studija Šumadija · 123/2024“
umesto „ASSŠ · 123/2024“; „DinaCard“ na Dopuni (r/t); „Kod se osvežava za 60 s — snimak ekrana ne važi“ (Moji obroci r/t);
nova napomena na Kupovini računar; Admin uplate (filteri „Isteklo“/„Uspešno“, bez „Potvrdi“, bez push prekidača i CSV dugmeta,
naslov „Uplate studenata“, napomena, primer „Refundirano“); Admin jelovnik bez polja „Važi od“; Prijava za osoblje bez
„Zapamti me“ i „Zaboravljena lozinka?“; ekran „Još“ – „Kviz“ umesto „Pomoć i kontakt“.
**Greške iz te sesije koje treba ispraviti:** dugme na Kupovini vratiti na „Kupi obroke — 2.660,00 RSD“ (sajt tako piše kad je
nešto izabrano, a „Kupi obroke“ samo kad je ukupno 0); napomenu na Smeštaju zameniti tačnim tekstom (vidi Smeštaj).

## Podela posla (redosled = važnost za odbranu)

| # | Pavle – studentski ekrani | Izmena | # | Luka – zaposleni | Izmena |
|---|---|---|---|---|---|
| 1 | Profil (r/t) | velika | 1 | Admin studenti – NOV | velika |
| 2 | Dopuna + Uplata uspešna + refundacija (r/t) | srednja | 2 | Admin dnevnik – NOV | srednja |
| 3 | Moji obroci – „Ne važi“ (r/t) | srednja | 3 | Admin pregled (r/t) | srednja |
| 4 | Istorija (r/t) | srednja | 4 | Kasa / provera bonova (r novi, t izmena) | srednja |
| 5 | Kupovina (r/t) | srednja | 5 | Admin smeštaj – NOV | srednja |
| 6 | Početna + zvonce (r/t) | srednja | 6 | Uplate i obaveštenja (r ostatak, t NOV) | mala |
| 7 | Prijava (r/t) | mala | 7 | Jelovnik i cene (r ostatak, t NOV) | mala |
| 8 | Obaveštenja – NOV (r/t) | mala | 8 | Admin prijava (t NOV) | mala |
| 9 | Kviz – NOV (r/t) | srednja | | | |
| 10 | Strana za greške – NOV | mala | | | |
| 11 | Smeštaj, Jelovnik, Plaćanje karticom, IPS (r/t) | mala | | | |

## Zajedničko (važi za sve ekrane)

- Font: **Inter** 400/500/600/700. Boje (`css/style.css`): plava `#1E5FC0`, tamnoplava `#0B2A5B`, meni `#0B2545`, tekst `#151C2C`,
  sivi tekst `#6B7385`, ivica `#E2E5EC`, pozadina `#F3F4F8`, crvena `#C62828`.
- Oznake (`.tag`, 11.5 px, 600, zaobljeno): zelena `#E3F5EA`/`#23884C`, narandžasta `#FDF0E1`/`#D9731C`, crvena `#FDE8E8`/`#C62828`,
  plava `#E6EEFB`/`#1E5FC0`, siva `#ECEFF4`/`#5B6475`.
- Napomena (`.note-box`): pozadina `#E8EFFB`, tekst `#1C2A44`, 14 px, zaobljeno 12 px, ikonica 17 px.
- Poruke posle akcije (`.app-alert`, zaobljeno 12 px, 14 px): uspeh = zelena Bootstrap „alert-success“, greška = roza „alert-danger“, preko cele širine ispod naslova.
- **Zvonce:** umesto narandžaste tačke, broj nepročitanih u narandžastom krugu gore desno (`#E8832A`, beli tekst 11 px, 700, visina 20 px);
  više od 3 = „3+“. Kod zaposlenih broj = broj uplata koje čekaju potvrdu.
- Admin meni na telefonu: donja traka „Pregled · Jelovnik · Uplate · Bonovi · Odjava“; na admin pregledu ispod sadržaja dugmad „Smeštaj“, „Studenti“, „Dnevnik“.
- Samo logika (ne crtati): CSRF, provere na serveru, ograničenje pokušaja prijave, isticanje sesije.

---

# PAVLE – studentski ekrani

## 1. Profil – `Profil-racunar`, `Profil-telefon` (velika)
Uzor: `sajt/Profil-racunar.png`, `sajt/Profil-telefon.png`, `sajt/Profil-kragujevac-*.png`.
- Podnaslov: „Tvoji podaci, kontakt, lozinka i profilna slika“ (umesto „Lični podaci, lozinka i obaveštenja“).
- Ukloniti: „Prijavi gubitak kartice“, napomenu „Lične podatke menja Studentski centar…“, ceo panel „Obaveštenja“ sa prekidačima, oznaku „Kartica aktivna“ pod imenom.
- Levo gore, panel: veliki krug sa inicijalima (ili slikom), „Marko Marković“, ispod „Akademija strukovnih studija Šumadija“ i „Indeks 123/2024“;
  linija; „Profilna slika“, polje za fajl (izgled pregledača), sitno „JPG, PNG ili WebP, najviše 2 MB.“, plavo dugme preko cele širine sa ikonicom „Postavi sliku“.
- Levo dole, panel „Studentska kartica i kategorija“, redovi: „Broj kartice“, „Stanje“, „Status kartice“ (oznaka zelena „Aktivna“), „Kategorija“ („Budžet · studentski dom“),
  „Dom i soba“ („Dom 1, A 214“), „Školska godina“ („2026/27“); napomena: „Možeš da kupiš doručak, ručak i večeru po ceni za studente na budžetu. Ime, indeks i kategoriju menja Studentski centar.“
- Desno gore, panel „Kontakt podaci“: polja „E-adresa“ i „Broj telefona“ u jednom redu; „Trenutna lozinka (samo ako menjaš e-adresu)“ (deo u zagradi sivo);
  sitno „Na ove podatke Studentski centar šalje obaveštenja o kartici i smeštaju. Telefon nije obavezan.“; plavo dugme sa ikonicom „Sačuvaj kontakt“.
- Desno dole, panel „Promena lozinke“: „Trenutna lozinka“, pa u redu „Nova lozinka“ i „Ponovi novu lozinku“; sitno „Najmanje 8 znakova. Lozinkom se prijavljuješ zajedno sa brojem kartice.“; dugme sa katancem „Promeni lozinku“.
- Stanje „Kragujevac“ (`sajt/Profil-kragujevac-*`): kategorija „Budžet · Kragujevac“, napomena „Možeš da kupiš samo ručak…“.

## 2. Dopuna, Uplata uspešna, refundacija – `Dopuna-*`, `Dopuna-uspesno-*` (srednja)
Uzor: `sajt/Dopuna-refundacija-*`, `sajt/Dopuna-uspesno-*`, `sajt/Dopuna-IPS-otkazana-racunar.png`.
- Dopuna: placeholder „Drugi iznos“ → „od 100 do 20.000 RSD“. „Poslednje uplate“ je posebna kartica ispod „Pregleda uplate“.
  Red uplate desno: plavi tekst-link „Refundiraj“ (dok je moguće), ili siva oznaka „Refundirano“, ili crvena „Odbijeno“; neuspela uplata ima narandžastu ikonicu.
- Uplata uspešna: dodati red „Iznos“ (između „Broj transakcije“ i „Prethodno stanje“); u dugmetu „Preuzmi potvrdu (PDF)“ ikonica preuzimanja;
  ispod linija pa napomena sa satom: „Ovu uplatu možeš da refundiraš do **17:11** (60 minuta od uplate). Čim sa kartice kupiš obroke ili platiš stanarinu, refundacija više nije moguća.“
  i dugme preko cele širine „← Refundiraj uplatu“ (ivica `#F0C9A3`, tekst `#A85A12`, bela pozadina).
- Stanja iste strane (krug sa ikonicom gore): uspešna – zelena; „Uplata čeka potvrdu“ – narandžasta, „Novac će biti na kartici čim banka potvrdi IPS uplatu.“;
  „Uplata nije prošla“ – crvena, „Novac nije dodat na karticu. Možeš da pokušaš ponovo.“; „Uplata je istekla“ – narandžasta,
  „Banka nije potvrdila IPS uplatu na vreme, pa novac nije dodat na karticu. Možeš da pokušaš ponovo.“; „Uplata je refundirana“ – narandžasta. Dugme „Pokušaj ponovo“ / „Nova dopuna“.
- Poruke (crvena traka): „IPS uplata je otkazana. Izaberi drugi način plaćanja.“; blokirana kartica: „Kartica je blokirana – obratite se Studentskom centru. Uplata nije moguća.“
- Samo logika: refundacija važi 60 min i samo dok se ništa ne plati; blokirana kartica ne prima uplate.

## 3. Moji obroci – `Moji-obroci-*` (srednja)
Uzor: `sajt/Moji-obroci-*`, `sajt/Moji-obroci-ne-vazi-*`, `sajt/Moji-obroci-posle-kupovine-racunar.png`.
- Stanje „Ne važi“ (kategorija Kragujevac): pored „Doručak“/„Večera“ narandžasta oznaka „Ne važi“; ispod napomena „16 obroka više ne možeš da iskoristiš, jer tvoja kategorija
  ima pravo samo na ručak. Ističu poslednjeg dana meseca, kao i svi neiskorišćeni obroci.“; umesto QR koda prazno stanje sa plavom QR ikonicom:
  „„Doručak" više ne možeš da iskoristiš“ / „Tvoja kategorija (Budžet · Kragujevac) ima pravo samo na ručak. Neiskorišćeni obroci ove vrste ističu poslednjeg dana meseca i novac se ne vraća.“
- Prazna stanja: „Nemaš kupljene obroke za novembar 2026“ + „Kad kupiš obroke, ovde se pojavljuje QR bon koji pokazuješ na kasi.“ + „Kupi obroke“;
  „Nemaš više obroka „Ručak" za novembar 2026“ + „Izaberi drugi obrok iznad ili dokupi još.“ + „Kupi još obroka“.
- Posle kupovine zelena traka: „Obroci za decembar 2026 su kupljeni (0 + 5 + 0). Sa kartice je skinuto 600,00 RSD.“

## 4. Istorija – `Istorija-*` (srednja)
Uzor: `sajt/Istorija-refundacija-*`, `sajt/Istorija-refundirano-racunar.png`.
- Period: dva polja za datum sa „–“ između i plavo dugme „Prikaži“; „Izvezi CSV“ i „Izvezi PDF“ u drugom redu, sa ikonicom preuzimanja.
- U opisu uplate narandžasto dugme-oznaka „← Refundiraj · do 16:38“ (pozadina `#FFF6EC`, ivica `#F0C9A3`, tekst `#A85A12`, 12.5 px); refundirana uplata: siva oznaka „Refundirano“ i iznos bledo;
  novi tip reda „Refundacija“ (siva oznaka), opis „Refundacija uplate TX-2026-11-000156“, iznos minus.
- Dole: „Prikazano 1–10 od 12 transakcija“, „Prethodna“, „1 / 2“, „Sledeća“. Prazno: „Nema transakcija u ovom periodu“ / „Izaberi duži period ili drugu vrstu transakcija.“

## 5. Kupovina – `Kupovina-obroka-*` (srednja)
Uzor: `sajt/Kupovina-obroka-*`, `sajt/Kupovina-kragujevac-*`, `sajt/Kupovina-greska-racunar.png`.
- Ispod meseca napomena sa ikonicom korisnika: **„Budžet · studentski dom“** / „Možeš da kupiš doručak, ručak i večeru po ceni za studente na budžetu.“
- Red bez prava (Kragujevac): bleda ikonica i tekst, siva oznaka „Nije dostupno za tvoju kategoriju“, bez brojača i iznosa. Pun red: bledo (60 %), „već kupljeno 10 · za ovaj mesec više ne može“.
- Ispod pregleda crven tekst kad nema novca: „Nemaš dovoljno novca na kartici. Dopuni karticu“ (link).
- Računar ≥ 1200 px: obrok, brojač i iznos u jednom redu (opis se prelama); 992–1199 px: brojač i iznos ispod opisa.
- Telefon: „stanje 3.240,00 din.“ → „stanje 3.240,00 RSD“; napomena kao na računaru („Najviše jedan obrok svake vrste dnevno.“).

## 6. Početna + zvonce – `Pocetna-*` (srednja)
Uzor: `sajt/Pocetna-*`, `sajt/Pocetna-zvonce-racunar.png`.
- Ukloniti odeljak „Poruke studentima“ (poruke su u zvoncetu i na strani Obaveštenja).
- Kartica stanarine kad kasni: „Stanarina za novembar · rok 20.11. (kasni)“ – deo sa rokom crven `#C62828`.
- Novi element – lista zvonceta (širina 380 px, senka): naslov „Obaveštenja“ + narandžasta oznaka „4 nova“; stavke sa ikonicom, naslovom, narandžastom tačkom za novo,
  tekstom i „28.11. 13:10 · Svi studenti“; nova stavka ima pozadinu `#FFF8F1`; dole link „Sva obaveštenja ›“.

## 7. Prijava – `Prijava-*` (mala)
Uzor: `sajt/Prijava-*`, `sajt/Prijava-greska-*`, `sajt/Prijava-blokirana-*`.
- Ispod plave napomene centriran link (plava, 500): „Proveri koliko znaš o Digitalnoj menzi – reši kviz“.
- Stanja (roza traka iznad polja, 13.5 px): „Pogrešan broj kartice ili lozinka.“; „Kartica je blokirana. Javi se na šalter Studentskog centra.“;
  „Odjavljen si jer 20 minuta nije bilo aktivnosti. Prijavi se ponovo.“; posle 5 pokušaja „Previše pogrešnih pokušaja prijave. Pokušaj ponovo za 10 min.“
- Samo logika: „Zapamti me“ i „Zaboravljena lozinka?“ postoje na sajtu, ali ne rade.

## 8. Obaveštenja – NOV EKRAN (r/t, mala)
Uzor: `sajt/Obavestenja-*`. Naslov „Obaveštenja“, podnaslov „Poruke Studentskog centra, menzi i tvog doma“; panel „Sve poruke“ sa linkom „‹ Početna“;
stavke kao u zvoncetu (ikonica u kvadratu 40 px, naslov 15 px 700 + narandžasta oznaka „Novo“, tekst 14 px siv, „28.11. 13:02 · Svi studenti“). Prazno: „Trenutno nema obaveštenja.“

## 9. Kviz – NOV EKRAN (r/t, srednja)
Uzor: `sajt/Kviz-*`, `sajt/Kviz-rezultat-*`. Naslov „Kviz o aplikaciji“, podnaslov „10 nasumičnih pitanja o Digitalnoj menzi · posle slanja vidiš tačne odgovore i objašnjenja“.
Kartica pitanja: „Pitanje 1 od 10“ + plava oznaka teme + siva težina („Lako“/„Srednje“/„Teško“), pitanje 16.5 px, 4 odgovora sa slovima A–D (izabran: pozadina `#E6EEFB`).
Desno panel „10 najboljih“ („Još niko nije rešio kviz. Budi prvi!“). Dugme preko cele širine „Pošalji odgovore“.
Rezultat: veliki broj „3 / 10“ (44 px, plavo), poruka („Pogledaj objašnjenja ispod i probaj ponovo.“ / „Dobro je, a objašnjenja ispod pomažu za sledeći put.“ /
„Odlično, skoro sve tačno.“ / „Svaka čast – znaš aplikaciju u dušu!“), „Marko Marković · 30% tačnih · vreme 12 s“, dugme „Novi kviz“; tačan odgovor zelen
(`#E3F5EA`, slovo `#2F9E5B`), pogrešan crven (`#FDE8E8`, slovo `#C62828`), „tvoj odgovor“, objašnjenje u plavoj napomeni.
Gost (bez prijave): traka sa logom umesto menija i polje „Tvoje ime“ (placeholder „npr. Ana“).

## 10. Strana za greške – NOV EKRAN (mala)
Uzor: `sajt/Greska-*`. Centrirana bela kartica 440 px: kvadrat 56 px sa ikonicom upozorenja, „GREŠKA 404“ (13.5 px, 600, siv),
„Stranica ne postoji“ (22 px, 700), „Proveri adresu ili se vrati na početnu stranu.“, dugme „Nazad na početnu“. Varijante: 403 „Pristup nije dozvoljen“ (ikonica brave),
500 „Nešto nije u redu“ / „Došlo je do greške na serveru. Pokušaj ponovo za par minuta.“ (narandžasti kvadrat). Bez menija.

## 11. Manje izmene
- **Smeštaj** (`sajt/Smestaj-*`): status „Kasni“ crvena oznaka; izabrani red sa svetloplavom pozadinom i tekstom „Izabrano“ umesto dugmeta „Plati“;
  u panelu red „Rok“ „20.11.2026. – kasni“ crveno; napomena tačno: „Posle uplate zaduženje dobija status „Plaćeno", a potvrdu možeš da preuzmeš iz tabele zaduženja.“
- **Jelovnik** (`sajt/Jelovnik-*`): strelice „‹ ›“ za prethodnu/sledeću nedelju pored podnaslova. Prazno: „Jelovnik još nije objavljen“.
- **Plaćanje karticom** (`sajt/Dopuna-kartica-*`): napomena dopuniti sa „Test kartice: **4242 4242 4242 4242** (prolazi), **4000 0000 0000 0002** (banka odbija).“;
  greške polja crveno ispod polja („Broj kartice nije ispravan.“, „Upiši ime i prezime kao na kartici.“, „Datum isteka upiši kao MM/GG.“, „CVC su 3 cifre sa poleđine kartice.“);
  roza traka „Banka je odbila plaćanje: nedovoljno sredstava na računu.“
- **IPS** (`sajt/Dopuna-IPS-*`): umesto „Kod važi još 14:32“ sivi tekst „Uplata br. 163 · važi do 16:41 (30 min) · osveži stranicu da proveriš da li je stigla“; poziv na broj ima 12 cifara.

---

# LUKA – zaposleni

Napomena: ekrane 1–2, 4–5 sam proverio po tekstovima sa sajta (`sajt/*.png`), a vizuelno sam detaljno uporedio Admin pregled i Uplate;
pre crtanja otvori odgovarajući snimak.

## 1. Admin studenti – NOV EKRAN (velika)
Uzor: `sajt/Admin-studenti-*`, `sajt/Admin-studenti-pretraga-racunar.png`. Podnaslov „Pretraga studenata, kategorija i blokiranje studentske kartice“;
filteri „Svi“, „Aktivne kartice“, „Blokirane“; pretraga „Ime, indeks ili broj kartice“; kolone „Student“, „Indeks i ustanova“, „Kartica“, „Stanje“, „Status“;
student sa e-adresom ispod imena, kategorija (npr. „Samofinansiranje · Kragujevac“), oznake „Aktivna“ (zelena) / „Blokirana“ (crvena), dugmad „Blokiraj“ / „Odblokiraj“;
dole „… studenata“, „Prethodna“, „Sledeća“. Prazno: „Nema studenata za ovu pretragu“ / „Proveri ime ili broj, ili izaberi „Svi“.“

## 2. Admin dnevnik – NOV EKRAN (srednja)
Uzor: `sajt/Admin-dnevnik-*`. Podnaslov „Ko je, kada i šta uradio u administraciji“; filteri „Sve“, „Prijava“, „Kartica“, „Kategorija“, „Cene“, „Jelovnik“,
„Obaveštenje“, „Zaduženja“; pretraga „Opis ili ime zaposlenog“; kolone „Vreme“, „Zaposleni“, „Akcija“ (oznake: prijava siva, kartica crvena, kategorija plava,
cene i jelovnik narandžasta, obaveštenje zelena, zaduženja plava), „Opis“ (npr. „Prijava (Administrator).“), „Adresa“. Prazno: „Nema zapisa za ovaj filter“.

## 3. Admin pregled – `Admin-racunar`, `Admin-telefon` (srednja)
Uzor: `sajt/Admin-*`. Podnaslov bez „· svi podaci su primer“; prva kartica „Uplate danas · 0 uplata“; četvrta kartica „Studenata sa stanjem < 500 RSD“,
ispod „Aktivne kartice“ (umesto „Dobiće podsetnik“); kad nema juče: „Juče nije bilo podataka“; grafikon poslednjih 7 dana završava danas, današnji stub bled;
„Poslednje uplate“ + narandžasta oznaka „1 čeka potvrdu“; statusi „Isteklo“ i „Refundirano“ (sive); starije uplate imaju datum ispod vremena; „Platnom karticom“ umesto „Platna kartica“.

## 4. Kasa / provera bonova – `Kasir-provera-bonova-telefon` + NOV `-racunar` (srednja)
Uzor: `sajt/Kasir-provera-bonova-*`, `sajt/Kasir-provera-bonova-odbijeno-*`. Podnaslov „Menza Ekonomski · trenutno se ne služi nijedan obrok“ (van radnog vremena);
„Kamera isključena“ + dugme „Uključi kameru“; polje „Čitač QR koda“; „Kamera ne radi? Unesi broj kartice“ + „Proveri“; „Danas na ovoj kasi“ po obroku
+ sitno „Izdato danas u ovoj menzi / koliko studenata ima taj obrok ovog meseca.“; „Poslednja skeniranja“ (prazno: „Još nema skeniranja na ovoj kasi.“);
panel „Menza na ovoj kasi“ sa tri menze. Odbijeno (crveno): npr. „Ručak se izdaje od 11:30 do 15:00.“; poruke: „Student živi u Kragujevcu i ima pravo samo na ručak.
Ranije kupljeni obroci ove vrste ne važe.“, „Nepoznata vrsta obroka.“, „Kartica je blokirana.“

## 5. Admin smeštaj – NOV EKRAN (srednja)
Uzor: `sajt/Admin-smestaj-*`. Podnaslov „Stanarine po mesecima · ko je platio, ko kasni“; „Zaduženja za mesec“, kartice „Plaćeno“ i „Kasni sa plaćanjem“;
filteri „Sve“, „Plaćeno“, „Neplaćeno“, „Kasni“; pretraga „Ime, indeks ili kartica“; kolone „Student“, „Soba“, „Iznos“, „Rok“, „Status“.
Prazno: „Nema zaduženja za izabrani filter“ / „Probaj drugi status ili dom, ili obriši tekst iz pretrage.“

## 6. Uplate i obaveštenja – ostatak + telefon (mala)
Uzor: `sajt/Admin-uplate-*`. Oznaka „1 čeka potvrdu“ u naslovu kartice i broj na filteru „Čeka potvrdu“; placeholderi „npr. Menza zatvorena u subotu“,
„Šta studenti treba da znaju?“, „Ime, kartica ili broj transakcije“; u „Objavljeno“ uz olovku i ikonica kante (brisanje), ispod „28.11.2026. · Svi studenti · Jelena Petrović“.

## 7. Jelovnik i cene – ostatak + telefon (mala)
Uzor: `sajt/Admin-jelovnik-*`. Dugmad „Sačuvaj kao nacrt“ i „Objavi…“, „Kopiraj od juče“; tekst „Nove cene važe odmah, za sve menze. Već kupljeni obroci važe po staroj ceni.“ (već u Figmi).

## 8. Admin prijava – NOV `-telefon` (mala)
Uzor: `sajt/Admin-prijava-telefon.png`, `sajt/Admin-prijava-greska-racunar.png`. Greška: „Pogrešno korisničko ime ili lozinka.“
