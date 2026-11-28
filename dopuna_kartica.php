<?php
/**
 * LOGIKA: dopuna kartice – korak 2a: plaćanje platnom karticom (simulacija banke).
 * Izgled je u views/dopuna_kartica.view.php.
 *
 * Dolazi se samo iz dopuna.php (iznos i način su u sesiji); inače povratak na dopuna.php.
 * Podaci platne kartice se ne čuvaju – u opisu transakcije ostaju samo poslednje 4 cifre.
 * Na blokiranu studentsku karticu se ne prima uplata: provera je pre naplate, pa se platna kartica ni ne zadužuje.
 * Ako banka odobri naplatu, a upis uplate ne uspe, uplata ostaje u evidenciji kao 'odbijeno' (novac nije skinut).
 *
 * POST "akcija":
 *   plati     – broj_kartice, ime_na_kartici, istek (MM/GG), cvc -> dopuna_uspesno.php?id=...
 *   odustani  – povratak na dopuna.php
 *
 * Prikaz dobija:
 *   $student, $kartica     Student, Kartica
 *   $iznos                 float     iznos dopune
 *   $novoStanje            float     stanje posle uplate
 *   $imeNaKartici          string    upisano ime (broj kartice i CVC se nikad ne vraćaju u formu)
 *   $greskePolja           array     ['broj' => '...', 'ime' => '...', 'istek' => '...', 'cvc' => '...']
 *   $greska                string    poruka banke kad odbije plaćanje ('' ako je nema)
 *   $csrfToken             string
 */
require_once __DIR__ . '/includes/provera_prijave.php';
require_once __DIR__ . '/src/StudentRepository.php';
require_once __DIR__ . '/src/KarticaRepository.php';
require_once __DIR__ . '/src/TransakcijaRepository.php';
require_once __DIR__ . '/src/PlatniSistem.php';
require_once __DIR__ . '/src/Dopuna.php';
require_once __DIR__ . '/src/Poruka.php';
require_once __DIR__ . '/src/Format.php';

$dopuna = Dopuna::trenutna();
if (!$dopuna || $dopuna['nacin'] !== 'platna_kartica') {
    header('Location: dopuna.php');
    exit;
}

$student = (new StudentRepository())->read($studentId);
$kartica = (new KarticaRepository())->read($karticaId);
$iznos = (float)$dopuna['iznos'];
$novoStanje = $kartica->stanje + $iznos;

/**
 * Banka je odobrila naplatu, ali uplata na studentsku karticu nije upisana: u evidenciju ide kao 'odbijeno'
 * (naplata platne kartice se poništava, stanje studentske kartice se ne menja).
 * Ako ni ovaj upis ne uspe (baza ne radi), greška se samo beleži u PHP dnevnik.
 */
function zabeleziNeuspeluUplatu(TransakcijaRepository $transakcije, int $karticaId, float $iznos, string $opis): void
{
    try {
        $transakcije->zabeleziUplatu($karticaId, $iznos, 'platna_kartica', 'odbijeno', $opis . ' – nije uspela, novac nije skinut');
    } catch (mysqli_sql_exception $e) {
        error_log('Digitalna menza: neuspela uplata nije upisana: ' . $e->getMessage());
    }
}

$imeNaKartici = '';
$greskePolja = [];
$greska = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = $_POST['akcija'] ?? '';

    if (!$auth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $greska = 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.';
    } elseif ($akcija === 'odustani') {
        Dopuna::zavrsi();
        Poruka::postavi('danger', 'Plaćanje je otkazano – novac nije skinut.');
        header('Location: dopuna.php');
        exit;
    } elseif ($akcija === 'plati') {
        $brojKartice = (string)($_POST['broj_kartice'] ?? '');
        $imeNaKartici = trim((string)($_POST['ime_na_kartici'] ?? ''));
        $istek = (string)($_POST['istek'] ?? '');
        $cvc = (string)($_POST['cvc'] ?? '');

        $platniSistem = new PlatniSistem();
        $greskePolja = $platniSistem->proveriPodatke($brojKartice, $imeNaKartici, $istek, $cvc);

        // Na blokiranu karticu se ne prima nijedna uplata, pa se platna kartica tada ni ne naplaćuje
        $karticaSada = (new KarticaRepository())->read($karticaId);
        if (empty($greskePolja) && (!$karticaSada || !$karticaSada->jeAktivna())) {
            $greska = 'Kartica je blokirana – obratite se Studentskom centru. Platna kartica nije zadužena.';
        } elseif (empty($greskePolja)) {
            $transakcije = new TransakcijaRepository();
            $opis = 'Dopuna kartice — platna kartica •••• ' . PlatniSistem::poslednjeCetiri($brojKartice);
            $odgovor = $platniSistem->naplati($brojKartice, $iznos);

            if ($odgovor['odobreno']) {
                try {
                    $id = $transakcije->uplati($karticaId, $iznos, 'platna_kartica', $opis);
                    Dopuna::zavrsi();
                    header('Location: dopuna_uspesno.php?id=' . $id);
                    exit;
                } catch (mysqli_sql_exception $e) {
                    // Greška baze je i RuntimeException, pa se hvata prva – njen tekst nije za studenta
                    zabeleziNeuspeluUplatu($transakcije, $karticaId, $iznos, $opis);
                    $greska = 'Uplata trenutno nije uspela – novac nije skinut. Pokušaj ponovo za par minuta.';
                } catch (RuntimeException $e) {
                    // Poruka iz uplati() je pisana za studenta (npr. kartica je u međuvremenu blokirana)
                    zabeleziNeuspeluUplatu($transakcije, $karticaId, $iznos, $opis);
                    $greska = $e->getMessage() . ' Novac nije skinut.';
                }
            } else {
                // Odbijena uplata ostaje u evidenciji (vidi je i administrator), stanje se ne menja
                $transakcije->zabeleziUplatu($karticaId, $iznos, 'platna_kartica', 'odbijeno', $opis);
                $greska = $odgovor['poruka'];
            }
        }
    }
}

$csrfToken = $auth->generateCsrfToken();

require __DIR__ . '/views/dopuna_kartica.view.php';
