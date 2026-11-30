<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/Format.php';
require_once __DIR__ . '/Student.php';
require_once __DIR__ . '/KupljeniObrokRepository.php';
require_once __DIR__ . '/TransakcijaRepository.php';

/**
 * Lična obaveštenja u zvoncetu – poruke samo za jednog studenta, izračunate iz njegovih podataka:
 *   – IPS uplata je stigla (banka je potvrdila) ili je istekla, u poslednja 3 dana,
 *   – stanarina dospeva za 3 dana ili manje, ili kasni (i posle raskida ugovora – neplaćena stanarina ostaje dug),
 *   – od kupljenih obroka ovog meseca ostala su još 1–2 (samo vrste koje student sme da koristi).
 *
 * Ništa se ne upisuje u bazu: poruka postoji dok važi uslov (uplata stara do 3 dana, neplaćena stanarina,
 * malo obroka). Vreme poruke ('kreirano') je trenutak kad je uslov nastao, pa se "novo" računa isto kao kod
 * opštih obaveštenja – poruka je nova ako je nastala posle poslednjeg otvaranja zvonceta.
 *
 * Svaka poruka ima ista polja kao red iz ObavestenjeRepository, uz ciljna_grupa = 'licno' i vrsta:
 *   ['naslov' => 'IPS uplata je stigla', 'tekst' => '...', 'kreirano' => '2026-11-28 13:10:00',
 *    'ciljna_grupa' => 'licno', 'vrsta' => 'uplata' | 'uplata_istekla' | 'stanarina' | 'stanarina_kasni' | 'obroci',
 *    'novo' => 1]
 */
class LicnaObavestenja
{
    /** Koliko dana se prikazuje poruka o uplati i koliko dana pre roka stiže podsetnik za stanarinu */
    public const DANA = 3;

    /** Do koliko preostalih obroka jedne vrste stiže poruka */
    public const MALO_OBROKA = 2;

    /** @var mysqli */
    private $conn;

    public function __construct()
    {
        $this->conn = Database::getInstance();
    }

    /** Sve lične poruke studenta, najnovije prve */
    public function zaStudenta(Student $student, int $karticaId): array
    {
        $procitano = $this->procitano((int)$student->id);
        $poruke = array_merge(
            $this->uplate($karticaId),
            $this->stanarina((int)$student->id),
            $this->obroci($student, $karticaId)
        );

        $sada = date('Y-m-d H:i:s');
        foreach ($poruke as &$p) {
            $p['ciljna_grupa'] = 'licno';
            $p['novo'] = ($procitano === null || $p['kreirano'] > $procitano) ? 1 : 0;
        }
        unset($p);

        // Poruka ne može da bude iz budućnosti (podsetnik za stanarinu počinje DANA dana pre roka)
        $poruke = array_values(array_filter($poruke, function ($p) use ($sada) {
            return $p['kreirano'] <= $sada;
        }));
        usort($poruke, [self::class, 'novijePrvo']);
        return $poruke;
    }

    /**
     * Spaja opšta i lična obaveštenja u jednu listu; $limit = 0 znači bez ograničenja.
     * Lična su na vrhu (opisuju trenutno stanje – neplaćena stanarina, malo obroka), pa ih starija vest ne gura sa liste;
     * u okviru svake grupe najnovije prvo.
     */
    public static function spoji(array $opsta, array $licna, int $limit = 0): array
    {
        usort($licna, [self::class, 'novijePrvo']);
        usort($opsta, [self::class, 'novijePrvo']);
        $sve = array_merge($licna, $opsta);
        return $limit > 0 ? array_slice($sve, 0, $limit) : $sve;
    }

    /** Koliko poruka sa liste je novo */
    public static function brojNovih(array $poruke): int
    {
        return count(array_filter($poruke, function ($p) {
            return !empty($p['novo']);
        }));
    }

    /** Do kog trenutka je student video obaveštenja (null = još nije otvorio zvonce) */
    private function procitano(int $studentId): ?string
    {
        $stmt = $this->conn->prepare('SELECT obavestenja_procitana FROM studenti WHERE id = ?');
        $stmt->bind_param('i', $studentId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        return $row['obavestenja_procitana'] ?? null;
    }

    private static function novijePrvo(array $a, array $b): int
    {
        return strcmp((string)$b['kreirano'], (string)$a['kreirano']);
    }

    /** IPS uplate koje je banka potvrdila ili kojima je istekao rok, u poslednjih DANA dana */
    private function uplate(int $karticaId): array
    {
        $dana = self::DANA;
        $rokIps = TransakcijaRepository::ROK_IPS_MIN;
        $stmt = $this->conn->prepare(
            "SELECT status, iznos, stanje_posle,
                    CASE WHEN status = 'uspesno' THEN kreirano ELSE kreirano + INTERVAL ? MINUTE END AS vreme
             FROM transakcije
             WHERE kartica_id = ? AND tip = 'uplata' AND nacin = 'ips_qr'
               AND status IN ('uspesno', 'isteklo') AND refundirano IS NULL
             HAVING vreme >= NOW() - INTERVAL ? DAY
             ORDER BY vreme DESC
             LIMIT 3"
        );
        $stmt->bind_param('iii', $rokIps, $karticaId, $dana);
        $stmt->execute();

        $poruke = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $u) {
            if ($u['status'] === 'uspesno') {
                $tekst = 'Banka je potvrdila uplatu od ' . Format::novac($u['iznos']) . ' – novac je na kartici.';
                if ($u['stanje_posle'] !== null) {
                    $tekst .= ' Stanje posle uplate: ' . Format::novac($u['stanje_posle']) . '.';
                }
                $poruke[] = ['naslov' => 'IPS uplata je stigla', 'tekst' => $tekst, 'kreirano' => $u['vreme'], 'vrsta' => 'uplata'];
            } else {
                $poruke[] = [
                    'naslov' => 'IPS uplata nije stigla',
                    'tekst' => 'Uplata od ' . Format::novac($u['iznos']) . ' nije potvrđena u roku od ' . TransakcijaRepository::ROK_IPS_MIN . ' minuta, pa je istekla.'
                        . ' Stanje kartice se nije promenilo.',
                    'kreirano' => $u['vreme'],
                    'vrsta' => 'uplata_istekla',
                ];
            }
        }
        return $poruke;
    }

    /** Neplaćena stanarina kojoj je rok za DANA dana ili manje, ili je rok prošao */
    private function stanarina(int $studentId): array
    {
        $dana = self::DANA;
        $stmt = $this->conn->prepare(
            'SELECT z.mesec, z.iznos, z.rok_placanja
             FROM smestaj_zaduzenja z
             JOIN smestaj_ugovori u ON u.id = z.ugovor_id
             WHERE u.student_id = ? AND z.placeno = 0
               AND z.rok_placanja <= CURDATE() + INTERVAL ? DAY
             ORDER BY z.mesec'
        );
        $stmt->bind_param('ii', $studentId, $dana);
        $stmt->execute();

        $danas = date('Y-m-d');
        $poruke = [];
        foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $z) {
            $mesec = Format::mesecGodina($z['mesec']);
            $rok = $z['rok_placanja'];
            if ($rok >= $danas) {
                $preostalo = (int)round((strtotime($rok) - strtotime($danas)) / 86400);
                $kada = $preostalo === 0 ? 'danas' : ($preostalo === 1 ? 'sutra' : 'za ' . $preostalo . ' dana');
                $poruke[] = [
                    'naslov' => 'Stanarina dospeva ' . $kada,
                    'tekst' => 'Stanarina za ' . $mesec . ' (' . Format::novac($z['iznos']) . ') plaća se do '
                        . Format::datum($rok) . ' na stranici Smeštaj.',
                    // Podsetnik "nastaje" DANA dana pre roka
                    'kreirano' => date('Y-m-d 00:00:00', strtotime($rok . ' -' . self::DANA . ' days')),
                    'vrsta' => 'stanarina',
                ];
            } else {
                $poruke[] = [
                    'naslov' => 'Stanarina kasni',
                    'tekst' => 'Rok za stanarinu za ' . $mesec . ' (' . Format::novac($z['iznos']) . ') bio je '
                        . Format::datum($rok) . ' Plati je na stranici Smeštaj.',
                    'kreirano' => date('Y-m-d 00:00:00', strtotime($rok . ' +1 day')),
                    'vrsta' => 'stanarina_kasni',
                ];
            }
        }
        return $poruke;
    }

    /** Vrste obroka kojih je ovog meseca ostalo još 1 ili 2 (samo one koje student sme da koristi na kasi) */
    private function obroci(Student $student, int $karticaId): array
    {
        $mesec = date('Y-m-01');
        $poslednjiDan = Format::datum(date('Y-m-t'));
        $poruke = [];

        foreach ((new KupljeniObrokRepository())->stanjeZaMesec($karticaId, $mesec) as $s) {
            $tipId = (int)$s['tip_obroka_id'];
            if ($s['kupljeno'] === 0 || $s['preostalo'] === 0 || $s['preostalo'] > self::MALO_OBROKA
                || !$student->smeDaKupi($tipId)) {
                continue;
            }
            $kreirano = $this->poslednjeIskoriscenje($karticaId, $tipId, $mesec);
            if ($kreirano === null) {
                continue;   // ništa nije potrošeno – student je sam kupio tako malo
            }
            $poruke[] = [
                'naslov' => self::ostaloObroka((int)$s['preostalo'], (string)$s['naziv']),
                'tekst' => 'Kupljeni obroci važe do ' . $poslednjiDan . ' Nove obroke kupuješ na stranici Kupovina.',
                'kreirano' => $kreirano,
                'vrsta' => 'obroci',
            ];
        }
        return $poruke;
    }

    /** Vreme poslednjeg izdatog obroka te vrste u mesecu (od tada je ostalo malo obroka) */
    private function poslednjeIskoriscenje(int $karticaId, int $tipId, string $mesec): ?string
    {
        $stmt = $this->conn->prepare(
            'SELECT MAX(iskorisceno) AS vreme FROM iskorisceni_obroci
             WHERE kartica_id = ? AND tip_obroka_id = ? AND iskorisceno >= ? AND iskorisceno < ? + INTERVAL 1 MONTH'
        );
        $stmt->bind_param('iiss', $karticaId, $tipId, $mesec, $mesec);
        $stmt->execute();
        return $stmt->get_result()->fetch_assoc()['vreme'] ?? null;
    }

    /** (2, 'Ručak') -> "Ostala su ti još 2 ručka", (1, 'Večera') -> "Ostala ti je još 1 večera" */
    private static function ostaloObroka(int $broj, string $naziv): string
    {
        $oblici = [
            'doručak' => ['Ostao ti je još 1 doručak', 'Ostala su ti još 2 doručka'],
            'ručak' => ['Ostao ti je još 1 ručak', 'Ostala su ti još 2 ručka'],
            'večera' => ['Ostala ti je još 1 večera', 'Ostale su ti još 2 večere'],
        ];
        $kljuc = mb_strtolower($naziv, 'UTF-8');
        if (isset($oblici[$kljuc]) && $broj <= 2) {
            return $oblici[$kljuc][$broj - 1];
        }
        return 'Ostalo ti je još ' . $broj . ' obroka: ' . $naziv;
    }
}
