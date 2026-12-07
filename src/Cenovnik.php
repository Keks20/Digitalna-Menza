<?php

require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/TipObrokaRepository.php';
require_once __DIR__ . '/PodesavanjaRepository.php';
require_once __DIR__ . '/Student.php';

/**
 * Cenovnik obroka – jedino mesto na kom se računa cena obroka za studenta.
 *
 *   budžet            = budžetska (osnovna) cena iz tipovi_obroka.cena
 *   samofinansiranje  = budžetska cena × faktor          (podešavanje samofinansiranje_nacin = 'faktor')
 *                     = tipovi_obroka.cena_samofinansiranje (podešavanje samofinansiranje_nacin = 'rucno')
 *
 * Učitava se jednom po zahtevu (Cenovnik::ucitaj()): način, faktor, budžetske i ručne cene.
 * Kad podešavanje ne postoji, važi faktor Student::FAKTOR_SAMOFINANSIRANJE.
 * Već kupljeni obroci se ne menjaju – njihova cena je zapamćena u kupljeni_obroci.cena_po_obroku.
 */
class Cenovnik
{
    public const NACINI = [
        'faktor' => 'Uvećanje budžetske cene',
        'rucno' => 'Posebna cena za svaki obrok',
    ];
    public const NAJMANJI_FAKTOR = 1;
    public const NAJVECI_FAKTOR = 10;
    public const KORAK_FAKTORA = 0.5;

    /** @var Cenovnik|null cenovnik učitan u ovom zahtevu */
    private static $ucitan = null;

    /** @var string 'faktor' | 'rucno' */
    private $nacin;
    /** @var float */
    private $faktor;
    /** @var TipObroka[] po id-ju, redom doručak, ručak, večera */
    private $tipovi;

    private function __construct(string $nacin, float $faktor, array $tipovi)
    {
        $this->nacin = $nacin;
        $this->faktor = $faktor;
        $this->tipovi = [];
        foreach ($tipovi as $tip) {
            $this->tipovi[(int)$tip->id] = $tip;
        }
    }

    /**
     * Cenovnik za ovaj zahtev; $ponovo = true čita bazu iznova (posle izmene cena, u testu).
     */
    public static function ucitaj(bool $ponovo = false): self
    {
        if (self::$ucitan === null || $ponovo) {
            $podesavanja = (new PodesavanjaRepository())->sva();

            $nacin = $podesavanja['samofinansiranje_nacin'] ?? 'faktor';
            if (!isset(self::NACINI[$nacin])) {
                $nacin = 'faktor';
            }
            $faktor = (float)($podesavanja['samofinansiranje_faktor'] ?? Student::FAKTOR_SAMOFINANSIRANJE);
            if (!self::ispravanFaktor($faktor)) {
                $faktor = (float)Student::FAKTOR_SAMOFINANSIRANJE;
            }

            self::$ucitan = new self($nacin, $faktor, (new TipObrokaRepository())->list());
        }
        return self::$ucitan;
    }

    /** Faktor od 1 do 10, u koracima od 0,5 */
    public static function ispravanFaktor(float $faktor): bool
    {
        return $faktor >= self::NAJMANJI_FAKTOR && $faktor <= self::NAJVECI_FAKTOR
            && abs($faktor / self::KORAK_FAKTORA - round($faktor / self::KORAK_FAKTORA)) < 0.000001;
    }

    /** 3 -> "3", 2.5 -> "2,5" */
    public static function prikazFaktora(float $faktor): string
    {
        return str_replace('.', ',', (string)round($faktor, 1));
    }

    public function nacin(): string
    {
        return $this->nacin;
    }

    public function faktor(): float
    {
        return $this->faktor;
    }

    /** @return TipObroka[] doručak, ručak, večera */
    public function tipovi(): array
    {
        return array_values($this->tipovi);
    }

    public function budzetskaCena(int $tipId): float
    {
        return isset($this->tipovi[$tipId]) ? round((float)$this->tipovi[$tipId]->cena, 2) : 0.0;
    }

    /** Budžetska cena × faktor (prikaz u režimu „faktor“ i početna vrednost za ručni unos) */
    public function izracunataCena(int $tipId): float
    {
        return round($this->budzetskaCena($tipId) * $this->faktor, 2);
    }

    /** Ručno uneta cena za samofinansirajuće ili null dok nije uneta */
    public function rucnaCena(int $tipId): ?float
    {
        $cena = $this->tipovi[$tipId]->cena_samofinansiranje ?? null;
        return $cena === null ? null : round((float)$cena, 2);
    }

    /**
     * Cena za samofinansirajuće po trenutnom načinu. U ručnom načinu bez unete cene
     * (ne bi trebalo da se desi – čuvanje to ne dozvoljava) važi izračunata cena.
     */
    public function cenaSamofinansiranje(int $tipId): float
    {
        if ($this->nacin === 'rucno') {
            return $this->rucnaCena($tipId) ?? $this->izracunataCena($tipId);
        }
        return $this->izracunataCena($tipId);
    }

    /** Cena jednog obroka za ovog studenta (kupovina, jelovnik) */
    public function cenaZa(Student $student, int $tipId): float
    {
        return $student->jeSamofinansirajuci() ? $this->cenaSamofinansiranje($tipId) : $this->budzetskaCena($tipId);
    }

    /** "3× budžetska cena" | "posebna cena za svaki obrok" (opis kategorije, admin „Studenti“) */
    public function opisCeneSamofinansiranja(): string
    {
        return $this->nacin === 'rucno'
            ? 'posebna cena za svaki obrok'
            : self::prikazFaktora($this->faktor) . '× budžetska cena';
    }

    /**
     * Čuva način, faktor, budžetske i ručne cene u jednoj transakciji baze.
     * $budzetske: [tip_id => 120.0, ...] za sve obroke; $rucne: [tip_id => 400.0, ...] – koriste se samo u ručnom načinu
     * (u načinu „faktor“ ručne cene ostaju kakve jesu); faktor se menja samo u načinu „faktor“.
     * Vrednosti moraju biti proverene pre poziva (admin_jelovnik.php).
     *
     * Vraća opis promena za dnevnik akcija (prazan string kad se ništa nije promenilo), npr.
     * "Budžet: Ručak 120 → 130. Samofinansiranje: faktor 3 → ručno; Ručak 360 → 400".
     * $zapis (nije obavezno) – upis u dnevnik akcija sa rezultatom, poziva se u istoj transakciji pre commit-a.
     */
    public static function sacuvaj(string $nacin, float $faktor, array $budzetske, array $rucne, ?callable $zapis = null): string
    {
        if (!isset(self::NACINI[$nacin])) {
            throw new InvalidArgumentException('Nepoznat način cene za samofinansirajuće.');
        }

        $conn = Database::getInstance();
        $tipRepo = new TipObrokaRepository();
        $podesavanjaRepo = new PodesavanjaRepository();

        $conn->begin_transaction();
        try {
            $stari = self::ucitaj(true);
            $noviFaktor = $nacin === 'faktor' ? $faktor : $stari->faktor;

            foreach ($stari->tipovi as $tipId => $tip) {
                $rucna = $nacin === 'rucno' ? $rucne[$tipId] : $stari->rucnaCena($tipId);
                $tipRepo->postaviCene($tipId, $budzetske[$tipId], $rucna);
            }
            $podesavanjaRepo->postavi('samofinansiranje_nacin', $nacin);
            $podesavanjaRepo->postavi('samofinansiranje_faktor', (string)round($noviFaktor, 1));

            $novi = self::ucitaj(true);
            $opis = self::opisPromena($stari, $novi);
            if ($zapis !== null && $opis !== '') {
                $zapis($opis);
            }
            $conn->commit();
        } catch (Throwable $e) {
            $conn->rollback();
            self::$ucitan = null;
            throw $e;
        }

        return self::opisPromena($stari, $novi);
    }

    /** Opis razlika između dva cenovnika za dnevnik akcija */
    private static function opisPromena(Cenovnik $stari, Cenovnik $novi): string
    {
        $budzet = [];
        $samofinansiranje = [];
        foreach ($novi->tipovi as $tipId => $tip) {
            if (abs($stari->budzetskaCena($tipId) - $novi->budzetskaCena($tipId)) >= 0.005) {
                $budzet[] = $tip->naziv . ' ' . self::kratko($stari->budzetskaCena($tipId)) . ' → ' . self::kratko($novi->budzetskaCena($tipId));
            }
            if (abs($stari->cenaSamofinansiranje($tipId) - $novi->cenaSamofinansiranje($tipId)) >= 0.005) {
                $samofinansiranje[] = $tip->naziv . ' ' . self::kratko($stari->cenaSamofinansiranje($tipId))
                    . ' → ' . self::kratko($novi->cenaSamofinansiranje($tipId));
            }
        }

        $nacinPre = $stari->nacin === 'rucno' ? 'ručno' : 'faktor ' . self::prikazFaktora($stari->faktor);
        $nacinPosle = $novi->nacin === 'rucno' ? 'ručno' : 'faktor ' . self::prikazFaktora($novi->faktor);

        $delovi = [];
        if (!empty($budzet)) {
            $delovi[] = 'Budžet: ' . implode(', ', $budzet);
        }
        $sf = [];
        if ($nacinPre !== $nacinPosle) {
            $sf[] = $nacinPre . ' → ' . $nacinPosle;
        }
        if (!empty($samofinansiranje)) {
            $sf[] = implode(', ', $samofinansiranje);
        }
        if (!empty($sf)) {
            $delovi[] = 'Samofinansiranje: ' . implode('; ', $sf);
        }
        return implode('. ', $delovi);
    }

    /** 360 -> "360", 157.5 -> "157,50" (kratak zapis cene za dnevnik) */
    private static function kratko(float $cena): string
    {
        return $cena == floor($cena) ? (string)(int)$cena : number_format($cena, 2, ',', '');
    }
}
