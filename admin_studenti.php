<?php
/**
 * LOGIKA: studenti i njihove kartice – pretraga, filteri po kategoriji, izvoz u CSV, kategorija studenta
 * i blokiranje kartice (samo administrator).
 * Izgled je u views/admin_studenti.view.php.
 *
 * Adresa: admin_studenti.php                              – svi studenti, po prezimenu
 *         admin_studenti.php?q=Marko&status=blokirana     – pretraga i filter po statusu kartice
 *         admin_studenti.php?finansiranje=samofinansiranje&prebivaliste=kragujevac&dom=ne
 *         admin_studenti.php?...&strana=2                 – sledećih 20
 *
 *   q             – ime, prezime, broj indeksa ili broj kartice (sa razmacima ili bez)
 *   status        – '' (sve) | aktivna | blokirana
 *   finansiranje  – '' (svi) | budzet | samofinansiranje
 *   prebivaliste  – '' (svi) | kragujevac | van_kragujevca
 *   dom           – '' (svi) | da | ne   (da = ima aktivan ugovor u studentskom domu)
 * Svi filteri rade zajedno sa pretragom i stranama i ostaju u adresi.
 *
 * Forma za karticu šalje POST: akcija (blokiraj | odblokiraj), kartica_id, csrf_token
 * i skrivena polja filter_q, filter_status, filter_finansiranje, filter_prebivaliste, filter_dom, filter_strana
 * (da se posle izmene vrati na isti spisak).
 *
 * Izvoz: POST akcija=izvoz, csrf_token i ista skrivena polja filtera – preuzima se CEO trenutno filtriran spisak
 * (sve strane) kao studenti_GGGG-MM-DD.csv (src/CsvIzvoz.php: UTF-8 sa BOM-om, separator ";", zaštita od CSV injection).
 * Kolone: indeks, ime, prezime, ustanova, e-adresa, telefon, broj kartice, status kartice, finansiranje, prebivalište,
 * u domu, stanje na kartici. Svaki izvoz se upisuje u dnevnik akcija (akcija 'izvoz').
 * Menja se samo kartice.status, nikad stanje. Posle izmene: preusmeravanje nazad sa porukom (Post/Redirect/Get).
 *
 * Forma za kategoriju šalje POST: akcija=kategorija, student_id, finansiranje (budzet | samofinansiranje),
 * prebivaliste (van_kragujevca | kragujevac), csrf_token i ista skrivena polja filtera.
 * Kategorija određuje cenu obroka (samofinansiranje = cena za samofinansirajuće iz src/Cenovnik.php:
 * budžetska × faktor ili posebna cena, kako je podešeno na admin_jelovnik.php) i koje obroke student sme da kupi
 * (ko živi u Kragujevcu i nije u domu – samo ručak); pravila su u src/Student.php.
 * Studentu sa aktivnim ugovorom o smeštaju kategorija ne može da pređe u samofinansiranje ni u Kragujevac
 * (Student::imaPravoNaDom) – izmena se odbija porukom, dok se ugovor ne raskine na strani Smeštaj
 * (provera nad zaključanim redom studenta u StudentRepository::postaviKategoriju).
 * Već kupljeni obroci na koje kategorija nema pravo ne mogu da se iskoriste (kasa ih ne izdaje, src/Kasa.php)
 * i ističu poslednjeg dana meseca; novac se ne vraća.
 *
 * Promena kategorije, blokiranje / odblokiranje kartice i izvoz se upisuju u dnevnik akcija (admin_dnevnik.php) – uspešni
 * i odbijeni pokušaji (istekao CSRF token, nepostojeći student / kartica, nedozvoljena vrednost, ugovor u domu, već blokirana).
 *
 * Blokirana kartica ne može da se prijavi, dopuni, kupi obroke ni dobije obrok na kasi;
 * student koji je baš tada prijavljen biva odjavljen na sledećem kliku (includes/provera_prijave.php).
 *
 * Prikaz dobija:
 *   $admin          Admin        prijavljeni administrator
 *   $studenti       array        studenti na ovoj strani: [['id', 'ime', 'prezime', 'broj_indeksa', 'ustanova', 'email',
 *                                'finansiranje', 'prebivaliste', 'u_domu', 'kategorija' (npr. "Budžet · studentski dom"),
 *                                'kartica_id', 'broj_kartice', 'stanje', 'status'], ...]
 *   $FINANSIRANJA   array        ['budzet' => 'Budžet', 'samofinansiranje' => 'Samofinansiranje'] za izbor u formi
 *   $PREBIVALISTA   array        ['van_kragujevca' => 'Van Kragujevca', 'kragujevac' => 'Kragujevac']
 *   $q              string       tekst iz polja za pretragu
 *   $filterStatus   string       '' | 'aktivna' | 'blokirana'
 *   $FILTERI        array        ['' => 'Svi', 'aktivna' => 'Aktivne kartice', 'blokirana' => 'Blokirane']
 *   $FILTERI_FINANSIRANJA array  ['' => 'Sve', 'budzet' => 'Budžet', 'samofinansiranje' => 'Samofinansiranje']
 *   $FILTERI_PREBIVALISTA array  ['' => 'Sve', 'kragujevac' => 'Kragujevac', 'van_kragujevca' => 'Van Kragujevca']
 *   $FILTERI_DOMA   array        ['' => 'Svi', 'da' => 'Da', 'ne' => 'Ne']
 *   $filterFinansiranje, $filterPrebivaliste, $filterDom  string  izabrane vrednosti ('' = svi)
 *   $imaFiltera     bool         da li je izabran bar jedan filter kategorije (za dugme „Poništi filtere“)
 *   $skrivenaPoljaFiltera string HTML skrivenih polja filter_* za POST forme (vrednosti već prošle kroz htmlspecialchars)
 *   $brojPoStatusu  array        ['aktivna' => 29, 'blokirana' => 1] (za dugmad filtera)
 *   $ukupno         int          koliko studenata odgovara pretrazi
 *   $strana         int          trenutna strana (od 1)
 *   $brojStrana     int
 *   $poStrani       int          20
 *   adminStudentiUrl([...])      funkcija – link sa trenutnim filterom i izmenama, npr. adminStudentiUrl(['strana' => 2])
 *   $opisCeneSf     string       npr. "3× budžetska cena" ili "posebna cena za svaki obrok" (napomena u prozoru kategorije)
 *   $poruka         array|null   ['tip' => 'success'|'danger', 'tekst' => '...'] posle izmene
 *   $csrfToken      string
 */
$dozvoljeneUloge = ['admin'];
require_once __DIR__ . '/includes/provera_admina.php';
require_once __DIR__ . '/src/StudentRepository.php';
require_once __DIR__ . '/src/KarticaRepository.php';
require_once __DIR__ . '/src/Format.php';
require_once __DIR__ . '/src/Poruka.php';
require_once __DIR__ . '/src/AdminDnevnikRepository.php';
require_once __DIR__ . '/src/Cenovnik.php';
require_once __DIR__ . '/src/CsvIzvoz.php';

const PO_STRANI = 20;
const MAKS_PRETRAGA = 100;

$FILTERI = [
    '' => 'Svi',
    'aktivna' => 'Aktivne kartice',
    'blokirana' => 'Blokirane',
];

$FILTERI_FINANSIRANJA = ['' => 'Sve'] + Student::FINANSIRANJA;
$FILTERI_PREBIVALISTA = ['' => 'Sve', 'kragujevac' => 'Kragujevac', 'van_kragujevca' => 'Van Kragujevca'];
$FILTERI_DOMA = ['' => 'Svi', 'da' => 'Da', 'ne' => 'Ne'];

/** Vrednost filtera iz adrese (GET) ili iz skrivenog polja POST forme; samo dozvoljene vrednosti, inače '' */
function filterIzZahteva(string $ime, array $dozvoljene): string
{
    $vrednost = (string)($_POST['filter_' . $ime] ?? $_GET[$ime] ?? '');
    return isset($dozvoljene[$vrednost]) ? $vrednost : '';
}

// Filter iz adrese; kod POST-a stiže iz skrivenih polja da se posle izmene vrati na isti spisak
$q = mb_substr(trim((string)($_POST['filter_q'] ?? $_GET['q'] ?? '')), 0, MAKS_PRETRAGA);
$filterStatus = filterIzZahteva('status', $FILTERI);
$filterFinansiranje = filterIzZahteva('finansiranje', $FILTERI_FINANSIRANJA);
$filterPrebivaliste = filterIzZahteva('prebivaliste', $FILTERI_PREBIVALISTA);
$filterDom = filterIzZahteva('dom', $FILTERI_DOMA);
$strana = max(1, (int)($_POST['filter_strana'] ?? $_GET['strana'] ?? 1));
$imaFiltera = $filterFinansiranje !== '' || $filterPrebivaliste !== '' || $filterDom !== '';

/** Link na spisak sa trenutnim filterom; prazne vrednosti i prva strana se izostavljaju */
function adminStudentiUrl(array $izmene = []): string
{
    global $q, $filterStatus, $filterFinansiranje, $filterPrebivaliste, $filterDom, $strana;
    $parametri = array_merge([
        'q' => $q, 'status' => $filterStatus, 'finansiranje' => $filterFinansiranje,
        'prebivaliste' => $filterPrebivaliste, 'dom' => $filterDom, 'strana' => $strana,
    ], $izmene);
    $parametri = array_filter($parametri, fn($v) => $v !== '' && $v !== null && $v !== 1);
    return 'admin_studenti.php' . ($parametri ? '?' . http_build_query($parametri) : '');
}

// Skrivena polja sa filterom za POST forme (blokiranje, kategorija, izvoz)
$skrivenaPoljaFiltera = '';
foreach (['q' => $q, 'status' => $filterStatus, 'finansiranje' => $filterFinansiranje,
          'prebivaliste' => $filterPrebivaliste, 'dom' => $filterDom, 'strana' => (string)$strana] as $ime => $vrednost) {
    $skrivenaPoljaFiltera .= '<input type="hidden" name="filter_' . $ime . '" value="' . htmlspecialchars($vrednost) . '" />';
}

// Uslovi za upit: isti za spisak, broj i izvoz
$uslovi = [
    'q' => $q, 'status' => $filterStatus, 'finansiranje' => $filterFinansiranje,
    'prebivaliste' => $filterPrebivaliste, 'dom' => $filterDom,
];

$studentRepo = new StudentRepository();
$karticaRepo = new KarticaRepository();

$FINANSIRANJA = Student::FINANSIRANJA;
$PREBIVALISTA = Student::PREBIVALISTA;

// =====================================================================
// POST – kategorija studenta, blokiranje / odblokiranje kartice
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = (string)($_POST['akcija'] ?? '');
    $karticaId = (int)($_POST['kartica_id'] ?? 0);
    $nazad = adminStudentiUrl();

    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $dnevnik->odbijenToken($admin, $akcija === 'kategorija' ? 'kategorija' : ($akcija === 'izvoz' ? 'izvoz' : 'kartica'), $akcija);
        Poruka::postavi('danger', 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.');
        header('Location: ' . $nazad);
        exit;
    }

    // ---------- Izvoz trenutno filtriranog spiska u CSV ----------
    if ($akcija === 'izvoz') {
        $redovi = [];
        foreach ($studentRepo->zaIzvoz($uslovi) as $red) {
            $redovi[] = [
                $red['broj_indeksa'],
                $red['ime'],
                $red['prezime'],
                $red['ustanova'],
                $red['email'],
                (string)$red['telefon'],
                Format::brojKartice($red['broj_kartice']),
                $red['status'] === 'blokirana' ? 'Blokirana' : 'Aktivna',
                $FINANSIRANJA[$red['finansiranje']] ?? $red['finansiranje'],
                $PREBIVALISTA[$red['prebivaliste']] ?? $red['prebivaliste'],
                $red['u_domu'] ? 'Da' : 'Ne',
                number_format((float)$red['stanje'], 2, ',', ''),
            ];
        }

        // Opis filtera za dnevnik: "samofinansiranje, Kragujevac, u domu: ne, pretraga „Marko“"
        $opisFiltera = [];
        if ($filterStatus !== '') {
            $opisFiltera[] = mb_strtolower($FILTERI[$filterStatus]);
        }
        if ($filterFinansiranje !== '') {
            $opisFiltera[] = mb_strtolower($FILTERI_FINANSIRANJA[$filterFinansiranje]);
        }
        if ($filterPrebivaliste !== '') {
            $opisFiltera[] = $FILTERI_PREBIVALISTA[$filterPrebivaliste];
        }
        if ($filterDom !== '') {
            $opisFiltera[] = 'u domu: ' . mb_strtolower($FILTERI_DOMA[$filterDom]);
        }
        if ($q !== '') {
            $opisFiltera[] = 'pretraga „' . $q . '“';
        }
        $broj = count($redovi);
        $dnevnik->upisi($admin, 'izvoz', 'Izvoz studenata u CSV: ' . $broj . ' '
            . Format::mnozina($broj, 'student', 'studenta', 'studenata')
            . ($opisFiltera ? ' (' . implode(', ', $opisFiltera) . ')' : ' (svi)') . '.');

        CsvIzvoz::posalji('studenti_' . date('Y-m-d') . '.csv', [
            'Indeks', 'Ime', 'Prezime', 'Ustanova', 'E-adresa', 'Telefon', 'Broj kartice', 'Status kartice',
            'Finansiranje', 'Prebivalište', 'U domu', 'Stanje na kartici (RSD)',
        ], $redovi, [11]);   // samo stanje je iznos; telefon "+381…" uvek ostaje tekst
        exit;
    }

    // ---------- Kategorija studenta ----------
    if ($akcija === 'kategorija') {
        $finansiranje = (string)($_POST['finansiranje'] ?? '');
        $prebivaliste = (string)($_POST['prebivaliste'] ?? '');
        $izabrani = $studentRepo->read((int)($_POST['student_id'] ?? 0));

        if (!$izabrani) {
            $dnevnik->odbijeno($admin, 'kategorija', 'Odbijena izmena kategorije: student ne postoji.');
            Poruka::postavi('danger', 'Student ne postoji.');
        } elseif (!isset($FINANSIRANJA[$finansiranje]) || !isset($PREBIVALISTA[$prebivaliste])) {
            $dnevnik->odbijeno($admin, 'kategorija', 'Odbijena izmena kategorije za ' . $izabrani->punoIme() . ' ('
                . $izabrani->broj_indeksa . '): nedozvoljena vrednost finansiranja ili mesta stanovanja.');
            Poruka::postavi('danger', 'Izaberi finansiranje i mesto stanovanja iz ponuđenih.');
        } else {
            $opisStudenta = $izabrani->punoIme() . ' (' . $izabrani->broj_indeksa . ')';
            $staraKategorija = $izabrani->nazivKategorije();
            // Naziv nove kategorije za dnevnik (upis ide u istu transakciju sa izmenom)
            $nova = clone $izabrani;
            $nova->finansiranje = $finansiranje;
            $nova->prebivaliste = $prebivaliste;
            try {
                $studentRepo->postaviKategoriju((int)$izabrani->id, $finansiranje, $prebivaliste, $dnevnik->zapis($admin, 'kategorija',
                    fn() => $opisStudenta . ': „' . $staraKategorija . '“ → „' . $nova->nazivKategorije() . '“.'));
            } catch (RuntimeException $e) {
                // Odbijena izmena (npr. student ima aktivan ugovor u domu) – u dnevnik sa razlogom
                $dnevnik->odbijeno($admin, 'kategorija', 'Odbijena izmena kategorije za ' . $opisStudenta . ' („'
                    . $staraKategorija . '“ → „' . $nova->nazivKategorije() . '“): '
                    . ($e instanceof mysqli_sql_exception ? 'greška baze.' : $e->getMessage()));
                Poruka::postavi('danger', $izabrani->punoIme() . ': ' . ($e instanceof mysqli_sql_exception
                    ? 'izmena trenutno nije uspela. Pokušaj ponovo.' : $e->getMessage()));
                header('Location: ' . $nazad);
                exit;
            }
            $izabrani = $studentRepo->read((int)$izabrani->id);
            Poruka::postavi('success', $izabrani->punoIme() . ': kategorija je sada „' . $izabrani->nazivKategorije()
                . '“ – ' . ($izabrani->samoRucak() ? 'samo ručak' : 'sva tri obroka') . ', '
                . ($izabrani->jeSamofinansirajuci()
                    ? 'cena za samofinansirajuće (' . Cenovnik::ucitaj()->opisCeneSamofinansiranja() . ').'
                    : 'budžetska cena.'));
        }
        header('Location: ' . $nazad);
        exit;
    }

    $noviStatus = ['blokiraj' => 'blokirana', 'odblokiraj' => 'aktivna'][$akcija] ?? null;
    $kartica = $karticaId > 0 ? $karticaRepo->read($karticaId) : null;
    $student = $kartica ? $studentRepo->read((int)$kartica->student_id) : null;

    if ($noviStatus === null) {
        $dnevnik->odbijeno($admin, 'kartica', 'Odbijen zahtev na strani Studenti: nepoznata akcija.');
        Poruka::postavi('danger', 'Nepoznata akcija.');
    } elseif (!$kartica || !$student) {
        $dnevnik->odbijeno($admin, 'kartica', 'Odbijeno ' . ($noviStatus === 'blokirana' ? 'blokiranje' : 'odblokiranje')
            . ' kartice: kartica ne postoji.');
        Poruka::postavi('danger', 'Kartica ne postoji.');
    } else {
        $opis = 'Kartica ' . $kartica->formatiranBroj() . ' (' . $student->punoIme() . ')';
        // Promena statusa i zapis u dnevniku u jednoj transakciji
        $promenjeno = $dnevnik->uTransakciji($admin, 'kartica', fn() => $karticaRepo->postaviStatus($karticaId, $noviStatus),
            fn($uspelo) => $uspelo ? $opis . ($noviStatus === 'blokirana' ? ' je blokirana.' : ' je odblokirana.') : null);
        if ($promenjeno) {
            Poruka::postavi('success', $opis . ($noviStatus === 'blokirana'
                ? ' je blokirana. Student ne može da se prijavi, dopuni karticu, kupi obroke ni dobije obrok na kasi.'
                : ' je ponovo aktivna.'));
        } else {
            $dnevnik->odbijeno($admin, 'kartica', 'Odbijeno ' . ($noviStatus === 'blokirana' ? 'blokiranje: ' : 'odblokiranje: ')
                . $opis . ($noviStatus === 'blokirana' ? ' je već blokirana.' : ' je već aktivna.'));
            Poruka::postavi('danger', $opis . ($noviStatus === 'blokirana' ? ' je već blokirana.' : ' je već aktivna.'));
        }
    }

    header('Location: ' . $nazad);
    exit;
}

// =====================================================================
// Podaci za prikaz
// =====================================================================
$ukupno = $studentRepo->brojUPretrazi($uslovi);
$poStrani = PO_STRANI;
$brojStrana = max(1, (int)ceil($ukupno / $poStrani));
$strana = min($strana, $brojStrana);

$studenti = $studentRepo->pretraga($uslovi + ['limit' => $poStrani, 'offset' => ($strana - 1) * $poStrani]);
foreach ($studenti as &$red) {
    $red['kategorija'] = (new Student($red))->nazivKategorije();
}
unset($red);
$brojPoStatusu = $studentRepo->brojPoStatusuKartice();
$opisCeneSf = Cenovnik::ucitaj()->opisCeneSamofinansiranja();
$poruka = Poruka::uzmi();
$csrfToken = $adminAuth->generateCsrfToken();

require __DIR__ . '/views/admin_studenti.view.php';
