# Digitalna menza

## Prezentacija i prikaz urađenog

- **[Prezentacija (PowerPoint)](docs/predaja/Prezentacija.pptx)**
- **[Prikaz urađenog (PDF)](docs/predaja/Prikaz-uradjenog.pdf)**

Timski projekat za predmet **Inovacije u IT-u** – veb aplikacija za Studentski centar Kragujevac:
dopuna studentske kartice, kupovina obroka (QR bon), plaćanje smeštaja, dnevni i nedeljni jelovnik
i mini kviz o aplikaciji.

Tehnologije: PHP 8 (OOP), MySQL/MariaDB (mysqli, prepared statements), Bootstrap 5, XAMPP.

## Dizajn (Figma)

- Dizajn (svi ekrani, računar i telefon): https://www.figma.com/design/j4a3f4dpUNIzJ9wZkviu2d/Digitalna-menza
- Klikabilni prototip: https://www.figma.com/proto/j4a3f4dpUNIzJ9wZkviu2d/Digitalna-menza?node-id=2-2&p=f&viewport=75%2C118%2C0.11&t=SGA1uBfy2lWihKBK-1&scaling=min-zoom&content-scaling=fixed&starting-point-node-id=2%3A2&show-proto-sidebar=1&page-id=0%3A1 
- 68 ekrana (računar i telefon), prototip povezan; početne tačke prototipa: **Student**, **Zaposleni** i **Kasir**, za računar i telefon
- Slike ekrana (PNG) su u `docs/dizajn/`

## Pokretanje

1. Iskopiraj projekat u `htdocs` folder XAMPP-a tako da folder bude tačno **`htdocs\menza`**
   (npr. `C:\xampp\htdocs\menza`). Ime `menza` je bitno: `.htaccess` šalje greške na `/menza/greska.php`.
2. U XAMPP Control Panel-u uključi **Apache** i **MySQL**.
3. Otvori `http://localhost/phpmyadmin` → **Import** i uvezi, **ovim redom**:
   1. `db/schema.sql` – pravi bazu `menza_db` (ako postoji, briše je i pravi iznova),
   2. `db/seed.sql` – test podaci i podešavanja (cena za samofinansirajuće = budžetska × 3),
   3. `db/kviz.sql` – 40 pitanja za kviz.
4. Otvori `http://localhost/menza/` (studenti) ili `http://localhost/menza/admin_login.php` (admin i kasir).

> **Posle preuzimanja nove verzije ponovo uvezi bazu** (sva tri fajla, istim redom): od grane `zavrsetak`
> tabela `smestaj_zaduzenja` ima kolonu `soba_id` (svako zaduženje pamti sobu u kojoj je student bio kad je zaduženje
> napravljeno, pa posle promene sobe stara zaduženja i potvrde pokazuju staru sobu). Stara baza bez te kolone ne radi. Takođe, tabela `admin_dnevnik` ima kolonu `ishod` (`uspeh` / `odbijeno`) i okidače koji
> zabranjuju izmenu i brisanje zapisa – i to dolazi samo ponovnim uvozom `schema.sql`.

> I od grane `pravila-obroka` potreban je ponovni uvoz (`schema.sql`, `seed.sql`, `kviz.sql`): tabela `iskorisceni_obroci`
> ima kolonu `bon_kljuc` (jednokratan QR bon), a pitanja u kvizu su usklađena sa novim pravilima.

> Ako MySQL nije `root` bez lozinke (podrazumevano u XAMPP-u), kopiraj `config.sample.php` u `config.local.php`
> i u njemu promeni `db_user` / `db_pass` (i `db_host` ako treba). `config.local.php` ne ide na GitHub.
>
> Potreban je internet: Bootstrap (izgled), qrcodejs (QR bon i IPS QR) i jsQR (kamera na kasi) se učitavaju sa
> jsdelivr / cdnjs. Bez interneta stranice rade, ali bez izgleda i bez QR kodova; kasa tada radi ručnim unosom broja kartice.
>
> Kamera na kasi (**Provera bonova**) radi samo na `http://localhost/...` ili preko HTTPS-a – pregledač ne daje kameru
> na običnom `http://` sa druge adrese (npr. `http://192.168.x.x/menza/` sa telefona).
>
> PHP ekstenzija GD je potrebna samo za smanjivanje profilne slike na 256 × 256 (u `php.ini` ukloni `;` ispred `extension=gd`
> i restartuj Apache). Bez GD-a sve ostalo radi, a profilna slika se prima samo kao kvadrat do 1024 px.
>
> Live Server ne radi za stranice sa PHP-om – sajt se otvara samo preko `localhost`.

## Test nalozi

| Uloga | Prijava | Lozinka |
| --- | --- | --- |
| Student (Marko Marković) | kartica `0012 3456 7890` | `lozinka123` |
| Ostali studenti (29) | kartice iz tabele `kartice` | `lozinka123` |
| Blokirana kartica | `0012 3456 3310` | `lozinka123` |
| Budžet, živi u Kragujevcu (samo ručak) | `0012 3456 3027`, `0012 3456 7781` | `lozinka123` |
| Samofinansiranje, živi u Kragujevcu (samo ručak, cena za samofinansirajuće) | `0012 3456 1460` | `lozinka123` |
| Samofinansiranje, van Kragujevca (svi obroci, cena za samofinansirajuće) | `0012 3456 9203` | `lozinka123` |
| Admin | `admin` | `admin123` |
| Kasir | `kasir` | `kasir123` |

Cena za samofinansirajuće posle uvoza je budžetska × 3; admin je menja na **Jelovnik i cene** (faktor od 1 do 10 ili posebna cena za svaki obrok).

Test platne kartice (simulacija banke): `4242 4242 4242 4242` – plaćanje prolazi,
`4000 0000 0000 0002` – banka odbija. Datum isteka bilo koji u budućnosti (npr. `12/29`), CVC bilo koje 3 cifre.

Kasa: student otvori **Moji obroci** i pokaže QR bon (važi 20 sekundi i samo jednom, osvežava se na 15 sekundi), a kasir ga
na **Provera bonova** skenira kamerom, USB čitačem ili upiše broj kartice. Obrok se izdaje samo u radnom vremenu
tog obroka (doručak 07:00–09:30, ručak 11:30–15:00, večera 17:30–20:30); kupljene obroke student troši kako želi,
bez dnevnog ograničenja. Posle izdavanja student traži novi bon dugmetom „Novi bon“. Subotom i nedeljom nema večere: bon za večeru
važi u vreme ručka i na njega se dobija lanč paket. Za probu van radnog vremena: `Kasa::PROVERAVA_RADNO_VREME = false` u `src/Kasa.php`.

Studenti se prijavljuju na `http://localhost/menza/`, a zaposleni (admin i kasir) na
`http://localhost/menza/admin_login.php`.

Test podaci se računaju od dana uvoza (jelovnik za ovu i sledeću nedelju, obroci i stanarina
za tekući i prethodni mesec). Pred odbranu je dovoljno ponovo uvesti `schema.sql`, `seed.sql` i `kviz.sql`.

## Kako se proba svaki tok

| Tok | Ko | Koraci | Šta treba da se vidi |
| --- | --- | --- | --- |
| Prijava i greške | student | `login.php`: pogrešna lozinka 5 puta | posle 5 pokušaja pauza od 10 minuta; posle 20 minuta bez aktivnosti odjava |
| Blokirana kartica | student | prijava karticom `0012 3456 3310` | poruka da je kartica blokirana |
| Zapamti me | student | `login.php`: štikliraj „Zapamti me“ i prijavi se, pa se odjavi | na prijavi je broj kartice već upisan (pamti se samo broj, 30 dana); prijava bez štikliranja ga briše |
| Zaboravljena lozinka | bilo ko | `login.php` → „Zaboravljena lozinka?“ | prozor sa uputstvom: novu lozinku daje šalter SC-a (bez slanja pošte) |
| Dopuna platnom karticom | Marko | **Dopuna** → iznos → Platna kartica → `4242 4242 4242 4242` | stanje veće, uplata u **Istoriji**; sa `4000 0000 0000 0002` banka odbija, stanje isto |
| Dopuna IPS QR | Marko | **Dopuna** → IPS QR → „Simuliraj prijem uplate“ | uplata „Uspešno“; bez potvrde posle 30 minuta „Isteklo“ |
| Refundacija uplate | Marko | posle dopune: **Istorija** ili **Dopuna** → „Refundiraj“ | radi 60 minuta i samo dok se posle uplate ništa ne plati; u istoriji red „Refundacija“ |
| Kupovina obroka | Marko | **Kupovina obroka** → tekući ili sledeći mesec → količine → Kupi | novac skinut, obroci na **Moji obroci**; do 20. u mesecu (i uvek za sledeći mesec) najmanje 10 po vrsti, od 21. pojedinačno (20. februara, kad ostaje 9 dana, najmanje 9); najviše jedan obrok iste vrste po preostalom danu u mesecu |
| Kategorije | `0012 3456 3027` (Kragujevac), `0012 3456 9203` (samofinansiranje) | **Kupovina obroka** | Kragujevac: samo ručak; samofinansiranje: cena za samofinansirajuće (posle uvoza 3× budžetska) |
| Cene za samofinansirajuće | admin → `0012 3456 9203` | admin: **Jelovnik i cene** → „Uvećanje budžetske cene“ (faktor, cene se računaju dok se kuca) ili „Posebna cena za svaki obrok“ → Sačuvaj cene | student vidi nove cene na **Jelovniku** i **Kupovini**; ručna cena manja od budžetske se odbija; u **Dnevniku** jedan upis („Samofinansiranje: faktor 3 → ručno; Ručak 360 → 400“); već kupljeni obroci zadržavaju staru cenu |
| Promena cene tokom kupovine | `0012 3456 9203` + admin | student otvori **Kupovinu obroka**, admin u drugom pregledaču promeni cene, student klikne „Kupi“ | „Cena je u međuvremenu promenjena, proveri ponovo.“ sa novim iznosom; ništa nije naplaćeno; drugi klik kupuje po novoj ceni |
| QR bon i kasa | Marko + kasir | **Moji obroci** → QR; kasir na **Provera bonova** skenira ili upiše `0012 3456 7890` | u radnom vremenu „Potvrdi izdavanje“; isti bon drugi put „već iskorišćen“, a studentu se umesto koda pojavi „Novi bon“; drugi ručak istog dana sa novim bonom prolazi |
| Lanč paket | Marko + kasir | subotom ili nedeljom u vreme ručka: **Moji obroci** → Večera; kasir skenira ili izabere „Večera (lanč paket)“ | izdaje se „Večera – lanč paket“; van vremena ručka kasa odbija; u **Jelovniku** piše „Lanč paket (uz ručak)“ |
| Neiskorišćeni obroci | Marko | **Moji obroci** ili **Istorija** | propadaju poslednjeg dana meseca, novac se ne vraća; za prošli mesec piše npr. „Novembar 2026: isteklo 6 neiskorišćenih obroka“ |
| Stanarina | Marko | **Smeštaj** → plati sa kartice ili IPS | zaduženje „Plaćeno“, potvrda o plaćanju |
| Profil | Marko | **Profil** → lozinka, e-adresa (traži lozinku), telefon, slika | promene sačuvane, slika u zaglavlju |
| Profilna slika | Marko | **Profil** → izaberi sliku → prevuci / uvećaj isečak → **Postavi sliku** | šalje se kvadrat 512 × 512; sa GD-om server čuva 256 × 256 JPG, bez GD-a prihvata samo kvadratnu sliku do 1024 px |
| Obaveštenja | admin → student | admin na **Uplate i obaveštenja** objavi poruku | studentu broj u zvoncetu |
| Lična obaveštenja | Marko | otvori zvonce | „Stanarina kasni“ (probni podaci); posle IPS uplate „IPS uplata je stigla“, kad ostanu 1–2 obroka iste vrste „Ostala su ti još 2 ručka“ |
| Jelovnik | admin | **Jelovnik i cene** → jela → Nacrt / Objavi, Kopiraj od juče | student vidi samo objavljen jelovnik; promene u **Dnevniku** |
| Studenti | admin | **Studenti** → pretraga, kategorija, blokiranje | promena u **Dnevniku**; blokiran student odjavljen na sledećem kliku; studentu sa ugovorom u domu (npr. Marko) kategorija se ne može promeniti u samofinansiranje ni Kragujevac – poruka „Prvo raskinite ugovor…“ i zapis „Odbijeno“ u **Dnevniku** |
| Filteri i izvoz studenata | admin | **Studenti** → Finansiranje / Prebivalište / U domu (rade zajedno sa pretragom i stranama) → „Izvezi CSV“ | preuzima se `studenti_GGGG-MM-DD.csv` sa celim filtriranim spiskom (sve strane), otvara se u Excelu u kolonama; upis u **Dnevniku** |
| Smeštaj (admin) | admin | **Smeštaj** → Zaduženja → napravi zaduženja za mesec | novi redovi za sve aktivne ugovore (raskinuti se preskaču) |
| Dodela sobe | admin → `0012 3456 1688` (Lazar Pešić, budžet, van Kragujevca, bez sobe) | **Smeštaj** → **Sobe i ugovori** → pretraga „1688“ → Izaberi → soba sa slobodnim krevetom (iz liste ili klikom na sobu u planu), godina, cena, važi od/do → Dodeli sobu | soba u spisku dobija zauzet krevet, ugovor u „Aktivni ugovori“, upis u **Dnevniku**; student na **Smeštaju** vidi ugovor; „Napravi zaduženja“ pravi stanarinu i za njega, u zvoncetu „Stanarina kasni“ ako je rok prošao; sobu dobija samo student na budžetu koji ne živi u Kragujevcu (`0012 3456 3027` – Kragujevac – se odbija); popunjena soba, drugi ugovor istom studentu, od > do, cena 0 se odbijaju i upisuju u **Dnevnik** kao „Odbijeno“ |
| Promena sobe | admin | **Sobe i ugovori** → „Promeni sobu“ kod ugovora → izaberi slobodnu sobu | isti ugovor (godina, cena, zaduženja); stara zaduženja i potvrde i dalje pokazuju staru sobu, nova zaduženja novu; upis „Promenjena soba: … → …“ u **Dnevniku** |
| Raskid ugovora | admin → `0012 3456 1688` (posle dodele) | **Sobe i ugovori** → „Raskini“ kod ugovora → potvrdi | ugovor važi do danas; neplaćena stanarina za ovaj i ranije mesece ostaje (student je vidi i plaća na **Smeštaju**, ostaje i u zvoncetu), neplaćena za buduće mesece se briše; posle raskida kategorija studenta može da se menja; upis u **Dnevniku** |
| Dnevnik | admin | **Dnevnik** → filter „Odbijeno“ (npr. posle pogrešne lozinke na prijavi zaposlenih ili kad kasir otvori `admin_jelovnik.php`) | svaka promena i svaki odbijen pokušaj zaposlenih, odbijeni sa crvenom oznakom „Odbijeno“ i razlogom; zapisi se ne mogu menjati ni brisati |
| Kviz | bilo ko | iz menija, ili adresa `kviz.php` bez prijave | 10 pitanja, rezultat na listi najboljih; najviše 5 slanja u 10 minuta |

Posle svega što dira novac, u phpMyAdmin (SQL) mora da vrati **0 redova**:

```sql
SELECT k.id, k.stanje, COALESCE(SUM(CASE WHEN t.status='uspesno' THEN t.iznos END),0) AS zbir
FROM kartice k LEFT JOIN transakcije t ON t.kartica_id = k.id
GROUP BY k.id HAVING ROUND(k.stanje,2) <> ROUND(zbir,2);
```

Automatski testovi novca i kase (iz komandne linije u folderu projekta; posle sebe brišu privremene podatke):

```
D:\xamppp\php\php.exe tests\test_novac.php
D:\xamppp\php\php.exe tests\test_kasa.php
```

## Dokumentacija

- `docs/bezbednost.md` – mere zaštite i mesto u kodu
- `docs/dijagrami/` – ER dijagram i dijagram slučajeva korišćenja (`.drawio` i `.png`)
- `docs/dizajn/` – ekrani iz Figme

## Struktura

Svaka stranica ima **dva fajla**: logiku (backend) u korenu i izgled (frontend) u `views/`.
Tako backend i frontend nikad ne menjaju isti fajl i mogu da rade istovremeno.

```
index.php                preusmerava na prijavu ili početnu
login.php / logout.php   prijava brojem kartice i odjava
pocetna.php              LOGIKA početne: upiti u bazu, promenljive za prikaz
jelovnik.php             LOGIKA jelovnika: izbor menze i dana (?menza=1&dan=2026-11-05)
obavestenja.php          sva obaveštenja za studenta (sve, menze, njegov dom i lična – src/LicnaObavestenja.php)
dopuna.php               dopuna kartice: iznos i način -> dopuna_kartica.php (platna kartica)
                         ili dopuna_ips.php (IPS QR) -> dopuna_uspesno.php
istorija.php             istorija transakcija: filter po tipu i periodu, strane, izvoz u CSV i PDF
kupovina.php             kupovina obroka za tekući ili sledeći mesec (plaćanje sa kartice)
obroci.php               Moji obroci: preostali obroci, QR bon (?bon=<tip> vraća novi bon kao JSON)
smestaj.php              smeštaj: ugovor, mesečna zaduženja, plaćanje stanarine (studentska kartica ili IPS),
                         smestaj_potvrda.php?id=<zaduženje> – potvrda o plaćanju
admin_login.php          prijava zaposlenih (admin i kasir), admin_logout.php – odjava
admin_pocetna.php        administratorski pregled: uplate, prodati i izdati obroci danas, 7 dana, po menzama (samo admin)
admin_jelovnik.php       unos jelovnika po danu i menzi (nacrt / objava, kopiranje od juče) i cene obroka
admin_uplate.php         pregled uplata studenata (filter, pretraga – bez potvrde i odbijanja) i obaveštenja
profil.php               profil: podaci, kategorija, promena lozinke, e-adrese, telefona i profilne slike
refundacija.php          refundacija uplate (student, do sat vremena posle uplate, dok novac nije potrošen)
obavestenja_procitano.php  zvonce je otvoreno – obaveštenja postaju pročitana (poziva js/zvonce.js)
kasir_bonovi.php         provera QR bona i izdavanje obroka na kasi (kasir i admin)
admin_smestaj.php        ko je platio stanarinu po mesecu (filter, pretraga) i pravljenje mesečnih zaduženja
admin_studenti.php       studenti: pretraga, kategorija (finansiranje, prebivalište), blokiranje kartice
admin_dnevnik.php        dnevnik akcija zaposlenih: svaka promena i svaki odbijen pokušaj (prijava, odjava, pristup, kartica,
                         kategorija, cene, jelovnik, obaveštenja, zaduženja, smeštaj, izvoz, kasa), filter „Odbijeno“
kviz.php                 kviz o aplikaciji (10 od 40 pitanja, lista najboljih; radi i bez prijave)
greska.php               strana za greške (403, 404, 500)
views/                   IZGLED stranica (samo HTML i prikaz promenljivih, bez upita u bazu)
  login.view.php
  pocetna.view.php
  jelovnik.view.php
  obavestenja.view.php, dopuna.view.php, dopuna_kartica.view.php, dopuna_ips.view.php, dopuna_uspesno.view.php
  istorija.view.php, kupovina.view.php, obroci.view.php, smestaj.view.php, profil.view.php, kviz.view.php, greska.view.php
  admin_login.view.php, admin_pocetna.view.php, admin_jelovnik.view.php, admin_uplate.view.php, kasir_bonovi.view.php,
  admin_smestaj.view.php, admin_studenti.view.php, admin_dnevnik.view.php
  delovi/                zajednički delovi: zaglavlje.php (<head>), meni.php, admin_meni.php, korisnik.php (zvonce),
                         ikonice.php, podnozje.php
includes/                provera_prijave.php (student) i provera_admina.php (zaposleni, po ulozi)
src/                     klase: Database, CrudInterface, BaseRepository, BaseAuth (Auth, AdminAuth),
                         Format, Kalendar, Poruka i Dopuna (pomoćne), PlatniSistem i IpsQr (simulacija banke),
                         Bon (potpisan QR bon), Kasa (izdavanje obroka), Statistika (admin pregled),
                         PokusajiPrijave, Greske, modeli i repozitorijumi
db/                      schema.sql (struktura), seed.sql (test podaci), kviz.sql (pitanja za kviz)
tests/                   test_novac.php i test_kasa.php – automatski testovi novca i kase (samo iz komandne linije)
uploads/profilne/        profilne slike studenata (PHP se tu ne izvršava)
css/, js/                stilovi i JavaScript (svaka skripta u svom fajlu – CSP ne dozvoljava skripte u HTML-u; js/zajednicko.js: potvrde, štampa, filteri)
config.php               podešavanja: baza, ključ za QR bon, vremenska zona, prikaz grešaka
                         (config.sample.php / config.local.php)
```

Svaka tabela ima model (npr. `Kartica`) i repozitorijum (npr. `KarticaRepository`) koji nasleđuje
apstraktni `BaseRepository`, a on implementira `CrudInterface` (create, read, update, delete, list).

## Nova stranica

**1. Logika** – npr. `jelovnik.php` u korenu. Na vrhu je komentar sa spiskom promenljivih koje prikaz dobija:

```php
<?php
/**
 * LOGIKA: jelovnik (backend).
 * Prikaz dobija: $menze, $jelovnik, $tipoviObroka
 */
require_once __DIR__ . '/includes/provera_prijave.php';   // daje $auth, $studentId, $karticaId
require_once __DIR__ . '/src/JelovnikRepository.php';

$jelovnik = (new JelovnikRepository())->zaDan($menzaId, $dan);

require __DIR__ . '/views/jelovnik.view.php';
```

**2. Izgled** – `views/jelovnik.view.php` koristi samo te promenljive:

```php
<?php
$naslovStrane = 'Jelovnik';
$aktivnaStrana = 'jelovnik.php';
require __DIR__ . '/delovi/zaglavlje.php';
require __DIR__ . '/delovi/meni.php';
?>
  <main> ... <?php echo htmlspecialchars($stavka->jelo); ?> ... </main>
<?php require __DIR__ . '/delovi/podnozje.php'; ?>
```

Meni sam prikaže link ka novoj stranici čim njen fajl postoji u korenu.
Folder `views/` je zaštićen sa `.htaccess`, pa se prikaz ne može otvoriti direktno iz pregledača.
