# Bezbednost – Digitalna menza

Spisak mera zaštite u aplikaciji i mesto u kodu gde se nalaze. Plaćanje (banka, IPS) je simulacija,
pa se pravi podaci platnih kartica nigde ne obrađuju.

## 1. Prijava i sesija

| Mera | Kako radi | Gde |
| --- | --- | --- |
| Lozinke kao heš | `password_hash` pri promeni, `password_verify` pri prijavi; u bazi nikad čista lozinka | `src/Auth.php`, `src/AdminAuth.php`, `profil.php` |
| Ista poruka za pogrešnu karticu i pogrešnu lozinku | napadač ne može da sazna koji brojevi kartica (ili imena zaposlenih) postoje | `Auth::login()`, `AdminAuth::login()` |
| Ograničenje pokušaja prijave | 5 pogrešnih pokušaja za isti nalog ili 20 sa iste IP adrese za 10 minuta → pauza od 10 minuta; i tačna lozinka ne prolazi dok pauza traje | `src/PokusajiPrijave.php`, tabela `pokusaji_prijave` |
| Nov ID sesije | `session_regenerate_id(true)` posle prijave i odjave (zaštita od preuzimanja sesije – *session fixation*) | `Auth`, `AdminAuth` |
| Kolačić sesije | `HttpOnly` (JavaScript ga ne vidi), `SameSite=Lax`, `Secure` preko HTTPS-a, važi samo za folder sajta (`/menza/`); ID samo iz kolačića (`use_only_cookies`, `use_strict_mode`) | `src/BaseAuth.php` (konstruktor) |
| Odjava posle neaktivnosti | posle 20 minuta bez ijednog zahteva korisnik je odjavljen, prijava kaže zašto | `BaseAuth::NEAKTIVNOST_MIN`, `aktivnaSesija()` |
| Odvojene prijave | student i zaposleni imaju različite ključeve u sesiji; odjava jednog ne odjavljuje drugog | `Auth::logout()`, `AdminAuth::logout()` |
| Blokirana kartica | student sa blokiranom karticom ne može da se prijavi, a prijavljen se odjavljuje na sledećem kliku | `includes/provera_prijave.php` |
| Promena e-adrese | traži trenutnu lozinku | `profil.php` (akcija `kontakt`) |

## 2. Pristup stranicama

| Mera | Kako radi | Gde |
| --- | --- | --- |
| Provera prijave na svakoj stranici | studentske stranice počinju sa `provera_prijave.php`, administratorske sa `provera_admina.php` | `includes/` |
| Uloge zaposlenih | `$dozvoljeneUloge = ['admin']` ili `['kasir', 'admin']`; kasir ne može na jelovnik, uplate, studente | `includes/provera_admina.php`, `AdminAuth::imaUlogu()` |
| Vlasništvo | kad se nešto otvara po `?id=` (uplata, potvrda stanarine), proverava se da pripada prijavljenom studentu; tuđe se ne razlikuje od nepostojećeg | `dopuna_uspesno.php`, `smestaj_potvrda.php`, `refundacija.php` |
| Zatvoreni folderi | `src/`, `includes/`, `db/`, `views/`, `tests/` imaju `.htaccess` sa `Require all denied` | `*/.htaccess` |
| Zatvoreni fajlovi | `.sql`, `.md`, `.log`, `config*.php`, `.git`, `.vscode` se ne služe pregledaču; nema spiska fajlova u folderu (`Options -Indexes`) | `.htaccess` u korenu |

## 3. Forme i ulaz

| Mera | Kako radi | Gde |
| --- | --- | --- |
| CSRF token | nasumičan token u sesiji i skrivenom polju svake POST forme, poređenje sa `hash_equals` | `BaseAuth::generateCsrfToken()`, `validateCsrfToken()` |
| Post/Redirect/Get | posle uspešne akcije preusmeravanje, pa osvežavanje stranice ne šalje formu ponovo | sve stranice sa formama, `src/Poruka.php` |
| Provera ulaza na serveru | bela lista vrednosti, `ctype_digit`, opsezi, ispravni datumi; cene i iznosi uvek iz baze, nikad iz forme | npr. `kupovina.php`, `admin_jelovnik.php`, `istorija.php` |
| SQL injection | svi upiti preko `prepare` + `bind_param`; u `LIKE` se `%` i `_` iz unosa escapuju | `src/*Repository.php` |
| XSS | sve iz baze i od korisnika ide kroz `htmlspecialchars()`; JavaScript ubacuje tekst preko `textContent` | `views/`, `js/` |
| Profilna slika | najviše 2 MB i 4000 × 4000 px, tip proveren po sadržaju (`finfo`, `getimagesize`), novo nasumično ime fajla; sa GD-om se slika iscrtava iznova (256 × 256 JPG), pa se gube skriveni podaci i EXIF (GPS); bez GD-a samo kvadrat do 1024 px; u `uploads/` PHP se ne izvršava i služe se samo slike | `profil.php`, `src/ProfilnaSlika.php`, `uploads/.htaccess` |
| Kviz | najviše 5 slanja iz jedne sesije za 10 minuta i 20 sa iste adrese za sat; kviz rešen za manje od 10 s se ne prihvata | `kviz.php` |
| CSV injection | u izvozu studenata (admin) i istorije (student) ćelija koja počinje sa `=`, `+`, `-`, `@`, tabom ili novim redom dobija `'` na početku, pa je Excel prikazuje kao tekst i ne izvršava kao formulu (npr. ime `=HYPERLINK(...)` ili telefon `+381…`); izuzetak su samo kolone sa iznosima (stanje, iznos i stanje posle u istoriji) – tu čist broj (`-1200,00`) ostaje broj jer ne može biti formula, a telefon `+381641112222` uvek dobija `'`; fajl je UTF-8 sa BOM-om i separatorom `;`; izvoz samo za admina, POST sa CSRF tokenom, upis u dnevnik | `src/CsvIzvoz.php`, `admin_studenti.php` (akcija `izvoz`), `istorija.php` (`?izvoz=csv`) |

## 4. Novac

| Mera | Kako radi | Gde |
| --- | --- | --- |
| Jedno mesto za promenu stanja | stanje kartice se menja samo u `TransakcijaRepository` (uplata, potvrda IPS uplate, refundacija, kupovina, stanarina) | `src/TransakcijaRepository.php` |
| Transakcije baze | svaka promena u `begin_transaction` / `commit`, kod greške `rollback` | isto |
| Zaključavanje | red kartice se zaključava (`SELECT ... FOR UPDATE`) pre provere stanja; redosled: prvo kartica, pa ostalo – dva istovremena zahteva ne mogu da potroše isti novac | isto |
| Pravilo stanja | stanje svake kartice = zbir njenih uspešnih transakcija; proverava ga SQL upit iz README-a i automatski test | `tests/test_novac.php` |
| Platna kartica | čuvaju se samo poslednje 4 cifre; pun broj i CVC se nikad ne upisuju | `dopuna_kartica.php`, `src/PlatniSistem.php` |
| IPS uplata | ne menja stanje dok je banka ne potvrdi; posle 30 minuta bez potvrde dobija status „isteklo“ | `TransakcijaRepository::potvrdiUplatu()`, `oznaciIstekleUplate()` |
| Refundacija | samo sopstvena uplata, u roku od 60 minuta i dok se posle nje ništa nije platilo | `TransakcijaRepository::refundirajUplatu()` |
| Zaključavanje sobe pri dodeli | dodela sobe je jedna transakcija: zaključaju se red studenta pa red sobe (`SELECT … FOR UPDATE`), pa se tek onda proverava da student nema aktivan ugovor i da soba ima slobodan krevet; drugi administrator koji u isto vreme dodeljuje isti krevet čeka i dobija „soba je popunjena“ (provereno sa dve istovremene sesije); raskid ugovora i brisanje budućih neplaćenih zaduženja su takođe jedna transakcija | `SmestajRepository::dodeliSobu()`, `raskiniUgovor()`, `admin_smestaj.php` |
| Količina pri kupovini | najmanje 10 obroka iste vrste do 20. u mesecu i najviše koliko dana ima mesec proveravaju se ponovo u transakciji, posle zaključavanja kartice | `TransakcijaRepository::kupiObroke()`, `TipObroka::najmanjeZaKupovinu()` |
| Cena samo na jednom mestu | cena obroka za studenta (budžet, samofinansiranje po faktoru ili ručno) računa se samo u `Cenovnik`; promena cena (način, faktor, budžetske i ručne cene) se čuva u jednoj transakciji baze i upisuje u dnevnik | `src/Cenovnik.php`, `admin_jelovnik.php` |
| Zaštita kupovine od promene cene | forma šalje iznos koji je student video; server ponovo računa iznos po trenutnim cenama i ako se razlikuje (admin je u međuvremenu promenio cene) ništa ne naplaćuje i prikazuje nove cene; iznos iz pregledača služi samo za poređenje, nikad za naplatu | `kupovina.php`, `TransakcijaRepository::kupiObroke()`, `src/PromenjenaCenaException.php` |

## 5. QR bon i kasa

| Mera | Kako radi | Gde |
| --- | --- | --- |
| Potpisan bon | QR sadrži karticu, obrok i vreme, potpisane HMAC-SHA256 ključem iz `config.local.php`; bez ključa bon ne može da se napravi | `src/Bon.php` |
| Kratko važenje | bon važi 20 s i osvežava se na 15 s, pa snimak ekrana brzo prestaje da važi | `Bon::VAZI_SEKUNDI`, `js/bon_qr.js` |
| Jednokratan bon | pri izdavanju se potpis bona upisuje u `iskorisceni_obroci.bon_kljuc`; isti bon drugi put se odbija i upisuje u dnevnik, a `UNIQUE` indeks je druga zaštita ako dve kase skeniraju isti bon u istom trenutku; student posle korišćenja mora sam da zatraži novi bon | `src/Kasa.php`, `db/schema.sql`, `obroci.php` |
| Ponovna provera pri izdavanju | kasa u transakciji, sa zaključanom karticom, ponovo proverava: aktivna kartica, kategorija, radno vreme (vikendom večera kao lanč paket u vreme ručka), neiskorišćen bon, preostali obroci – dve kase ne mogu da izdaju isti poslednji obrok | `src/Kasa.php` |

## 6. Server i greške

| Mera | Kako radi | Gde |
| --- | --- | --- |
| Bezbednosna zaglavlja | `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy` (kamera samo za sajt), `Content-Security-Policy` | `.htaccess` u korenu |
| CSP bez `'unsafe-inline'` za skripte | skripte se učitavaju samo iz `js/` i sa jsdelivr / cdnjs; u prikazima nema `<script>` blokova ni `onclick` / `onsubmit` / `onchange` – potvrde, štampa i filteri idu preko `data-potvrda`, `data-stampaj`, `data-salje-formu` (`js/zajednicko.js`), a vrednosti iz PHP-a preko `data-` atributa; ubačen `<script>` ili `onerror=` se ne izvršava ni kad bi prošao kroz ispis | `.htaccess`, `js/zajednicko.js`, `views/delovi/podnozje.php` |
| „Zapamti me“ | pamti se samo broj kartice (kolačić `menza_kartica`, 30 dana, `HttpOnly`, `SameSite=Lax`, `Secure` na HTTPS-u), nikad lozinka ni sesija; prihvata se samo tačno 12 cifara; isticanje sesije posle 20 minuta ostaje | `src/Auth.php`, `login.php` |
| Strana za greške | korisnik nikad ne vidi PHP grešku ni putanje; greška ide u PHP dnevnik, a prikazuje se `greska.php` (403, 404, 500) | `src/Greske.php`, `greska.php` |
| Tajne van koda | lozinka baze i ključ za QR bon se na pravom serveru stavljaju u `config.local.php`, koji ne ide na GitHub | `config.sample.php`, `.gitignore` |
| Dnevnik akcija zaposlenih | trag o **svakoj promeni i svakom odbijenom pokušaju** administratora i kasira (ko, šta, kada, IP, ishod `uspeh` / `odbijeno` sa razlogom): prijava osoblja (uspešna, pogrešna lozinka, nepostojeće ime – upisuje se uneto ime, samo slova/cifre/`._-`, do 40 znakova –, pauza zbog previše pokušaja, istekao CSRF token), odjava i odjava zbog neaktivnosti, otvaranje strane bez prava (npr. kasir na admin strani), blokiranje / odblokiranje kartice, kategorija studenta (i odbijena zbog ugovora u domu), jelovnik (nacrt, objava, kopiranje, dodata / uklonjena jela i oznaka „Posno“), cene (staro → novo), obaveštenja (objava, izmena, brisanje), smeštaj (zaduženja, dodela, promena sobe, raskid – i odbijeni: puna soba, student bez prava, nepostojeći ugovor), izvoz CSV, kasa (izdat obrok i odbijeno izdavanje sa razlogom, promena menze), svaki istekao CSRF token, nedozvoljena vrednost ili nepoznata akcija iz forme. Uspešna promena i njen zapis su u istoj transakciji baze gde god metoda ima transakciju (parametar `$zapis`) ili je jedan upit (`uTransakciji`); ako upis u dnevnik ne uspe, greška ide u `error_log`, a akcija se ne prekida. **Nikad se ne upisuju** lozinka, pun broj platne kartice, CVC, tekst QR bona ni sadržaj kolačića; opis se skraćuje na 255 znakova, bez kontrolnih znakova. Dnevnik je samo za čitanje: nema izmene ni brisanja u aplikaciji, a okidači u bazi odbijaju `UPDATE` i `DELETE` nad tabelom. Na strani Dnevnik filter „Odbijeno“ i crvena oznaka za odbijene pokušaje. Namerno se ne beleže „Odustani“ na kasi i provera bona koja prolazi (pre potvrde izdavanja), jer ništa ne menjaju – beleži se tek izdavanje ili odbijanje | `src/AdminDnevnikRepository.php`, `includes/provera_admina.php`, `admin_login.php`, `admin_logout.php`, `admin_*.php`, `kasir_bonovi.php`, `admin_dnevnik.php`, `db/schema.sql` |

## 7. Poznata ograničenja (prototip)

- CSP za stilove (`style-src`) još dozvoljava `'unsafe-inline'`: širine traka napretka (početna, Moji obroci, kasa, admin pregled)
  i visine stubića grafikona na admin pregledu računaju se u PHP-u i upisuju kao `style="width: …%"`. Skripte ga više nemaju.
  Rizik je mali (ubačen stil ne izvršava kod); sledeći korak bi bio da te vrednosti postavlja skripta iz `data-` atributa.
- Biblioteke sa CDN-a (Bootstrap, qrcodejs, jsQR) nemaju `integrity` (SRI) proveru.
- Sajt na XAMPP-u radi preko HTTP-a; na pravom serveru treba HTTPS (kolačić tada sam dobija `Secure`).
- Banka i IPS su simulacija – nema pravog povezivanja ni potvrde od banke.
- Lozinke test naloga su javne (README) i služe samo za probu.
