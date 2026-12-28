<?php
/**
 * LOGIKA: provera QR bonova i izdavanje obroka na kasi.
 * Izgled je u views/kasir_bonovi.view.php. Na stranicu smeju kasir i administrator.
 *
 * Tok:
 *   1. kasir izabere menzu u kojoj radi (pamti se u sesiji)
 *   2. skenira QR bon kamerom ili čitačem (akcija=skeniraj, polje bon)
 *      ili upiše broj kartice kad kamera ne radi (akcija=kartica, polja broj_kartice i tip_obroka)
 *   3. ako obrok sme da se izda, vidi studenta i koliko mu ostaje -> akcija=izdaj (ili akcija=odustani)
 * Svaki POST se završava preusmeravanjem na kasir_bonovi.php (Post/Redirect/Get).
 *
 * Prikaz dobija:
 *   $admin            Admin           ime_prezime, inicijali(), nazivUloge()
 *   $menze            array           [['id' => 1, 'naziv' => 'Menza Ekonomski', ...], ...] za izbor menze
 *   $menza            array           menza u kojoj kasa radi (isti oblik)
 *   $tipovi           TipObroka[]
 *   $trenutniObrok    TipObroka|null  obrok koji se sada služi (null = van radnog vremena)
 *   $vikend           bool            subota ili nedelja – večera se izdaje kao lanč paket, u vreme ručka
 *   $rezultat         array|null      poslednja provera, prikazuje se jednom:
 *                                     ['ishod' => 'moze'|'izdato'|'odbijeno', 'razlog' => '...',
 *                                      'student' => 'Marko Marković', 'broj_kartice' => '001234567890', 'obrok' => 'Ručak',
 *                                      'kupljeno' => 10, 'preostalo_posle' => 6, 'skenirano' => '12:41:08']
 *                                     'moze' = čeka potvrdu kasira (dugme "Potvrdi izdavanje")
 *   $danasBrojevi     array           [tip_obroka_id => ['izdato' => 148, 'ima_obrok' => 220]] za ovu menzu danas
 *   $skeniranja       array           poslednjih 8 provera na ovoj kasi, najnovija prva:
 *                                     [['vreme' => '12:41', 'student' => '...', 'obrok' => 'Ručak', 'ishod' => 'izdato', 'razlog' => ''], ...]
 *   $csrfToken        string
 *
 * Imena polja (POST): akcija, csrf_token, bon, broj_kartice, tip_obroka; izbor menze je GET ?menza=<id>
 * Svaki pokušaj na kasi se upisuje u dnevnik akcija (akcija 'kasa'): izdat obrok (u istoj transakciji sa izdavanjem),
 * odbijeno izdavanje sa razlogom (blokirana kartica, van radnog vremena, iskorišćen bon, nema obroka, nepoznat QR kod),
 * istekao CSRF token, nepoznata akcija i promena menze. Tekst QR bona se ne upisuje.
 */
$dozvoljeneUloge = ['kasir', 'admin'];
require_once __DIR__ . '/includes/provera_admina.php';
require_once __DIR__ . '/src/MenzaRepository.php';
require_once __DIR__ . '/src/TipObrokaRepository.php';
require_once __DIR__ . '/src/Kasa.php';
require_once __DIR__ . '/src/Bon.php';
require_once __DIR__ . '/src/Format.php';

/** Koliko sekundi kasir ima da potvrdi izdavanje posle skeniranja */
const ROK_ZA_POTVRDU = 120;
const BROJ_SKENIRANJA = 8;

$kasa = new Kasa();
$menze = (new MenzaRepository())->list();
$tipovi = (new TipObrokaRepository())->list();
$trenutniObrok = Kasa::trenutniObrok($tipovi);

$_SESSION['kasa'] = $_SESSION['kasa'] ?? ['menza_id' => null, 'provera' => null, 'rezultat' => null, 'skeniranja' => []];
$stanjeKase = &$_SESSION['kasa'];

// ---------- Menza u kojoj kasa radi ----------
$menzePoId = [];
foreach ($menze as $m) {
    $menzePoId[(int)$m['id']] = $m;
}
if (isset($_GET['menza']) && isset($menzePoId[(int)$_GET['menza']])) {
    if ((int)$_GET['menza'] !== (int)$stanjeKase['menza_id']) {
        $dnevnik->upisi($admin, 'kasa', 'Kasa prebačena u menzu „' . $menzePoId[(int)$_GET['menza']]['naziv'] . '“.');
    }
    $stanjeKase['menza_id'] = (int)$_GET['menza'];
    $stanjeKase['provera'] = null;
    header('Location: kasir_bonovi.php');
    exit;
}
if (!isset($menzePoId[(int)$stanjeKase['menza_id']])) {
    $stanjeKase['menza_id'] = (int)$menze[0]['id'];
}
$menza = $menzePoId[$stanjeKase['menza_id']];

/** Upis u "Poslednja skeniranja" (čuva se u sesiji kase) */
function zapamtiSkeniranje(array &$stanjeKase, array $rezultat): void
{
    array_unshift($stanjeKase['skeniranja'], [
        'vreme' => date('H:i'),
        'student' => $rezultat['student'] ?? 'Nepoznato',
        'obrok' => $rezultat['obrok'] ?? '',
        'ishod' => $rezultat['ishod'],
        'razlog' => $rezultat['ishod'] === 'izdato' ? '' : ($rezultat['razlog'] ?? ''),
    ]);
    $stanjeKase['skeniranja'] = array_slice($stanjeKase['skeniranja'], 0, BROJ_SKENIRANJA);
}

/**
 * Odbijeno izdavanje u dnevnik akcija: razlog, student i kartica (kad su poznati), obrok i menza.
 * Tekst QR bona se ne upisuje.
 */
function zabeleziOdbijeno(AdminDnevnikRepository $dnevnik, Admin $admin, array $rezultat, string $menza): void
{
    $ko = isset($rezultat['student']) ? $rezultat['student'] . ' (' . Format::brojKartice((string)$rezultat['broj_kartice']) . ')' : '';
    $dnevnik->odbijeno($admin, 'kasa', 'Odbijeno izdavanje' . (isset($rezultat['obrok']) ? ' – ' . mb_strtolower($rezultat['obrok']) : '')
        . ($ko !== '' ? ', ' . $ko : '') . ', ' . $menza . ': ' . ($rezultat['razlog'] ?? 'nepoznat razlog'));
}

/** Posle provere: ako može, čeka se potvrda kasira (uz ključ skeniranog bona); ako ne može, odmah u spisak skeniranja */
function posleProvere(array &$stanjeKase, array $rezultat, ?string $bonKljuc = null): void
{
    $rezultat['skenirano'] = date('H:i:s');
    if ($rezultat['ishod'] === 'moze') {
        $stanjeKase['provera'] = [
            'kartica_id' => $rezultat['kartica_id'],
            'tip_obroka_id' => $rezultat['tip_obroka_id'],
            'bon_kljuc' => $bonKljuc,
            'vreme' => time(),
        ];
    } else {
        $stanjeKase['provera'] = null;
        zapamtiSkeniranje($stanjeKase, $rezultat);
    }
    $stanjeKase['rezultat'] = $rezultat;
}

// ---------- Akcije ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = (string)($_POST['akcija'] ?? '');

    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $dnevnik->odbijenToken($admin, 'kasa', $akcija);
        $stanjeKase['rezultat'] = ['ishod' => 'odbijeno', 'razlog' => 'Sesija je istekla. Osveži stranicu i skeniraj ponovo.', 'skenirano' => date('H:i:s')];

    } elseif ($akcija === 'skeniraj') {
        $bon = Bon::proveri((string)($_POST['bon'] ?? ''));
        $rezultatProvere = !$bon['ispravan']
            ? ['ishod' => 'odbijeno', 'razlog' => 'Nepoznat ili neispravan QR kod (' . $bon['greska'] . ')']
            : $kasa->proveri($bon['kartica_id'], $bon['tip_obroka_id'], $bon['kljuc']);
        if ($rezultatProvere['ishod'] !== 'moze') {
            zabeleziOdbijeno($dnevnik, $admin, $rezultatProvere, $menza['naziv']);
        }
        if (!$bon['ispravan']) {
            $rezultatProvere['razlog'] = $bon['greska'];
        }
        posleProvere($stanjeKase, $rezultatProvere, $bon['kljuc'] ?? null);

    } elseif ($akcija === 'kartica') {
        // Rezervni put kad kamera ne radi: broj kartice + obrok (podrazumevano onaj koji se sada služi)
        $broj = Kasa::ocistiBrojKartice((string)($_POST['broj_kartice'] ?? ''));
        $tipId = (int)($_POST['tip_obroka'] ?? ($trenutniObrok->id ?? 0));
        $karticaId = $broj !== null ? $kasa->karticaPoBroju($broj) : null;

        if ($broj === null) {
            $rezultatProvere = ['ishod' => 'odbijeno', 'razlog' => 'Broj kartice ima 12 cifara.'];
        } elseif ($karticaId === null) {
            $rezultatProvere = ['ishod' => 'odbijeno', 'razlog' => 'Kartica ' . Format::brojKartice($broj) . ' ne postoji.'];
        } else {
            $rezultatProvere = $kasa->proveri($karticaId, $tipId);
        }
        if ($rezultatProvere['ishod'] !== 'moze') {
            zabeleziOdbijeno($dnevnik, $admin, $rezultatProvere + ['razlog' => ''], $menza['naziv'] . ', unos broja kartice');
        }
        posleProvere($stanjeKase, $rezultatProvere);

    } elseif ($akcija === 'izdaj') {
        $provera = $stanjeKase['provera'];
        if ($provera === null || time() - $provera['vreme'] > ROK_ZA_POTVRDU) {
            $dnevnik->odbijeno($admin, 'kasa', 'Odbijeno izdavanje, ' . $menza['naziv'] . ': provera je istekla ili nije urađena.');
            $stanjeKase['rezultat'] = ['ishod' => 'odbijeno', 'razlog' => 'Provera je istekla – skeniraj bon ponovo.', 'skenirano' => date('H:i:s')];
        } else {
            // Izdavanje i zapis u dnevniku u istoj transakciji; odbijeno (npr. bon u međuvremenu iskorišćen) se upisuje posebno
            $rezultat = $kasa->izdaj($provera['kartica_id'], $provera['tip_obroka_id'], (int)$menza['id'], $adminId, $provera['bon_kljuc'] ?? null, null,
                $dnevnik->zapis($admin, 'kasa', fn($r) => 'Izdat obrok – ' . mb_strtolower($r['obrok']) . ', ' . $r['student'] . ' ('
                    . Format::brojKartice((string)$r['broj_kartice']) . '), ' . $menza['naziv'] . '; preostalo ' . (int)$r['preostalo_posle'] . '.'));
            if ($rezultat['ishod'] !== 'izdato') {
                zabeleziOdbijeno($dnevnik, $admin, $rezultat, $menza['naziv']);
            }
            $rezultat['skenirano'] = date('H:i:s');
            zapamtiSkeniranje($stanjeKase, $rezultat);
            $stanjeKase['rezultat'] = $rezultat;
        }
        $stanjeKase['provera'] = null;

    } elseif ($akcija === 'odustani') {
        $stanjeKase['provera'] = null;
        $stanjeKase['rezultat'] = null;
    } else {
        $dnevnik->odbijeno($admin, 'kasa', 'Odbijen zahtev na kasi: nepoznata akcija.');
    }

    header('Location: kasir_bonovi.php');
    exit;
}

// ---------- Prikaz ----------
// Rezultat se prikazuje jednom; "moze" ostaje dok kasir ne potvrdi ili odustane
$rezultat = $stanjeKase['rezultat'];
if ($rezultat !== null && $rezultat['ishod'] !== 'moze') {
    $stanjeKase['rezultat'] = null;
}
if ($rezultat !== null && $rezultat['ishod'] === 'moze'
    && ($stanjeKase['provera'] === null || time() - $stanjeKase['provera']['vreme'] > ROK_ZA_POTVRDU)) {
    $rezultat = null;
    $stanjeKase['rezultat'] = null;
    $stanjeKase['provera'] = null;
}

$vikend = TipObroka::jeVikend();
$danasBrojevi = $kasa->danasUMenzi((int)$menza['id']);
$skeniranja = $stanjeKase['skeniranja'];
$csrfToken = $adminAuth->generateCsrfToken();

require __DIR__ . '/views/kasir_bonovi.view.php';
