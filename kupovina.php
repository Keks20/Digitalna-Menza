<?php
/**
 * LOGIKA: kupovina mesečnih obroka sa studentske kartice.
 * Izgled je u views/kupovina.view.php.
 *
 * Adresa: kupovina.php                    – tekući mesec
 *         kupovina.php?mesec=2026-12-01   – sledeći mesec (drugi meseci nisu dozvoljeni)
 *
 * Forma šalje POST: akcija=kupi, mesec, kolicina[<id tipa obroka>] (0 = taj obrok se ne kupuje), csrf_token,
 * ukupno_prikazano (ukupan iznos iz pregleda kupovine, upisuje ga js/kupovina.js) i
 * cena_prikazana[<id tipa obroka>] (cena po obroku koja je bila na stranici – za proveru kad JavaScript ne radi).
 * Posle uspešne kupovine preusmerava na obroci.php (Moji obroci) sa porukom.
 *
 * Kategorija studenta (src/Student.php) određuje šta i po kojoj ceni može da kupi:
 *   – samofinansirajući studenti plaćaju cenu za samofinansirajuće (budžetska × faktor ili posebna cena –
 *     kako je administrator podesio na admin_jelovnik.php),
 *   – studenti koji žive u Kragujevcu (a nisu u domu) mogu da kupe samo ručak.
 * Cena se uvek računa na serveru, samo kroz src/Cenovnik.php.
 *
 * Zaštita od promene cene: ako se iznos po trenutnim cenama razlikuje od iznosa koji je student video
 * (administrator je u međuvremenu promenio cene), ništa se ne naplaćuje i stranica prikazuje nove cene.
 * Iznos iz pregledača se koristi samo za to poređenje, nikad za naplatu.
 *
 * Najviše: jedan obrok iste vrste po preostalom danu u mesecu – za tekući mesec onoliko koliko je ostalo dana
 * (računajući danas), umanjeno za već kupljene a neiskorišćene.
 * Najmanje: do 20. u mesecu 10 obroka po vrsti, od 21. pojedinačno; za sledeći mesec uvek 10,
 * a 20. februara (28 dana) 9, koliko je ostalo dana
 * (TipObroka::najmanjeZaKupovinu()). Vrsta sa količinom 0 se ne kupuje. Kad do gornje granice nema mesta
 * za najmanju količinu, polje te vrste je zaključano.
 * Neiskorišćeni obroci propadaju na kraju meseca.
 *
 * Prikaz dobija:
 *   $student      Student         nazivKategorije(), samoRucak(), jeSamofinansirajuci()
 *   $opisKategorije string        npr. "Možeš da kupiš samo ručak po ceni za samofinansirajuće studente (3× budžetska cena)."
 *   $kartica      Kartica         stanje, formatiranBroj()
 *   $meseci       array           [['datum' => '2026-11-01', 'naziv' => 'Novembar 2026', 'vazi_do' => '30.11.2026.'], ...] (tekući i sledeći)
 *   $mesec        string          izabrani mesec, 'Y-m-01'
 *   $nazivMeseca  string          npr. 'Novembar 2026'
 *   $vaziDo       string          npr. '30.11.2026.'
 *   $obroci       array           po tipu obroka: [['tip' => TipObroka, 'cena' => 120.0, 'dozvoljen' => true,
 *                                 'kupljeno' => 10, 'preostalo' => 7, 'maks' => 18, 'najmanje' => 10,
 *                                 'zakljucan' => false, 'napomena' => ''], ...]
 *                                 cena = cena jednog obroka za ovog studenta (ne osnovna cena iz tipa)
 *                                 dozvoljen = false kad kategorija studenta nema pravo na taj obrok (tada je maks = 0)
 *                                 maks = koliko još sme da se kupi za izabrani mesec
 *                                 najmanje = najmanja količina kad se ta vrsta kupuje (10 ili 1; 20. februara 9)
 *                                 zakljucan = true kad je maks < najmanje (ništa ne može da se kupi), razlog je u napomena
 *   $opisNajmanje string          'najmanje 10 do 20. u mesecu' | 'od 21. pojedinačno' | 'najmanje 10' (sledeći mesec)
 *   $forma        array           ['kolicine' => [tip_id => broj]] – broj u polju (posle greške ostaje uneto)
 *   $menze        array           [['id', 'naziv', ...], ...] (za napomenu gde važe obroci)
 *   $poruka       array|null      ['tip' => 'success'|'danger', 'tekst' => '...']
 *   $greske       string[]
 *   $csrfToken    string
 *
 * Cene i iznosi u pregledu se računaju u pregledaču samo za prikaz – server sve ponovo računa iz baze.
 */
require_once __DIR__ . '/includes/provera_prijave.php';
require_once __DIR__ . '/src/StudentRepository.php';
require_once __DIR__ . '/src/KarticaRepository.php';
require_once __DIR__ . '/src/TransakcijaRepository.php';
require_once __DIR__ . '/src/KupljeniObrokRepository.php';
require_once __DIR__ . '/src/Cenovnik.php';
require_once __DIR__ . '/src/TipObroka.php';
require_once __DIR__ . '/src/MenzaRepository.php';
require_once __DIR__ . '/src/Poruka.php';
require_once __DIR__ . '/src/Format.php';

const PODRAZUMEVANO_OBROKA = 10;

// Može da se kupi za tekući i za sledeći mesec
$tekuci = date('Y-m-01');
$sledeci = date('Y-m-01', strtotime('first day of next month'));
$meseci = [];
foreach ([$tekuci, $sledeci] as $datum) {
    $meseci[$datum] = [
        'datum' => $datum,
        'naziv' => ucfirst(Format::mesecGodina($datum)),
        'vazi_do' => date('t.m.Y.', strtotime($datum)),
    ];
}

$mesec = (string)($_POST['mesec'] ?? $_GET['mesec'] ?? $tekuci);
if (!isset($meseci[$mesec])) {
    $mesec = $tekuci;
}
$nazivMeseca = $meseci[$mesec]['naziv'];
$vaziDo = $meseci[$mesec]['vazi_do'];

$student = (new StudentRepository())->read($studentId);
$kartica = (new KarticaRepository())->read($karticaId);
$cenovnik = Cenovnik::ucitaj();
$tipovi = $cenovnik->tipovi();
$kupljeniRepo = new KupljeniObrokRepository();

// Koliko je dana u mesecu i koliko ih je još ostalo (za tekući mesec od danas)
$danaUMesecu = (int)date('t', strtotime($mesec));
$ostaloDana = $mesec === $tekuci ? $danaUMesecu - (int)date('j') + 1 : $danaUMesecu;

// Najmanja količina po vrsti obroka za izabrani mesec
$najmanje = TipObroka::najmanjeZaKupovinu($mesec);
if ($mesec !== $tekuci) {
    $opisNajmanje = 'najmanje ' . $najmanje;
} elseif ($najmanje > 1) {
    $opisNajmanje = 'najmanje ' . $najmanje . ' do ' . TipObroka::GRANICNI_DAN . '. u mesecu';
} else {
    $opisNajmanje = 'od ' . (TipObroka::GRANICNI_DAN + 1) . '. pojedinačno';
}

/** Zašto vrsta obroka ne može da se kupi kad do gornje granice nema mesta za najmanju količinu */
function razlogZakljucanog(string $mesec, bool $tekuciMesec, int $najmanje, int $maks): string
{
    if ($tekuciMesec) {
        return 'Za ' . Format::mesecGodina($mesec) . ' se do ' . TipObroka::GRANICNI_DAN . '. kupuje najmanje ' . $najmanje
            . ', a možeš još najviše ' . $maks . ' – pojedinačna kupovina je moguća od ' . (TipObroka::GRANICNI_DAN + 1) . '.';
    }
    return 'Za ' . Format::mesecGodina($mesec) . ' se kupuje najmanje ' . $najmanje . ', a može da se kupi još najviše ' . $maks . '.';
}

/** Po tipu obroka: kupljeno, preostalo, koliko još sme i koliko najmanje mora da se kupi */
function obrociZaKupovinu(Student $student, Cenovnik $cenovnik, array $tipovi, array $stanje, int $danaUMesecu, int $ostaloDana, int $najmanje, string $mesec, bool $tekuciMesec): array
{
    $poTipu = array_column($stanje, null, 'tip_obroka_id');
    $obroci = [];
    foreach ($tipovi as $tip) {
        $kupljeno = (int)($poTipu[$tip->id]['kupljeno'] ?? 0);
        $preostalo = (int)($poTipu[$tip->id]['preostalo'] ?? 0);
        $dozvoljen = $student->smeDaKupi((int)$tip->id);
        $maks = $dozvoljen ? min($danaUMesecu - $kupljeno, $ostaloDana - $preostalo) : 0;
        $maks = max(0, $maks);
        $zakljucan = $maks < $najmanje;
        $obroci[$tip->id] = [
            'tip' => $tip,
            'cena' => $cenovnik->cenaZa($student, (int)$tip->id),
            'dozvoljen' => $dozvoljen,
            'kupljeno' => $kupljeno,
            'preostalo' => $preostalo,
            'maks' => $maks,
            'najmanje' => $najmanje,
            'zakljucan' => $zakljucan,
            'napomena' => $zakljucan && $maks > 0 ? razlogZakljucanog($mesec, $tekuciMesec, $najmanje, $maks) : '',
        ];
    }
    return $obroci;
}

$obroci = obrociZaKupovinu($student, $cenovnik, $tipovi, $kupljeniRepo->stanjeZaMesec($karticaId, $mesec), $danaUMesecu, $ostaloDana,
    $najmanje, $mesec, $mesec === $tekuci);

// Podrazumevano po 10 od svakog obroka (ili manje ako ne sme više); zaključana vrsta je 0, da ne bi smetala kupovini ostalih
$forma = ['kolicine' => []];
foreach ($obroci as $tipId => $o) {
    $forma['kolicine'][$tipId] = $o['zakljucan'] ? 0 : min(PODRAZUMEVANO_OBROKA, $o['maks']);
}
$greske = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'kupi') {
    $unete = (array)($_POST['kolicina'] ?? []);
    $stavke = [];

    foreach ($obroci as $tipId => $o) {
        $vrednost = trim((string)($unete[$tipId] ?? '0'));
        $forma['kolicine'][$tipId] = $o['zakljucan'] ? '0' : $vrednost;

        if (!ctype_digit($vrednost)) {
            $greske[] = $o['tip']->naziv . ': broj obroka mora biti ceo broj.';
            continue;
        }
        $kolicina = (int)$vrednost;
        if ($kolicina > 0 && !$o['dozvoljen']) {
            $greske[] = $o['tip']->naziv . ': studenti koji žive u Kragujevcu mogu da kupe samo ručak.';
            continue;
        }
        if ($kolicina > 0 && $o['napomena'] !== '') {
            $greske[] = $o['tip']->naziv . ': ' . lcfirst($o['napomena']);
            continue;
        }
        if ($kolicina > 0 && $kolicina < $o['najmanje'] && $o['maks'] > 0) {
            $greske[] = $o['tip']->naziv . ': ' . ($mesec === $tekuci
                ? 'do ' . TipObroka::GRANICNI_DAN . '. u mesecu kupuje se najmanje ' . $o['najmanje'] . '.'
                : 'za ' . Format::mesecGodina($mesec) . ' kupuje se najmanje ' . $o['najmanje'] . '.');
            continue;
        }
        if ($kolicina > $o['maks']) {
            $greske[] = $o['tip']->naziv . ': za ' . Format::mesecGodina($mesec) . ' može još najviše ' . $o['maks'] . '.';
            continue;
        }
        if ($kolicina > 0) {
            $stavke[$tipId] = ['kolicina' => $kolicina, 'cena' => $o['cena']];
        }
    }

    if (!$auth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $greske = ['Sesija je istekla. Osveži stranicu i pokušaj ponovo.'];
    } elseif (($_POST['mesec'] ?? '') !== $mesec) {
        // Mesec koji nije ponuđen se ne zamenjuje tiho drugim – kupovina se odbija
        $greske = ['Za izabrani mesec obroci ne mogu da se kupe.'];
    } elseif (empty($greske) && empty($stavke)) {
        $greske[] = 'Izaberi bar jedan obrok.';
    }

    // Iznos koji je student video: ukupno iz pregleda (JavaScript), a bez JavaScript-a
    // količine × cene po obroku koje su bile ispisane na stranici
    $prikazano = str_replace(',', '.', trim((string)($_POST['ukupno_prikazano'] ?? '')));
    if (is_numeric($prikazano)) {
        $prikazanIznos = round((float)$prikazano, 2);
    } else {
        $prikazanIznos = 0.0;
        $prikazaneCene = (array)($_POST['cena_prikazana'] ?? []);
        foreach ($stavke as $tipId => $stavka) {
            $cena = str_replace(',', '.', trim((string)($prikazaneCene[$tipId] ?? '')));
            $prikazanIznos += $stavka['kolicina'] * (is_numeric($cena) ? (float)$cena : -1);
        }
        $prikazanIznos = round($prikazanIznos, 2);
    }

    if (empty($greske)) {
        // "Kupovina obroka za novembar 2026 (10 + 10 + 10)" – doručak + ručak + večera
        $brojevi = [];
        foreach ($obroci as $tipId => $o) {
            $brojevi[] = $stavke[$tipId]['kolicina'] ?? 0;
        }
        $opis = 'Kupovina obroka za ' . Format::mesecGodina($mesec) . ' (' . implode(' + ', $brojevi) . ')';

        try {
            $transakcijaId = (new TransakcijaRepository())->kupiObroke($karticaId, $mesec, $stavke, $danaUMesecu, $najmanje, $opis, $prikazanIznos);

            $ukupno = 0.0;
            foreach ($stavke as $stavka) {
                $ukupno += $stavka['kolicina'] * $stavka['cena'];
            }
            Poruka::postavi('success', 'Obroci za ' . Format::mesecGodina($mesec) . ' su kupljeni (' . implode(' + ', $brojevi)
                . '). Sa kartice je skinuto ' . Format::novac($ukupno) . '.');
            header('Location: obroci.php');
            exit;
        } catch (mysqli_sql_exception $e) {
            // Greška baze je i RuntimeException, pa se hvata prva – njen tekst nije za studenta
            $greske[] = 'Kupovina trenutno nije uspela. Pokušaj ponovo za par minuta.';
        } catch (PromenjenaCenaException $e) {
            // Ništa nije naplaćeno; stranica se prikazuje sa novim cenama i istim količinama
            $greske[] = $e->getMessage() . ' Nov iznos za izabrane obroke je ' . Format::novac($e->noviIznos) . '.';
        } catch (RuntimeException $e) {
            // Poruke iz kupiObroke() su pisane za studenta (nema novca, blokirana kartica, ograničenje)
            $greske[] = $e->getMessage();
        }
    }
}

$menze = (new MenzaRepository())->list();
$opisKategorije = $student->opisKategorije($cenovnik);
$poruka = Poruka::uzmi();
$csrfToken = $auth->generateCsrfToken();

require __DIR__ . '/views/kupovina.view.php';
