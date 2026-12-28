<?php
/**
 * Automatski test kase – pokreće se iz komandne linije, ne iz pregledača:
 *
 *   D:\xamppp\php\php.exe tests\test_kasa.php
 *
 * Napravi privremenog studenta sa karticom i kupljenim obrocima i proverava pravila izdavanja (src/Kasa.php).
 * Vreme se zadaje (mart 2031), pa rezultat ne zavisi od dana i sata pokretanja. Na kraju briše privremene podatke.
 *
 * Izlaz: OK / GREŠKA za svaku proveru; kod izlaza 0 kad je sve prošlo, 1 kad nije.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/Kasa.php';
require_once __DIR__ . '/../src/Bon.php';
require_once __DIR__ . '/../src/KupljeniObrokRepository.php';
require_once __DIR__ . '/../src/TipObrokaRepository.php';

const RUCAK = TipObroka::RUCAK;
const VECERA = TipObroka::VECERA;

$conn = Database::getInstance();
$kasa = new Kasa();
$kupljeni = new KupljeniObrokRepository();

$brojProvera = 0;
$neuspelih = 0;

function proveri(string $opis, bool $uslov): void
{
    global $brojProvera, $neuspelih;
    $brojProvera++;
    if (!$uslov) {
        $neuspelih++;
    }
    echo ($uslov ? '  OK      ' : '  GREŠKA  ') . $opis . PHP_EOL;
}

/** Proverava ishod i (ako je zadat) deo razloga koji kasir vidi */
function proveriIshod(string $opis, array $rezultat, string $ishod, string $deoRazloga = ''): void
{
    $razlog = $rezultat['razlog'] ?? '';
    proveri($opis . ' – ' . $rezultat['ishod'] . ($razlog !== '' ? ' („' . $razlog . '“)' : ''),
        $rezultat['ishod'] === $ishod && ($deoRazloga === '' || str_contains($razlog, $deoRazloga)));
}

// ---------- Privremeni student i kartica ----------
$oznaka = 'TEST-' . bin2hex(random_bytes(4));
$brojKartice = '98' . str_pad((string)random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
$lozinka = password_hash('test', PASSWORD_DEFAULT);
$email = strtolower($oznaka) . '@test.local';
$stmt = $conn->prepare("INSERT INTO studenti (ime, prezime, broj_indeksa, ustanova, email) VALUES ('Test', ?, ?, 'Test', ?)");
$stmt->bind_param('sss', $oznaka, $oznaka, $email);
$stmt->execute();
$studentId = $conn->insert_id;
$stmt = $conn->prepare("INSERT INTO kartice (student_id, broj_kartice, lozinka_hash, stanje, status) VALUES (?, ?, ?, 0, 'aktivna')");
$stmt->bind_param('iss', $studentId, $brojKartice, $lozinka);
$stmt->execute();
$karticaId = $conn->insert_id;

$menzaId = (int)$conn->query('SELECT MIN(id) FROM menze')->fetch_row()[0];
$kasirId = (int)$conn->query("SELECT MIN(id) FROM admini WHERE uloga = 'kasir'")->fetch_row()[0];

$kupi = fn(int $tip, string $mesec, int $kolicina) => $kupljeni->create([
    'kartica_id' => $karticaId, 'tip_obroka_id' => $tip, 'mesec' => $mesec, 'kolicina' => $kolicina, 'cena_po_obroku' => 100.0,
]);
$preostalo = fn(string $mesec, int $tip): int => array_column($kupljeni->stanjeZaMesec($karticaId, $mesec), 'preostalo', 'tip_obroka_id')[$tip];

echo 'Test kase – privremena kartica ' . $brojKartice . PHP_EOL;

try {
    // ---------- Obroci važe samo u svom mesecu ----------
    echo PHP_EOL . 'Obroci po mesecima' . PHP_EOL;
    $kupi(RUCAK, '2031-02-01', 10);
    proveriIshod('ručak kupljen za prošli mesec', $kasa->proveri($karticaId, RUCAK, vreme: strtotime('2031-03-04 12:00')), 'odbijeno', 'za ovaj mesec');
    proveriIshod('isti ručak poslednjeg dana svog meseca', $kasa->proveri($karticaId, RUCAK, vreme: strtotime('2031-02-28 12:00')), 'moze');
    $kupi(RUCAK, '2031-04-01', 10);
    proveriIshod('ručak kupljen za sledeći mesec još ne važi', $kasa->proveri($karticaId, RUCAK, vreme: strtotime('2031-03-31 12:00')), 'odbijeno', 'za ovaj mesec');
    proveriIshod('ručak za sledeći mesec važi od 1.', $kasa->proveri($karticaId, RUCAK, vreme: strtotime('2031-04-01 12:00')), 'moze');
    proveri('u martu nema preostalih ručkova', $preostalo('2031-03-01', RUCAK) === 0);
    $prosli = date('Y-m-01', strtotime('first day of last month'));
    $kupi(RUCAK, $prosli, 7);
    proveri('istekli obroci prošlog meseca: 7', $kupljeni->istekloProslogMeseca($karticaId) === ['mesec' => $prosli, 'broj' => 7]);
    proveri('istekli obroci se ne broje u preostale ovog meseca', $preostalo(date('Y-m-01'), RUCAK) === 0);

    // ---------- Bez dnevnog ograničenja ----------
    echo PHP_EOL . 'Više obroka istog dana' . PHP_EOL;
    $kupi(RUCAK, '2031-03-01', 5);
    $utorak = strtotime('2031-03-04 12:00');
    $kljuc = fn(int $vreme, int $tip = RUCAK): string => Bon::proveri(Bon::napravi($karticaId, $tip, $vreme), $vreme)['kljuc'];
    $izdaj = fn(int $tip, ?string $bonKljuc, int $vreme): array => $kasa->izdaj($karticaId, $tip, $menzaId, $kasirId, $bonKljuc, $vreme);
    proveriIshod('prvi ručak na bon', $izdaj(RUCAK, $kljuc($utorak), $utorak), 'izdato');
    proveriIshod('drugi ručak istog dana na nov bon', $izdaj(RUCAK, $kljuc($utorak + 60), $utorak + 60), 'izdato');
    proveriIshod('ručni unos broja kartice, prvi put', $izdaj(RUCAK, null, $utorak + 120), 'izdato');
    proveriIshod('ručni unos broja kartice, drugi put istog dana', $izdaj(RUCAK, null, $utorak + 180), 'izdato');
    proveri('od 5 ručkova ostao je 1', $preostalo('2031-03-01', RUCAK) === 1);

    // ---------- Bon važi jednom i 20 sekundi ----------
    echo PHP_EOL . 'QR bon' . PHP_EOL;
    proveriIshod('isti bon drugi put, provera', $kasa->proveri($karticaId, RUCAK, $kljuc($utorak), $utorak + 10), 'odbijeno', 'već iskorišćen');
    proveriIshod('isti bon drugi put, izdavanje', $izdaj(RUCAK, $kljuc($utorak), $utorak + 10), 'odbijeno', 'već iskorišćen');
    proveri('odbijen bon ne troši obrok', $preostalo('2031-03-01', RUCAK) === 1);
    proveriIshod('poslednji ručak', $izdaj(RUCAK, $kljuc($utorak + 240), $utorak + 240), 'izdato');
    proveriIshod('nema više ručkova', $izdaj(RUCAK, $kljuc($utorak + 300), $utorak + 300), 'odbijeno', 'Iskorišćeni su svi');

    $bon = Bon::napravi($karticaId, RUCAK, $utorak);
    proveri('bon star 19 s je ispravan', Bon::proveri($bon, $utorak + 19)['ispravan'] === true);
    proveri('bon star 21 s je istekao', str_contains(Bon::proveri($bon, $utorak + 21)['greska'] ?? '', 'istekao'));
    proveri('bon 5 s u budućnosti prolazi, 6 s ne', Bon::proveri($bon, $utorak - 5)['ispravan'] && !Bon::proveri($bon, $utorak - 6)['ispravan']);
    proveri('ključ isteklog bona se čita, tuđeg i prepravljenog ne', Bon::kljuc($bon, $karticaId) === $kljuc($utorak)
        && Bon::kljuc($bon, $karticaId + 1) === null && Bon::kljuc($bon . 'x', $karticaId) === null);

    // Student otvori stranicu, kod se osveži dok kasir potvrđuje stari bon
    $otvorena = $utorak + 230;
    proveri('stranica vidi da je njen raniji bon iskorišćen', $kupljeni->bonIskoriscen($karticaId, RUCAK, $kljuc($utorak + 250), $otvorena));
    proveri('stranica otvorena posle izdavanja dobija nov bon', !$kupljeni->bonIskoriscen($karticaId, RUCAK, $kljuc($utorak + 250), $utorak + 250));

    // ---------- Vikendom lanč paket umesto večere ----------
    echo PHP_EOL . 'Vikend: lanč paket' . PHP_EOL;
    $kupi(VECERA, '2031-03-01', 10);
    $subota = fn(string $sat): int => strtotime('2031-03-08 ' . $sat);
    $lanc = $izdaj(VECERA, $kljuc($subota('12:00'), VECERA), $subota('12:00'));
    proveriIshod('subota 12:00, bon za večeru', $lanc, 'izdato');
    proveri('obrok se zove „' . $lanc['obrok'] . '“', $lanc['obrok'] === 'Večera – lanč paket');
    proveriIshod('nedelja 14:59, večera', $kasa->proveri($karticaId, VECERA, vreme: strtotime('2031-03-09 14:59')), 'moze');
    proveriIshod('subota 18:00, večera', $izdaj(VECERA, null, $subota('18:00')), 'odbijeno', 'lanč paket se uzima za vreme ručka (11:30–15:00)');
    proveriIshod('utorak 12:00, večera', $izdaj(VECERA, null, $utorak), 'odbijeno', 'Večera se izdaje od 17:30 do 20:30');
    $radniDan = $izdaj(VECERA, null, strtotime('2031-03-04 18:00'));
    proveriIshod('utorak 18:00, večera', $radniDan, 'izdato');
    proveri('radnim danom obrok se zove „' . $radniDan['obrok'] . '“', $radniDan['obrok'] === 'Večera');
    $tipovi = (new TipObrokaRepository())->list();
    proveri('subota 12:00: služi se ručak', (int)(Kasa::trenutniObrok($tipovi, $subota('12:00'))->id ?? 0) === RUCAK);
    proveri('subota 18:00: ne služi se ništa', Kasa::trenutniObrok($tipovi, $subota('18:00')) === null);
    proveri('utorak 18:00: služi se večera', (int)(Kasa::trenutniObrok($tipovi, strtotime('2031-03-04 18:00'))->id ?? 0) === VECERA);
} catch (Throwable $e) {
    proveri('neočekivana greška: ' . get_class($e) . ': ' . $e->getMessage(), false);
} finally {
    // ---------- Brisanje privremenih podataka ----------
    $conn->query('DELETE FROM iskorisceni_obroci WHERE kartica_id = ' . (int)$karticaId);
    $conn->query('DELETE FROM kupljeni_obroci WHERE kartica_id = ' . (int)$karticaId);
    $conn->query('DELETE FROM kartice WHERE id = ' . (int)$karticaId);
    $conn->query('DELETE FROM studenti WHERE id = ' . (int)$studentId);
}

$ostalo = (int)$conn->query('SELECT COUNT(*) FROM kartice WHERE id = ' . (int)$karticaId)->fetch_row()[0];
proveri('privremeni podaci su obrisani', $ostalo === 0);

echo PHP_EOL . ($neuspelih === 0 ? 'Sve provere su prošle' : 'Neuspelih provera: ' . $neuspelih) . ' (' . $brojProvera . ' ukupno).' . PHP_EOL;
exit($neuspelih === 0 ? 0 : 1);
