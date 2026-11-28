<?php
/**
 * LOGIKA: prijava studenta brojem kartice i lozinkom.
 * Izgled je u views/login.view.php.
 *
 * Posle 5 pogrešnih pokušaja za istu karticu prijava se zaustavlja na 10 minuta (src/PokusajiPrijave.php).
 * login.php?istekla=1 – student je odjavljen jer 20 minuta nije bio aktivan (includes/provera_prijave.php).
 *
 * POST polja: broj_kartice, lozinka, zapamti (1 = "Zapamti me"), csrf_token.
 * "Zapamti me" pamti samo broj kartice u kolačiću na 30 dana (Auth::zapamtiBrojKartice); prijava bez
 * štikliranja briše kolačić. "Zaboravljena lozinka?" je samo prozor sa uputstvom (lozinku daje šalter SC-a).
 *
 * Prikaz dobija:
 *   $greska       string  poruka o grešci ('' ako je nema)
 *   $brojKartice  string  upisan ili zapamćen broj kartice, npr. "0012 3456 7890"
 *   $zapamti      bool    da li je kućica "Zapamti me" štiklirana
 *   $csrfToken    string
 */
require_once __DIR__ . '/src/Auth.php';

$auth = new Auth();
if ($auth->check()) {
    header('Location: pocetna.php');
    exit;
}

$greska = '';
// Zapamćen broj kartice sa ovog uređaja popunjava polje, a kućica je tada štiklirana
$brojKartice = $auth->zapamcenBrojKartice();
$zapamti = $brojKartice !== '';

// Student je odjavljen zbog neaktivnosti (na ovoj ili na prethodnoj stranici)
if (isset($_GET['istekla']) || $auth->sesijaIstekla()) {
    $greska = 'Odjavljen si jer ' . BaseAuth::NEAKTIVNOST_MIN . ' minuta nije bilo aktivnosti. Prijavi se ponovo.';
}

// Student je odjavljen jer mu je kartica blokirana dok je bio prijavljen (includes/provera_prijave.php)
if (isset($_GET['blokirana'])) {
    $greska = 'Kartica je blokirana. Javi se na šalter Studentskog centra.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $brojKartice = trim((string)($_POST['broj_kartice'] ?? ''));
    $lozinka = (string)($_POST['lozinka'] ?? '');
    $zapamti = ($_POST['zapamti'] ?? '') === '1';

    if (!$auth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $greska = 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.';
    } elseif ($auth->login($brojKartice, $lozinka)) {
        $auth->zapamtiBrojKartice($brojKartice, $zapamti);
        header('Location: pocetna.php');
        exit;
    } else {
        $greska = $auth->getGreska();
    }
}

$csrfToken = $auth->generateCsrfToken();

require __DIR__ . '/views/login.view.php';
