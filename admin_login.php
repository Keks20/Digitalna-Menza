<?php
/**
 * LOGIKA: prijava zaposlenih SC-a – administrator i kasir.
 * Izgled je u views/admin_login.view.php.
 *
 * Posle prijave: administrator ide na admin_pocetna.php, kasir na kasir_bonovi.php.
 * Svaki pokušaj prijave se upisuje u dnevnik akcija (admin_dnevnik.php): uspešna prijava, pogrešna lozinka,
 * nepostojeće korisničko ime (upisuje se uneto ime, skraćeno), pauza zbog previše pokušaja, istekao CSRF token.
 * Posle 5 pogrešnih pokušaja za isto ime prijava se zaustavlja na 10 minuta (src/PokusajiPrijave.php).
 * admin_login.php?istekla=1 – zaposleni je odjavljen jer 20 minuta nije bio aktivan (includes/provera_admina.php).
 *
 * Prikaz dobija:
 *   $greska         string  poruka o grešci posle neuspešne prijave ('' ako je nema)
 *   $korisnickoIme  string  ime koje je upisano (da ne kuca ponovo)
 *   $csrfToken      string  skriveno polje csrf_token u formi
 */
require_once __DIR__ . '/src/AdminAuth.php';
require_once __DIR__ . '/src/AdminRepository.php';
require_once __DIR__ . '/src/AdminDnevnikRepository.php';

$adminAuth = new AdminAuth();
if ($adminAuth->check()) {
    header('Location: ' . $adminAuth->pocetnaStrana());
    exit;
}

$greska = '';
$korisnickoIme = '';

// Zaposleni je odjavljen zbog neaktivnosti (na ovoj ili na prethodnoj stranici)
if (isset($_GET['istekla']) || $adminAuth->sesijaIstekla()) {
    $greska = 'Odjavljen si jer ' . BaseAuth::NEAKTIVNOST_MIN . ' minuta nije bilo aktivnosti. Prijavi se ponovo.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $korisnickoIme = trim($_POST['korisnicko_ime'] ?? '');
    $lozinka = $_POST['lozinka'] ?? '';

    $dnevnik = new AdminDnevnikRepository();

    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $greska = 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.';
        $dnevnik->upisiBezPrijave(null, $korisnickoIme, 'prijava', 'Odbijena prijava: neispravan ili istekao CSRF token.');
    } elseif ($korisnickoIme === '' || $lozinka === '') {
        $greska = 'Upiši korisničko ime i lozinku.';
        $dnevnik->upisiBezPrijave(null, $korisnickoIme, 'prijava', 'Odbijena prijava: prazno korisničko ime ili lozinka.');
    } elseif ($adminAuth->login($korisnickoIme, $lozinka)) {
        $prijavljeni = (new AdminRepository())->read($adminAuth->adminId());
        $dnevnik->upisi($prijavljeni, 'prijava', 'Prijava (' . $prijavljeni->nazivUloge() . ').');
        header('Location: ' . $adminAuth->pocetnaStrana());
        exit;
    } else {
        $greska = $adminAuth->getGreska();
        // U dnevnik ide razlog i uneto korisničko ime (skraćeno, samo dozvoljeni znaci) – lozinka nikad
        $neuspeh = $adminAuth->neuspeh() ?? ['razlog' => 'lozinka', 'admin_id' => null, 'pauza_posle' => false];
        $opisi = [
            'pauza' => 'Odbijena prijava: previše pogrešnih pokušaja, prijava je privremeno zaustavljena.',
            'nepostoji' => 'Odbijena prijava: nepostojeće korisničko ime.',
            'lozinka' => 'Odbijena prijava: pogrešna lozinka.',
        ];
        $opis = $opisi[$neuspeh['razlog']] ?? $opisi['lozinka'];
        if ($neuspeh['razlog'] !== 'pauza' && $neuspeh['pauza_posle']) {
            $opis .= ' Posle ovog pokušaja prijava je zaustavljena (' . PokusajiPrijave::PAUZA_MIN . ' min).';
        }
        $dnevnik->upisiBezPrijave($neuspeh['admin_id'], $korisnickoIme, 'prijava', $opis);
    }
}

$csrfToken = $adminAuth->generateCsrfToken();

require __DIR__ . '/views/admin_login.view.php';
