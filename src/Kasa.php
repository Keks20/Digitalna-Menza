<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Bon.php';
require_once __DIR__ . '/Format.php';
require_once __DIR__ . '/Student.php';
require_once __DIR__ . '/TipObroka.php';

/**
 * Izdavanje obroka na kasi menze.
 *
 * Tok: kasir skenira QR bon (ili upiše broj kartice) -> proveri() kaže da li obrok sme da se izda
 * i koliko će ostati -> kasir potvrdi -> izdaj() upisuje red u iskorisceni_obroci.
 *
 * Obrok se izdaje kad su ispunjeni svi uslovi:
 *   - kartica postoji i aktivna je
 *   - kategorija studenta ima pravo na taj obrok (ko živi u Kragujevcu i nije u domu dobija samo ručak,
 *     i kad su mu doručak ili večera ostali kupljeni iz vremena pre promene kategorije)
 *   - obrok se trenutno služi (radno vreme iz tipovi_obroka), osim ako je PROVERAVA_RADNO_VREME = false;
 *     subotom i nedeljom nema večere – bon za večeru važi u vreme ručka i na njega se izdaje lanč paket
 *   - QR bon još nije iskorišćen (svaki bon važi jednom; kod unosa broja kartice bona nema)
 *   - za tekući mesec ima bar jedan neiskorišćen obrok te vrste
 * Dnevnog ograničenja nema: student kupljene obroke troši kako želi, do kraja meseca.
 *
 * izdaj() ponovo proverava sve to u transakciji, sa zaključanim redom kartice,
 * da dve kase u isto vreme ne bi izdale isti poslednji obrok ili obrok na isti bon.
 */
class Kasa
{
    /** Za probu van radnog vremena menze može da se stavi false */
    public const PROVERAVA_RADNO_VREME = true;

    private const BON_ISKORISCEN = 'Ovaj bon je već iskorišćen – student treba da osveži stranicu za novi bon.';

    /** Šifra greške MySQL-a za dupli unos u UNIQUE koloni */
    private const GRESKA_DUPLIKAT = 1062;

    /** @var mysqli */
    private $conn;

    public function __construct()
    {
        $this->conn = Database::getInstance();
    }

    /**
     * Tip obroka koji se služi u datom trenutku (npr. ručak od 11:30 do 15:00) ili null.
     * Vikendom se večera ne služi (lanč paket ide uz ručak), pa se preskače.
     * $tipovi = TipObroka[] iz TipObrokaRepository::list()
     */
    public static function trenutniObrok(array $tipovi, ?int $vreme = null): ?TipObroka
    {
        $vreme = $vreme ?? time();
        $sat = date('H:i:s', $vreme);
        foreach ($tipovi as $tip) {
            if ((int)$tip->id === TipObroka::VECERA && TipObroka::jeVikend($vreme)) {
                continue;
            }
            if ($sat >= $tip->vreme_od && $sat <= $tip->vreme_do) {
                return $tip;
            }
        }
        return null;
    }

    /** Broj kartice iz unosa ("0012 3456 7890" -> "001234567890") ili null ako nije 12 cifara */
    public static function ocistiBrojKartice(string $unos): ?string
    {
        $broj = preg_replace('/[\s-]/', '', $unos);
        return preg_match('/^\d{12}$/', $broj) ? $broj : null;
    }

    /** id kartice po broju sa kartice ili null */
    public function karticaPoBroju(string $brojKartice): ?int
    {
        $stmt = $this->conn->prepare('SELECT id FROM kartice WHERE broj_kartice = ?');
        $stmt->bind_param('s', $brojKartice);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row ? (int)$row['id'] : null;
    }

    /**
     * Provera pre izdavanja (ništa ne upisuje).
     * $bonKljuc = 'kljuc' iz Bon::proveri(), ili null kad je kasir upisao broj kartice.
     * Vraća:
     *   ['ishod' => 'moze', 'student' => 'Marko Marković', 'broj_kartice' => '001234567890',
     *    'obrok' => 'Ručak', 'kartica_id' => 1, 'tip_obroka_id' => 2, 'preostalo_posle' => 6, 'kupljeno' => 10]
     * ili ishod 'odbijeno' sa 'razlog' (tekst za kasira) i podacima koliko ih ima.
     */
    public function proveri(int $karticaId, int $tipObrokaId, ?string $bonKljuc = null, ?int $vreme = null): array
    {
        $vreme = $vreme ?? time();
        if (!$this->postojiTipObroka($tipObrokaId)) {
            return ['ishod' => 'odbijeno', 'razlog' => 'Nepoznata vrsta obroka.'];
        }
        $podaci = $this->podaciZaProveru($karticaId, $tipObrokaId, $bonKljuc, $vreme, false);

        if ($podaci === null) {
            return ['ishod' => 'odbijeno', 'razlog' => 'Kartica ne postoji.'];
        }
        return $this->oceni($podaci, $vreme);
    }

    /**
     * Izdavanje obroka. Sve provere se ponavljaju unutar transakcije.
     * Vraća isti niz kao proveri(); ako je ishod 'izdato', red je upisan ('id' = novi red u iskorisceni_obroci).
     * $bonKljuc se upisuje uz obrok, pa isti bon ne može da prođe drugi put.
     * $zapis (nije obavezno) – upis u dnevnik akcija sa rezultatom, poziva se u istoj transakciji pre commit-a.
     */
    public function izdaj(int $karticaId, int $tipObrokaId, int $menzaId, int $kasirId, ?string $bonKljuc = null, ?int $vreme = null, ?callable $zapis = null): array
    {
        $vreme = $vreme ?? time();
        if (!$this->postojiTipObroka($tipObrokaId)) {
            return ['ishod' => 'odbijeno', 'razlog' => 'Nepoznata vrsta obroka.'];
        }

        $this->conn->begin_transaction();
        try {
            $podaci = $this->podaciZaProveru($karticaId, $tipObrokaId, $bonKljuc, $vreme, true);
            if ($podaci === null) {
                $this->conn->rollback();
                return ['ishod' => 'odbijeno', 'razlog' => 'Kartica ne postoji.'];
            }

            $rezultat = $this->oceni($podaci, $vreme);
            if ($rezultat['ishod'] !== 'moze') {
                $this->conn->rollback();
                return $rezultat;
            }

            $kada = date('Y-m-d H:i:s', $vreme);
            $stmt = $this->conn->prepare('INSERT INTO iskorisceni_obroci (kartica_id, tip_obroka_id, menza_id, kasir_id, iskorisceno, bon_kljuc) VALUES (?, ?, ?, ?, ?, ?)');
            $stmt->bind_param('iiiiss', $karticaId, $tipObrokaId, $menzaId, $kasirId, $kada, $bonKljuc);
            try {
                $stmt->execute();
            } catch (mysqli_sql_exception $e) {
                // UNIQUE nad bon_kljuc: druga kasa je u istom trenutku iskoristila isti bon
                if ($bonKljuc !== null && $e->getCode() === self::GRESKA_DUPLIKAT) {
                    $this->conn->rollback();
                    return array_merge($rezultat, ['ishod' => 'odbijeno', 'razlog' => self::BON_ISKORISCEN]);
                }
                throw $e;
            }
            $rezultat['id'] = $this->conn->insert_id;
            $rezultat['ishod'] = 'izdato';
            if ($zapis !== null) {
                $zapis($rezultat);
            }

            $this->conn->commit();
            return $rezultat;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /**
     * Koliko je danas izdato po tipu obroka u jednoj menzi i koliko studenata ima taj obrok ovog meseca:
     * [tip_obroka_id => ['izdato' => 148, 'ima_obrok' => 220], ...]
     */
    public function danasUMenzi(int $menzaId, ?int $vreme = null): array
    {
        $vreme = $vreme ?? time();
        $danas = date('Y-m-d', $vreme);
        $mesec = date('Y-m-01', $vreme);

        $stmt = $this->conn->prepare(
            'SELECT t.id,
                    (SELECT COUNT(*) FROM iskorisceni_obroci i
                     WHERE i.tip_obroka_id = t.id AND i.menza_id = ?
                       AND i.iskorisceno >= ? AND i.iskorisceno < ? + INTERVAL 1 DAY) AS izdato,
                    (SELECT COUNT(DISTINCT k.kartica_id) FROM kupljeni_obroci k
                     WHERE k.tip_obroka_id = t.id AND k.mesec = ?) AS ima_obrok
             FROM tipovi_obroka t
             ORDER BY t.id'
        );
        $stmt->bind_param('isss', $menzaId, $danas, $danas, $mesec);
        $stmt->execute();

        $brojevi = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            $brojevi[(int)$row['id']] = ['izdato' => (int)$row['izdato'], 'ima_obrok' => (int)$row['ima_obrok']];
        }
        return $brojevi;
    }

    // -----------------------------------------------------------------

    private function postojiTipObroka(int $tipObrokaId): bool
    {
        $stmt = $this->conn->prepare('SELECT 1 FROM tipovi_obroka WHERE id = ?');
        $stmt->bind_param('i', $tipObrokaId);
        $stmt->execute();
        return $stmt->get_result()->fetch_row() !== null;
    }

    /** Sve što treba za odluku, u jednom prolazu; uz $zakljucaj red kartice ostaje zaključan do kraja transakcije */
    private function podaciZaProveru(int $karticaId, int $tipObrokaId, ?string $bonKljuc, int $vreme, bool $zakljucaj): ?array
    {
        $sql = 'SELECT k.id, k.broj_kartice, k.status, s.ime, s.prezime, s.finansiranje, s.prebivaliste,
                       EXISTS(SELECT 1 FROM smestaj_ugovori u WHERE u.student_id = s.id AND u.aktivan = 1) AS u_domu
                FROM kartice k JOIN studenti s ON s.id = k.student_id
                WHERE k.id = ?' . ($zakljucaj ? ' FOR UPDATE' : '');
        $stmt = $this->conn->prepare($sql);
        $stmt->bind_param('i', $karticaId);
        $stmt->execute();
        $kartica = $stmt->get_result()->fetch_assoc();
        if (!$kartica) {
            return null;
        }

        $stmt = $this->conn->prepare('SELECT naziv, vreme_od, vreme_do FROM tipovi_obroka WHERE id = ?');
        $stmt->bind_param('i', $tipObrokaId);
        $stmt->execute();
        $tip = $stmt->get_result()->fetch_assoc();
        if (!$tip) {
            return null;
        }

        // Vikendom se večera izdaje kao lanč paket, u radno vreme ručka
        $lancPaket = $tipObrokaId === TipObroka::VECERA && TipObroka::jeVikend($vreme);
        if ($lancPaket) {
            $rucakId = TipObroka::RUCAK;
            $stmt->bind_param('i', $rucakId);
            $stmt->execute();
            $rucak = $stmt->get_result()->fetch_assoc();
            $tip['vreme_od'] = $rucak['vreme_od'];
            $tip['vreme_do'] = $rucak['vreme_do'];
        }

        $mesec = date('Y-m-01', $vreme);

        $stmt = $this->conn->prepare('SELECT COALESCE(SUM(kolicina), 0) AS kupljeno FROM kupljeni_obroci WHERE kartica_id = ? AND tip_obroka_id = ? AND mesec = ?');
        $stmt->bind_param('iis', $karticaId, $tipObrokaId, $mesec);
        $stmt->execute();
        $kupljeno = (int)$stmt->get_result()->fetch_assoc()['kupljeno'];

        $stmt = $this->conn->prepare(
            'SELECT COUNT(*) AS ukupno
             FROM iskorisceni_obroci
             WHERE kartica_id = ? AND tip_obroka_id = ? AND iskorisceno >= ? AND iskorisceno < ? + INTERVAL 1 MONTH'
        );
        $stmt->bind_param('iiss', $karticaId, $tipObrokaId, $mesec, $mesec);
        $stmt->execute();
        $iskorisceno = (int)$stmt->get_result()->fetch_assoc()['ukupno'];

        return [
            'kartica_id' => (int)$kartica['id'],
            'broj_kartice' => $kartica['broj_kartice'],
            'aktivna' => $kartica['status'] === 'aktivna',
            'student' => $kartica['ime'] . ' ' . $kartica['prezime'],
            'ima_pravo' => (new Student($kartica))->smeDaKupi($tipObrokaId),
            'tip_obroka_id' => $tipObrokaId,
            'obrok' => $tip['naziv'],
            'lanc_paket' => $lancPaket,
            'vreme_od' => $tip['vreme_od'],
            'vreme_do' => $tip['vreme_do'],
            'kupljeno' => $kupljeno,
            'iskorisceno' => $iskorisceno,
            'bon_iskoriscen' => $bonKljuc !== null && $this->bonIskoriscen($bonKljuc),
        ];
    }

    /** Da li je na bon sa ovim ključem već izdat obrok */
    private function bonIskoriscen(string $bonKljuc): bool
    {
        $stmt = $this->conn->prepare('SELECT 1 FROM iskorisceni_obroci WHERE bon_kljuc = ?');
        $stmt->bind_param('s', $bonKljuc);
        $stmt->execute();
        return $stmt->get_result()->fetch_row() !== null;
    }

    /** Odluka na osnovu podataka; redosled provera je redosled poruka koje kasir vidi */
    private function oceni(array $p, int $vreme): array
    {
        $preostalo = max(0, $p['kupljeno'] - $p['iskorisceno']);
        $rezultat = [
            'kartica_id' => $p['kartica_id'],
            'tip_obroka_id' => $p['tip_obroka_id'],
            'student' => $p['student'],
            'broj_kartice' => $p['broj_kartice'],
            'obrok' => $p['obrok'] . ($p['lanc_paket'] ? ' – lanč paket' : ''),
            'kupljeno' => $p['kupljeno'],
            'preostalo_posle' => max(0, $preostalo - 1),
        ];

        if (!$p['aktivna']) {
            return $rezultat + ['ishod' => 'odbijeno', 'razlog' => 'Kartica je blokirana.'];
        }

        if ($p['bon_iskoriscen']) {
            return $rezultat + ['ishod' => 'odbijeno', 'razlog' => self::BON_ISKORISCEN];
        }

        if (!$p['ima_pravo']) {
            return $rezultat + ['ishod' => 'odbijeno',
                'razlog' => 'Student živi u Kragujevcu i ima pravo samo na ručak.'
                    . ($preostalo > 0 ? ' Ranije kupljeni obroci ove vrste ne važe.' : '')];
        }

        $sat = date('H:i:s', $vreme);
        if (self::PROVERAVA_RADNO_VREME && ($sat < $p['vreme_od'] || $sat > $p['vreme_do'])) {
            return $rezultat + ['ishod' => 'odbijeno',
                'razlog' => $p['lanc_paket']
                    ? 'Vikendom nema večere – lanč paket se uzima za vreme ručka (' . Format::vreme($p['vreme_od']) . '–' . Format::vreme($p['vreme_do']) . ').'
                    : $p['obrok'] . ' se izdaje od ' . Format::vreme($p['vreme_od']) . ' do ' . Format::vreme($p['vreme_do']) . '.'];
        }

        if ($preostalo < 1) {
            return $rezultat + ['ishod' => 'odbijeno',
                'razlog' => $p['kupljeno'] > 0 ? 'Iskorišćeni su svi obroci ove vrste za ovaj mesec.' : 'Student nema kupljen ' . mb_strtolower($p['obrok']) . ' za ovaj mesec.'];
        }

        return $rezultat + ['ishod' => 'moze'];
    }
}
