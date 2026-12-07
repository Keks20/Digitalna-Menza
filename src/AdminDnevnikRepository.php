<?php

require_once __DIR__ . '/BaseRepository.php';
require_once __DIR__ . '/StavkaDnevnika.php';
require_once __DIR__ . '/Admin.php';

/**
 * Dnevnik akcija zaposlenih (tabela admin_dnevnik): ko je, kada, sa koje adrese i šta uradio ili pokušao da uradi.
 * Svaka promena koju napravi administrator ili kasir ima zapis sa ishodom 'uspeh', a svaki odbijen pokušaj
 * (pogrešna lozinka, istekao CSRF token, nedozvoljena vrednost iz forme, pristup bez prava, odbijeno izdavanje obroka...)
 * zapis sa ishodom 'odbijeno' i razlogom u opisu.
 *
 * Zapisi se samo dodaju i čitaju – izmena i brisanje nisu dozvoljeni (ni ovde, ni u bazi: okidači u schema.sql).
 * U dnevnik se nikad ne upisuju lozinke, pun broj platne kartice, CVC ni sadržaj kolačića.
 *
 * Upis ne sme da obori akciju: ako ne uspe, greška ide u error_log, a stranica radi dalje.
 * Upis uspešne promene ide u istu transakciju sa promenom kad metoda repozitorijuma prima $zapis (vidi zapis()).
 */
class AdminDnevnikRepository extends BaseRepository
{
    protected $table = 'admin_dnevnik';

    /** Vrste akcija koje se beleže i njihovi nazivi za prikaz */
    public const AKCIJE = [
        'prijava' => 'Prijava osoblja',
        'odjava' => 'Odjava',
        'pristup' => 'Pristup',
        'kartica' => 'Kartica',
        'kategorija' => 'Kategorija',
        'cene' => 'Cene',
        'jelovnik' => 'Jelovnik',
        'obavestenje' => 'Obaveštenje',
        'zaduzenja' => 'Zaduženja',
        'smestaj' => 'Smeštaj',
        'izvoz' => 'Izvoz',
        'kasa' => 'Kasa',
    ];

    /** Ishod akcije */
    public const USPEH = 'uspeh';
    public const ODBIJENO = 'odbijeno';

    private const NAJVISE_OPIS = 255;   // kolona admin_dnevnik.opis je VARCHAR(255)
    private const NAJVISE_IME = 100;    // kolona admin_dnevnik.admin_ime je VARCHAR(100)

    protected function mapRow(array $row)
    {
        return new StavkaDnevnika($row);
    }

    /**
     * Novi zapis: ['admin_id', 'admin_ime', 'akcija', 'opis', 'ip', 'ishod' (podrazumevano 'uspeh')]. Vraća id zapisa.
     * Baca izuzetak ako upis ne uspe – stranice koriste upisi() / odbijeno(), koji grešku samo beleže.
     */
    public function create(array $data)
    {
        if (!isset(self::AKCIJE[$data['akcija']])) {
            throw new InvalidArgumentException('Nepoznata akcija za dnevnik: ' . $data['akcija']);
        }
        $ishod = ($data['ishod'] ?? self::USPEH) === self::ODBIJENO ? self::ODBIJENO : self::USPEH;
        $ime = mb_substr(self::jedanRed($data['admin_ime']), 0, self::NAJVISE_IME);
        $opis = mb_substr(self::jedanRed($data['opis']), 0, self::NAJVISE_OPIS);
        $stmt = $this->conn->prepare('INSERT INTO admin_dnevnik (admin_id, admin_ime, akcija, ishod, opis, ip) VALUES (?, ?, ?, ?, ?, ?)');
        $stmt->bind_param('isssss', $data['admin_id'], $ime, $data['akcija'], $ishod, $opis, $data['ip']);
        $stmt->execute();
        return $this->conn->insert_id;
    }

    /**
     * Upis akcije prijavljenog zaposlenog; IP adresa se čita iz zahteva.
     * Vraća id zapisa ili 0 ako upis nije uspeo (greška je u error_log-u, akcija se ne prekida).
     */
    public function upisi(Admin $admin, string $akcija, string $opis, string $ishod = self::USPEH): int
    {
        return $this->bezbedanUpis([
            'admin_id' => (int)$admin->id,
            'admin_ime' => (string)$admin->ime_prezime,
            'akcija' => $akcija,
            'opis' => $opis,
            'ishod' => $ishod,
        ]);
    }

    /** Odbijen pokušaj prijavljenog zaposlenog sa razlogom */
    public function odbijeno(Admin $admin, string $akcija, string $razlog): int
    {
        return $this->upisi($admin, $akcija, $razlog, self::ODBIJENO);
    }

    /**
     * Odbijen zahtev zbog pogrešnog ili isteklog CSRF tokena. $postAkcija je vrednost polja "akcija" iz forme –
     * upisuju se samo mala slova i _ (najviše 30 znakova), da se u dnevnik ne bi upisao proizvoljan tekst.
     */
    public function odbijenToken(Admin $admin, string $akcija, string $postAkcija): int
    {
        return $this->odbijeno($admin, $akcija, 'Odbijen zahtev' . self::nazivAkcijeForme($postAkcija)
            . ': neispravan ili istekao CSRF token.');
    }

    /**
     * Upis bez prijavljenog zaposlenog (neuspela prijava): admin_id je poznat samo kad nalog postoji,
     * a umesto imena se upisuje uneto korisničko ime – samo slova, cifre i . _ -, najviše 40 znakova.
     */
    public function upisiBezPrijave(?int $adminId, string $unetoIme, string $akcija, string $opis, string $ishod = self::ODBIJENO): int
    {
        return $this->bezbedanUpis([
            'admin_id' => $adminId,
            'admin_ime' => 'Korisničko ime: ' . self::bezbednoIme($unetoIme),
            'akcija' => $akcija,
            'opis' => $opis,
            'ishod' => $ishod,
        ]);
    }

    /**
     * Upis koji se poziva iz transakcije repozitorijuma, pre commit-a, sa rezultatom promene:
     *   $smestajRepo->raskiniUgovor($id, $dnevnik->zapis($admin, 'smestaj', fn($r) => 'Raskinut ugovor: ' . $r['student']));
     * Tako uspešna promena i njen zapis nastaju zajedno (ako promena padne, nema ni zapisa).
     */
    public function zapis(Admin $admin, string $akcija, callable $opis): callable
    {
        return function ($rezultat = null) use ($admin, $akcija, $opis): void {
            $this->upisi($admin, $akcija, $opis($rezultat));
        };
    }

    /**
     * Promena bez sopstvene transakcije (jedan UPDATE/INSERT) i njen zapis u jednoj transakciji.
     * $promena vraća rezultat; $opis(rezultat) vraća tekst zapisa ili null kad nema šta da se upiše.
     */
    public function uTransakciji(Admin $admin, string $akcija, callable $promena, callable $opis)
    {
        $this->conn->begin_transaction();
        try {
            $rezultat = $promena();
            $tekst = $opis($rezultat);
            if ($tekst !== null) {
                $this->upisi($admin, $akcija, $tekst);
            }
            $this->conn->commit();
            return $rezultat;
        } catch (Throwable $e) {
            $this->conn->rollback();
            throw $e;
        }
    }

    /** Upis koji nikad ne baca izuzetak: greška se beleži u error_log i vraća se 0 */
    private function bezbedanUpis(array $data): int
    {
        $data['ip'] = substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        try {
            return (int)$this->create($data);
        } catch (Throwable $e) {
            error_log('Dnevnik akcija: upis nije uspeo (' . $data['akcija'] . '): ' . $e->getMessage());
            return 0;
        }
    }

    /** Tekst u jednom redu, bez kontrolnih znakova */
    private static function jedanRed(string $tekst): string
    {
        return trim((string)preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $tekst));
    }

    /** Uneto korisničko ime za dnevnik: samo dozvoljeni znaci, skraćeno */
    private static function bezbednoIme(string $ime): string
    {
        $ime = (string)preg_replace('/[^\p{L}\p{N}._-]/u', '', $ime);
        return $ime === '' ? '(prazno)' : mb_substr($ime, 0, 40);
    }

    /** " „premesti“" za vrednost polja akcija iz forme, ili prazno ako vrednost nije ispravna */
    private static function nazivAkcijeForme(string $postAkcija): string
    {
        return preg_match('/^[a-z_]{1,30}$/', $postAkcija) ? ' „' . $postAkcija . '“' : '';
    }

    public function update(int $id, array $data)
    {
        throw new LogicException('Zapisi u dnevniku se ne menjaju.');
    }

    public function delete(int $id)
    {
        throw new LogicException('Zapisi u dnevniku se ne brišu.');
    }

    /**
     * Zapisi, najnoviji prvo: ['akcija' => 'kartica', 'ishod' => '' | 'odbijeno', 'pretraga' => 'Marko', 'limit' => 30, 'offset' => 0].
     * Vraća [['id', 'admin_id', 'admin_ime', 'akcija', 'ishod', 'opis', 'ip', 'vreme'], ...]
     */
    public function list(array $conditions = [])
    {
        [$where, $tipovi, $vrednosti] = $this->uslov($conditions);
        $limit = max(1, (int)($conditions['limit'] ?? 30));
        $offset = max(0, (int)($conditions['offset'] ?? 0));

        $stmt = $this->conn->prepare(
            "SELECT id, admin_id, admin_ime, akcija, ishod, opis, ip, vreme
             FROM admin_dnevnik
             WHERE $where
             ORDER BY vreme DESC, id DESC
             LIMIT ? OFFSET ?"
        );
        $vrednosti[] = $limit;
        $vrednosti[] = $offset;
        $stmt->bind_param($tipovi . 'ii', ...$vrednosti);
        $stmt->execute();
        return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    }

    /** Koliko zapisa odgovara filteru (za strane) */
    public function broj(array $conditions = []): int
    {
        [$where, $tipovi, $vrednosti] = $this->uslov($conditions);
        $stmt = $this->conn->prepare("SELECT COUNT(*) AS broj FROM admin_dnevnik WHERE $where");
        if ($tipovi !== '') {
            $stmt->bind_param($tipovi, ...$vrednosti);
        }
        $stmt->execute();
        return (int)$stmt->get_result()->fetch_assoc()['broj'];
    }

    /** WHERE deo za filter: [sql, tipovi za bind_param, vrednosti] – tekst ide samo kroz parametre */
    private function uslov(array $conditions): array
    {
        $where = '1 = 1';
        $tipovi = '';
        $vrednosti = [];

        $akcija = (string)($conditions['akcija'] ?? '');
        if ($akcija !== '') {
            $where .= ' AND akcija = ?';
            $tipovi .= 's';
            $vrednosti[] = $akcija;
        }

        $ishod = (string)($conditions['ishod'] ?? '');
        if ($ishod === self::USPEH || $ishod === self::ODBIJENO) {
            $where .= ' AND ishod = ?';
            $tipovi .= 's';
            $vrednosti[] = $ishod;
        }

        $pretraga = trim((string)($conditions['pretraga'] ?? ''));
        if ($pretraga !== '') {
            // % i _ iz unosa se traže kao obični znaci, a ne kao džokeri u LIKE
            $uzorak = '%' . addcslashes($pretraga, '\\%_') . '%';
            $where .= ' AND (opis LIKE ? OR admin_ime LIKE ?)';
            $tipovi .= 'ss';
            $vrednosti[] = $uzorak;
            $vrednosti[] = $uzorak;
        }

        return [$where, $tipovi, $vrednosti];
    }
}
