<?php
/**
 * Automatski test novca – pokreće se iz komandne linije, ne iz pregledača:
 *
 *   D:\xamppp\php\php.exe tests\test_novac.php
 *
 * Napravi privremenog studenta sa karticom i ugovorom u domu, prođe sve tokove koji menjaju stanje kartice
 * (uplata, IPS uplata i potvrda, kupovina obroka, stanarina, refundacija) i greške koje ne smeju da promene stanje
 * (nema novca, refundacija posle kupovine, dupla potvrda, blokirana kartica). Posle svakog koraka proverava pravilo:
 *   stanje kartice = zbir njenih uspešnih transakcija.
 * Cene za samofinansirajuće (src/Cenovnik.php): promena faktora ne menja ranije kupljene obroke, ručna cena se naplaćuje,
 * kupovina sa zastarelim iznosom se odbija. Podešavanja i cene obroka se na kraju vraćaju na početne.
 * Na kraju proverava isto pravilo za sve kartice u bazi i briše privremene podatke.
 *
 * Izlaz: OK / GREŠKA za svaku proveru; kod izlaza 0 kad je sve prošlo, 1 kad nije.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../src/Database.php';
require_once __DIR__ . '/../src/TransakcijaRepository.php';
require_once __DIR__ . '/../src/StudentRepository.php';
require_once __DIR__ . '/../src/Cenovnik.php';

$conn = Database::getInstance();
$repo = new TransakcijaRepository();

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

/** Stanje kartice i zbir njenih uspešnih transakcija */
function stanjeIZbir(int $karticaId): array
{
    global $conn;
    $stmt = $conn->prepare(
        "SELECT k.stanje, COALESCE(SUM(CASE WHEN t.status = 'uspesno' THEN t.iznos END), 0) AS zbir
         FROM kartice k LEFT JOIN transakcije t ON t.kartica_id = k.id
         WHERE k.id = ? GROUP BY k.id"
    );
    $stmt->bind_param('i', $karticaId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    return [round((float)$row['stanje'], 2), round((float)$row['zbir'], 2)];
}

/** Proverava očekivano stanje i pravilo stanje = zbir */
function proveriStanje(int $karticaId, float $ocekivano, string $posle): void
{
    [$stanje, $zbir] = stanjeIZbir($karticaId);
    proveri($posle . ': stanje je ' . number_format($ocekivano, 2, '.', '') . ' (jeste ' . number_format($stanje, 2, '.', '') . ')',
        abs($stanje - $ocekivano) < 0.005);
    proveri($posle . ': stanje = zbir uspešnih transakcija', abs($stanje - $zbir) < 0.005);
}

/** Izvršava $radnja i proverava da je bacila RuntimeException (poruku za studenta) */
function ocekujGresku(string $opis, callable $radnja): void
{
    try {
        $radnja();
        proveri($opis . ' – odbijeno', false);
    } catch (mysqli_sql_exception $e) {
        proveri($opis . ' – odbijeno porukom za studenta (dobijena greška baze: ' . $e->getMessage() . ')', false);
    } catch (RuntimeException $e) {
        proveri($opis . ' – odbijeno („' . $e->getMessage() . '“)', true);
    }
}

// ---------- Privremeni student, kartica i ugovor ----------
$oznaka = 'TEST-' . bin2hex(random_bytes(4));
$brojKartice = '99' . str_pad((string)random_int(0, 9999999999), 10, '0', STR_PAD_LEFT);
$lozinka = password_hash('test', PASSWORD_DEFAULT);
$email = strtolower($oznaka) . '@test.local';
$ustanova = 'Test';

$stmt = $conn->prepare('INSERT INTO studenti (ime, prezime, broj_indeksa, ustanova, email) VALUES (?, ?, ?, ?, ?)');
$ime = 'Test';
$stmt->bind_param('sssss', $ime, $oznaka, $oznaka, $ustanova, $email);
$stmt->execute();
$studentId = $conn->insert_id;

$stmt = $conn->prepare('INSERT INTO kartice (student_id, broj_kartice, lozinka_hash, stanje, status) VALUES (?, ?, ?, 0, \'aktivna\')');
$stmt->bind_param('iss', $studentId, $brojKartice, $lozinka);
$stmt->execute();
$karticaId = $conn->insert_id;

$sobaId = (int)$conn->query('SELECT MIN(id) FROM sobe')->fetch_row()[0];
$stmt = $conn->prepare(
    "INSERT INTO smestaj_ugovori (student_id, soba_id, skolska_godina, mesecna_cena, vazi_od, vazi_do, aktivan)
     VALUES (?, ?, '2026/27', 2800.00, CURDATE() - INTERVAL 1 MONTH, CURDATE() + INTERVAL 6 MONTH, 1)"
);
$stmt->bind_param('ii', $studentId, $sobaId);
$stmt->execute();
$ugovorId = $conn->insert_id;

$stmt = $conn->prepare(
    "INSERT INTO smestaj_zaduzenja (ugovor_id, mesec, iznos, rok_placanja, placeno)
     VALUES (?, DATE_FORMAT(CURDATE(), '%Y-%m-01'), 2800.00, DATE_FORMAT(CURDATE(), '%Y-%m-20'), 0)"
);
$stmt->bind_param('i', $ugovorId);
$stmt->execute();
$zaduzenjeId = $conn->insert_id;

$sledeciMesec = date('Y-m-01', strtotime('first day of next month'));
$cenaRucka = (float)$conn->query('SELECT cena FROM tipovi_obroka WHERE id = 2')->fetch_row()[0];

// Početna podešavanja i cene obroka – vraćaju se na kraju testa
$pocetnaPodesavanja = (new PodesavanjaRepository())->sva();
$pocetneCene = $conn->query('SELECT id, cena, cena_samofinansiranje FROM tipovi_obroka')->fetch_all(MYSQLI_ASSOC);

/** Cena po obroku zapamćena u paketu kupljenom datom transakcijom */
function cenaUPaketu(int $transakcijaId): float
{
    global $conn;
    return round((float)$conn->query('SELECT cena_po_obroku FROM kupljeni_obroci WHERE transakcija_id = ' . $transakcijaId)->fetch_row()[0], 2);
}

echo 'Test novca – privremena kartica ' . $brojKartice . PHP_EOL;

try {
    // ---------- Uplate ----------
    echo PHP_EOL . 'Uplata platnom karticom' . PHP_EOL;
    $uplata1 = $repo->uplati($karticaId, 5000, 'platna_kartica', 'Test: dopuna 5000');
    proveriStanje($karticaId, 5000, 'posle uplate 5000');

    echo PHP_EOL . 'IPS uplata: čeka potvrdu, potvrda, dupla potvrda' . PHP_EOL;
    $ips = $repo->zabeleziUplatu($karticaId, 1000, 'ips_qr', 'ceka_potvrdu', 'Test: IPS 1000');
    proveriStanje($karticaId, 5000, 'uplata koja čeka ne menja stanje');
    proveri('potvrda IPS uplate uspeva', $repo->potvrdiUplatu($ips) === true);
    proveriStanje($karticaId, 6000, 'posle potvrde IPS uplate');
    proveri('druga potvrda iste uplate se odbija', $repo->potvrdiUplatu($ips) === false);
    proveriStanje($karticaId, 6000, 'posle druge potvrde');

    // ---------- Kupovina obroka ----------
    echo PHP_EOL . 'Kupovina obroka' . PHP_EOL;
    $repo->kupiObroke($karticaId, $sledeciMesec, [2 => ['kolicina' => 10, 'cena' => $cenaRucka]], 31, TipObroka::NAJMANJE_DO_20, 'Test: 10 ručkova');
    proveriStanje($karticaId, 6000 - 10 * $cenaRucka, 'posle kupovine 10 ručkova');
    $stanjePosleKupovine = 6000 - 10 * $cenaRucka;

    ocekujGresku('kupovina skuplja od stanja', function () use ($repo, $karticaId, $sledeciMesec) {
        $repo->kupiObroke($karticaId, $sledeciMesec, [1 => ['kolicina' => 10, 'cena' => 100000]], 31, TipObroka::NAJMANJE_DO_20, 'Test: preskupo');
    });
    ocekujGresku('kupovina preko ograničenja za mesec', function () use ($repo, $karticaId, $sledeciMesec, $cenaRucka) {
        $repo->kupiObroke($karticaId, $sledeciMesec, [2 => ['kolicina' => 25, 'cena' => $cenaRucka]], 31, TipObroka::NAJMANJE_DO_20, 'Test: previše');
    });
    ocekujGresku('kupovina 5 ručkova za sledeći mesec (najmanje 10)', function () use ($repo, $karticaId, $sledeciMesec, $cenaRucka) {
        $repo->kupiObroke($karticaId, $sledeciMesec, [2 => ['kolicina' => 5, 'cena' => $cenaRucka]], 31,
            TipObroka::najmanjeZaKupovinu($sledeciMesec), 'Test: premalo');
    });
    proveriStanje($karticaId, $stanjePosleKupovine, 'odbijene kupovine ne menjaju stanje');

    $dan20 = strtotime('2026-11-20 23:59:59');
    $dan21 = strtotime('2026-11-21 00:00:00');
    proveri('najmanje za kupovinu: 20. u mesecu 10', TipObroka::najmanjeZaKupovinu('2026-11-01', $dan20) === 10);
    proveri('najmanje za kupovinu: 21. u mesecu 1', TipObroka::najmanjeZaKupovinu('2026-11-01', $dan21) === 1);
    proveri('najmanje za kupovinu: 19. februar (28 dana) 10', TipObroka::najmanjeZaKupovinu('2027-02-01', strtotime('2027-02-19 12:00')) === 10);
    proveri('najmanje za kupovinu: 20. februar (28 dana) 9', TipObroka::najmanjeZaKupovinu('2027-02-01', strtotime('2027-02-20 12:00')) === 9);
    proveri('najmanje za kupovinu: 20. februar prestupne godine 10', TipObroka::najmanjeZaKupovinu('2028-02-01', strtotime('2028-02-20 12:00')) === 10);
    proveri('najmanje za kupovinu: za sledeći mesec 10 i posle 21.', TipObroka::najmanjeZaKupovinu('2026-12-01', $dan21) === 10);

    // ---------- Refundacija ----------
    echo PHP_EOL . 'Refundacija uplate' . PHP_EOL;
    ocekujGresku('refundacija uplate posle koje je nešto kupljeno', function () use ($repo, $karticaId, $uplata1) {
        $repo->refundirajUplatu($karticaId, $uplata1);
    });
    $uplata2 = $repo->uplati($karticaId, 700, 'platna_kartica', 'Test: dopuna 700');
    $repo->refundirajUplatu($karticaId, $uplata2);
    proveriStanje($karticaId, $stanjePosleKupovine, 'posle uplate 700 i njene refundacije');
    ocekujGresku('druga refundacija iste uplate', function () use ($repo, $karticaId, $uplata2) {
        $repo->refundirajUplatu($karticaId, $uplata2);
    });
    proveriStanje($karticaId, $stanjePosleKupovine, 'posle odbijene refundacije');

    // ---------- Stanarina ----------
    echo PHP_EOL . 'Stanarina' . PHP_EOL;
    $repo->platiStanarinu($karticaId, $studentId, $zaduzenjeId);
    $stanjePosleStanarine = $stanjePosleKupovine - 2800;
    proveriStanje($karticaId, $stanjePosleStanarine, 'posle plaćanja stanarine 2800');
    ocekujGresku('drugo plaćanje iste stanarine', function () use ($repo, $karticaId, $studentId, $zaduzenjeId) {
        $repo->platiStanarinu($karticaId, $studentId, $zaduzenjeId);
    });
    proveriStanje($karticaId, $stanjePosleStanarine, 'posle odbijenog plaćanja');

    // Najmanje 10 obroka po kupovini × cena za samofinansirajuće – treba više novca na kartici
    $repo->uplati($karticaId, 20000, 'platna_kartica', 'Test: dopuna 20000');
    $stanjePosleStanarine += 20000;
    proveriStanje($karticaId, $stanjePosleStanarine, 'posle uplate 20000');

    // ---------- Cene za samofinansirajuće ----------
    echo PHP_EOL . 'Cene za samofinansirajuće: faktor' . PHP_EOL;
    $conn->query("UPDATE studenti SET finansiranje = 'samofinansiranje' WHERE id = " . (int)$studentId);
    $sf = (new StudentRepository())->read($studentId);
    $budzetski = new Student(['finansiranje' => 'budzet']);
    $cenovnik = Cenovnik::ucitaj(true);
    $budzetske = [];
    foreach ($cenovnik->tipovi() as $tip) {
        $budzetske[(int)$tip->id] = $cenovnik->budzetskaCena((int)$tip->id);
    }

    Cenovnik::sacuvaj('faktor', 3, $budzetske, []);
    $cenaF3 = Cenovnik::ucitaj(true)->cenaZa($sf, 1);
    proveri('faktor 3: doručak za samofinansirajuće = 3 × budžetska (' . $cenaF3 . ')', abs($cenaF3 - 3 * $budzetske[1]) < 0.005);
    proveri('faktor 3: student na budžetu plaća budžetsku cenu', abs(Cenovnik::ucitaj()->cenaZa($budzetski, 1) - $budzetske[1]) < 0.005);
    $txF3 = $repo->kupiObroke($karticaId, $sledeciMesec, [1 => ['kolicina' => 10, 'cena' => $cenaF3]], 31, TipObroka::NAJMANJE_DO_20, 'Test: 10 doručaka, faktor 3', 10 * $cenaF3);
    $stanjeSf = $stanjePosleStanarine - 10 * $cenaF3;
    proveriStanje($karticaId, $stanjeSf, 'posle kupovine 10 doručaka po faktoru 3');

    Cenovnik::sacuvaj('faktor', 2.5, $budzetske, []);
    $cenaF25 = Cenovnik::ucitaj(true)->cenaZa($sf, 1);
    proveri('faktor 2,5: nova cena doručka = 2,5 × budžetska (' . $cenaF25 . ')', abs($cenaF25 - round(2.5 * $budzetske[1], 2)) < 0.005);
    proveri('promena faktora ne menja ranije kupljene obroke (' . cenaUPaketu($txF3) . ')', abs(cenaUPaketu($txF3) - $cenaF3) < 0.005);
    $txF25 = $repo->kupiObroke($karticaId, $sledeciMesec, [1 => ['kolicina' => 10, 'cena' => $cenaF25]], 31, TipObroka::NAJMANJE_DO_20, 'Test: 10 doručaka, faktor 2,5', 10 * $cenaF25);
    proveri('nova kupovina plaća novu cenu (' . cenaUPaketu($txF25) . ')', abs(cenaUPaketu($txF25) - $cenaF25) < 0.005);
    $stanjeSf -= 10 * $cenaF25;
    proveriStanje($karticaId, $stanjeSf, 'posle kupovine još 10 doručaka po faktoru 2,5');

    echo PHP_EOL . 'Cene za samofinansirajuće: ručno' . PHP_EOL;
    $rucne = [1 => $budzetske[1] + 100, 2 => $budzetske[2] + 200, 3 => $budzetske[3] + 150];
    Cenovnik::sacuvaj('rucno', 2.5, $budzetske, $rucne);
    $cenaRucno = Cenovnik::ucitaj(true)->cenaZa($sf, 3);
    proveri('ručno: večera za samofinansirajuće = ručna cena (' . $cenaRucno . ')', abs($cenaRucno - $rucne[3]) < 0.005);
    proveri('ručno: student na budžetu i dalje plaća budžetsku cenu', abs(Cenovnik::ucitaj()->cenaZa($budzetski, 3) - $budzetske[3]) < 0.005);
    $txRucno = $repo->kupiObroke($karticaId, $sledeciMesec, [3 => ['kolicina' => 10, 'cena' => $cenaRucno]], 31, TipObroka::NAJMANJE_DO_20, 'Test: 10 večera, ručno', 10 * $cenaRucno);
    proveri('kupovina u ručnom režimu plaća ručnu cenu (' . cenaUPaketu($txRucno) . ')', abs(cenaUPaketu($txRucno) - $rucne[3]) < 0.005);
    $stanjeSf -= 10 * $cenaRucno;
    proveriStanje($karticaId, $stanjeSf, 'posle kupovine 10 večera po ručnoj ceni');

    Cenovnik::sacuvaj('faktor', 3, $budzetske, []);
    $posleVracanja = Cenovnik::ucitaj(true);
    proveri('povratak na faktor: ručne cene ostaju u bazi', abs((float)$posleVracanja->rucnaCena(3) - $rucne[3]) < 0.005);
    proveri('povratak na faktor: važi budžetska × faktor', abs($posleVracanja->cenaZa($sf, 3) - 3 * $budzetske[3]) < 0.005);

    echo PHP_EOL . 'Kupovina sa zastarelim iznosom' . PHP_EOL;
    $videnaCena = Cenovnik::ucitaj()->cenaZa($sf, 3);          // student je otvorio stranicu
    Cenovnik::sacuvaj('faktor', 4, $budzetske, []);              // administrator je u međuvremenu promenio faktor
    $trenutnaCena = Cenovnik::ucitaj(true)->cenaZa($sf, 3);
    try {
        $repo->kupiObroke($karticaId, $sledeciMesec, [3 => ['kolicina' => 10, 'cena' => $trenutnaCena]], 31, TipObroka::NAJMANJE_DO_20, 'Test: zastareo iznos', 10 * $videnaCena);
        proveri('kupovina sa zastarelim iznosom – odbijeno', false);
    } catch (PromenjenaCenaException $e) {
        proveri('kupovina sa zastarelim iznosom – odbijeno („' . $e->getMessage() . '“, nov iznos ' . $e->noviIznos . ')',
            abs($e->noviIznos - 10 * $trenutnaCena) < 0.005);
    }
    proveriStanje($karticaId, $stanjeSf, 'odbijena kupovina sa zastarelim iznosom ne menja stanje');
    $stanjePosleStanarine = $stanjeSf;

    // ---------- Blokirana kartica ----------
    echo PHP_EOL . 'Blokirana kartica' . PHP_EOL;
    $ipsBlokirana = $repo->zabeleziUplatu($karticaId, 500, 'ips_qr', 'ceka_potvrdu', 'Test: IPS na blokiranu');
    $conn->query("UPDATE kartice SET status = 'blokirana' WHERE id = " . (int)$karticaId);
    ocekujGresku('uplata na blokiranu karticu', function () use ($repo, $karticaId) {
        $repo->uplati($karticaId, 100, 'platna_kartica', 'Test: blokirana');
    });
    proveri('potvrda IPS uplate na blokiranu karticu se odbija', $repo->potvrdiUplatu($ipsBlokirana) === false);
    $statusBlokirane = $conn->query('SELECT status FROM transakcije WHERE id = ' . (int)$ipsBlokirana)->fetch_row()[0];
    proveri('IPS uplata na blokiranu karticu dobija status odbijeno (jeste ' . $statusBlokirane . ')', $statusBlokirane === 'odbijeno');
    ocekujGresku('kupovina sa blokirane kartice', function () use ($repo, $karticaId, $sledeciMesec, $cenaRucka) {
        $repo->kupiObroke($karticaId, $sledeciMesec, [2 => ['kolicina' => 10, 'cena' => $cenaRucka]], 31, TipObroka::NAJMANJE_DO_20, 'Test: blokirana');
    });
    proveriStanje($karticaId, $stanjePosleStanarine, 'blokirana kartica: stanje se ne menja');
} catch (Throwable $e) {
    proveri('neočekivana greška: ' . get_class($e) . ': ' . $e->getMessage(), false);
} finally {
    // ---------- Povratak podešavanja i cena obroka ----------
    foreach ($pocetnaPodesavanja as $kljuc => $vrednost) {
        (new PodesavanjaRepository())->postavi($kljuc, $vrednost);
    }
    foreach ($pocetneCene as $red) {
        (new TipObrokaRepository())->postaviCene((int)$red['id'], (float)$red['cena'],
            $red['cena_samofinansiranje'] === null ? null : (float)$red['cena_samofinansiranje']);
    }

    // ---------- Brisanje privremenih podataka ----------
    $conn->query('DELETE FROM smestaj_zaduzenja WHERE ugovor_id = ' . (int)$ugovorId);
    $conn->query('DELETE FROM smestaj_ugovori WHERE id = ' . (int)$ugovorId);
    $conn->query('DELETE FROM kupljeni_obroci WHERE kartica_id = ' . (int)$karticaId);
    $conn->query('DELETE FROM iskorisceni_obroci WHERE kartica_id = ' . (int)$karticaId);
    $conn->query('DELETE FROM transakcije WHERE kartica_id = ' . (int)$karticaId);
    $conn->query('DELETE FROM kartice WHERE id = ' . (int)$karticaId);
    $conn->query('DELETE FROM studenti WHERE id = ' . (int)$studentId);
}

// ---------- Cela baza ----------
echo PHP_EOL . 'Sve kartice u bazi' . PHP_EOL;
$neslaganja = $conn->query(
    "SELECT k.id, k.stanje, COALESCE(SUM(CASE WHEN t.status = 'uspesno' THEN t.iznos END), 0) AS zbir
     FROM kartice k LEFT JOIN transakcije t ON t.kartica_id = k.id
     GROUP BY k.id
     HAVING ROUND(k.stanje, 2) <> ROUND(zbir, 2)"
)->num_rows;
proveri('stanje svake kartice = zbir njenih uspešnih transakcija (' . $neslaganja . ' neslaganja)', $neslaganja === 0);
$ostalo = $conn->query('SELECT COUNT(*) FROM kartice WHERE id = ' . (int)$karticaId)->fetch_row()[0];
proveri('privremeni podaci su obrisani', (int)$ostalo === 0);
$ceneSada = $conn->query('SELECT id, cena, cena_samofinansiranje FROM tipovi_obroka')->fetch_all(MYSQLI_ASSOC);
proveri('podešavanja i cene obroka su vraćeni na početne',
    (new PodesavanjaRepository())->sva() == $pocetnaPodesavanja && $ceneSada == $pocetneCene);

echo PHP_EOL . ($neuspelih === 0 ? 'Sve provere su prošle' : 'Neuspelih provera: ' . $neuspelih) . ' (' . $brojProvera . ' ukupno).' . PHP_EOL;
exit($neuspelih === 0 ? 0 : 1);
