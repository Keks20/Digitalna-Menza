<?php
/**
 * Uključi na vrh svake stranice koja je samo za zaposlene SC-a.
 * PRE uključivanja navedi koje uloge smeju na stranicu:
 *
 *   $dozvoljeneUloge = ['admin'];            // samo administrator (podrazumevano)
 *   $dozvoljeneUloge = ['admin', 'kasir'];   // i kasir
 *   require_once __DIR__ . '/includes/provera_admina.php';
 *
 * Posle toga su dostupni $adminAuth, $adminId, $admin (objekat Admin), $dnevnik (AdminDnevnikRepository) i $zvonceAdmina.
 *
 * U dnevnik akcija se ovde upisuju odjava zbog neaktivnosti i pokušaj otvaranja strane bez prava (npr. kasir na
 * administratorskoj strani) – ishod 'odbijeno'.
 *
 * $zvonceAdmina su podaci za zvonce u zaglavlju (views/delovi/korisnik.php):
 *   ['na_cekanju' => 2]   koliko IPS uplata čeka potvrdu banke; null za kasira (kasir nema zvonce)
 */
require_once __DIR__ . '/../src/AdminAuth.php';
require_once __DIR__ . '/../src/AdminRepository.php';
require_once __DIR__ . '/../src/AdminDnevnikRepository.php';

$dozvoljeneUloge = $dozvoljeneUloge ?? ['admin'];

$adminAuth = new AdminAuth();
$dnevnik = new AdminDnevnikRepository();

// Nije prijavljen kao zaposleni -> na administratorsku prijavu
if (!$adminAuth->check()) {
    $istekao = $adminAuth->istekaoNalogId() !== null ? (new AdminRepository())->read($adminAuth->istekaoNalogId()) : null;
    if ($istekao) {
        $dnevnik->upisi($istekao, 'odjava', 'Odjava zbog neaktivnosti (' . BaseAuth::NEAKTIVNOST_MIN . ' min).');
    }
    // Posle 20 minuta bez aktivnosti zaposleni je odjavljen, pa prijava to i kaže
    header('Location: admin_login.php' . ($adminAuth->sesijaIstekla() ? '?istekla=1' : ''));
    exit;
}

// Prijavljen je, ali njegova uloga ne sme ovde (npr. kasir na unos jelovnika) -> na njegovu početnu
if (!$adminAuth->imaUlogu($dozvoljeneUloge)) {
    $bezPrava = (new AdminRepository())->read((int)$adminAuth->adminId());
    if ($bezPrava) {
        $dnevnik->odbijeno($bezPrava, 'pristup', 'Pokušaj otvaranja strane ' . basename((string)($_SERVER['SCRIPT_NAME'] ?? ''))
            . ' bez prava (uloga: ' . $bezPrava->nazivUloge() . ').');
    }
    header('Location: ' . $adminAuth->pocetnaStrana());
    exit;
}

$adminId = $adminAuth->adminId();
$admin = (new AdminRepository())->read($adminId);

// Nalog je obrisan u međuvremenu -> odjava
if (!$admin) {
    $adminAuth->logout();
    header('Location: admin_login.php');
    exit;
}

// IPS uplate kojima je prošao rok za potvrdu postaju 'isteklo' pre nego što stranica pročita uplate
require_once __DIR__ . '/../src/TransakcijaRepository.php';
$uplateZaZvonce = new TransakcijaRepository();
$uplateZaZvonce->oznaciIstekleUplate();

// Zvonce u zaglavlju (views/delovi/korisnik.php): administrator vidi koliko IPS uplata čeka potvrdu banke
$zvonceAdmina = $admin->jeAdmin() ? ['na_cekanju' => $uplateZaZvonce->brojUplataNaCekanju()] : null;
unset($uplateZaZvonce);
