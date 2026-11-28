<?php
/**
 * Uključi na vrh svake stranice koja je samo za prijavljene studente:
 *   require_once __DIR__ . '/includes/provera_prijave.php';
 * Posle toga su dostupni $auth, $studentId, $karticaId i $zvonce.
 *
 * $zvonce su podaci za zvonce u zaglavlju svake stranice (views/delovi/korisnik.php):
 *   ['neprocitano' => 2,                 broj obaveštenja koja student još nije video (opšta + lična)
 *    'poruke' => [[naslov, tekst, kreirano, ciljna_grupa, menza, dom, novo], ...],   poslednjih 5, najnovije prvo
 *    'licna' => [...],                   lična obaveštenja (src/LicnaObavestenja.php), ciljna_grupa = 'licno'
 *    'csrf' => '...']                    token kojim js/zvonce.js javlja da su obaveštenja pročitana
 *
 * Ako je administrator u međuvremenu blokirao karticu (admin_studenti.php), student se odjavljuje
 * na prvom sledećem kliku, pa ne može dalje da dopunjuje karticu, kupuje obroke ni plaća smeštaj.
 */
require_once __DIR__ . '/../src/Auth.php';
require_once __DIR__ . '/../src/KarticaRepository.php';
require_once __DIR__ . '/../src/ObavestenjeRepository.php';
require_once __DIR__ . '/../src/StudentRepository.php';
require_once __DIR__ . '/../src/LicnaObavestenja.php';

$auth = new Auth();
if (!$auth->check()) {
    // Posle 20 minuta bez aktivnosti student je odjavljen, pa prijava to i kaže
    header('Location: login.php' . ($auth->sesijaIstekla() ? '?istekla=1' : ''));
    exit;
}

$studentId = $auth->studentId();
$karticaId = $auth->karticaId();

$karticaUSesiji = (new KarticaRepository())->read($karticaId);
if (!$karticaUSesiji || !$karticaUSesiji->jeAktivna()) {
    $auth->logout();
    header('Location: login.php?blokirana=1');
    exit;
}
unset($karticaUSesiji);

// IPS uplate kojima je prošao rok za potvrdu postaju 'isteklo' pre nego što stranica pročita uplate
require_once __DIR__ . '/../src/TransakcijaRepository.php';
(new TransakcijaRepository())->oznaciIstekleUplate();

// Zvonce: opšta obaveštenja (SC, menze, dom) i lična (uplata, stanarina, malo obroka) u jednoj listi
$obavestenjaZaZvonce = new ObavestenjeRepository();
$licnaZaZvonce = (new LicnaObavestenja())->zaStudenta((new StudentRepository())->read($studentId), $karticaId);
$zvonce = [
    'neprocitano' => $obavestenjaZaZvonce->brojNeprocitanih($studentId) + LicnaObavestenja::brojNovih($licnaZaZvonce),
    'poruke' => LicnaObavestenja::spoji($obavestenjaZaZvonce->zaStudenta($studentId, 5), $licnaZaZvonce, 5),
    'licna' => $licnaZaZvonce,
    'csrf' => $auth->generateCsrfToken(),
];
unset($obavestenjaZaZvonce, $licnaZaZvonce);
