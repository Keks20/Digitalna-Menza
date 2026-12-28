<?php

require_once __DIR__ . '/Format.php';

class TipObroka
{
    // id iz tabele tipovi_obroka
    public const DORUCAK = 1;
    public const RUCAK = 2;
    public const VECERA = 3;

    /** Do GRANICNI_DAN u mesecu (i za sledeći mesec uvek) kupuje se najmanje NAJMANJE_DO_20 obroka iste vrste */
    public const NAJMANJE_DO_20 = 10;
    public const GRANICNI_DAN = 20;

    public $id;
    public $naziv;
    public $cena;                    // budžetska (osnovna) cena
    public $cena_samofinansiranje;   // ručna cena za samofinansirajuće ili null (koristi je src/Cenovnik.php)
    public $vreme_od;
    public $vreme_do;

    public function __construct(array $data = [])
    {
        $this->id = $data['id'] ?? null;
        $this->naziv = $data['naziv'] ?? '';
        $this->cena = (float)($data['cena'] ?? 0);
        $this->cena_samofinansiranje = isset($data['cena_samofinansiranje']) ? (float)$data['cena_samofinansiranje'] : null;
        $this->vreme_od = $data['vreme_od'] ?? '';
        $this->vreme_do = $data['vreme_do'] ?? '';
    }

    /**
     * Koliko najmanje obroka jedne vrste mora da se kupi za dati mesec ('Y-m-01'):
     * 10 do 20. u mesecu, 1 (pojedinačno) od 21. za tekući mesec; za sledeći mesec uvek 10.
     * Kad je do 20. ostalo manje od 10 dana (20. februar, 28 dana), najmanje je onoliko koliko je ostalo dana (9).
     */
    public static function najmanjeZaKupovinu(string $mesec, ?int $vreme = null): int
    {
        $vreme = $vreme ?? time();
        if ($mesec !== date('Y-m-01', $vreme)) {
            return self::NAJMANJE_DO_20;
        }
        $dan = (int)date('j', $vreme);
        if ($dan > self::GRANICNI_DAN) {
            return 1;
        }
        $ostaloDana = (int)date('t', $vreme) - $dan + 1;
        return min(self::NAJMANJE_DO_20, $ostaloDana);
    }

    /** Subota ili nedelja – tada nema večere, nego se uz ručak dobija lanč paket */
    public static function jeVikend(?int $vreme = null): bool
    {
        return (int)date('N', $vreme ?? time()) >= 6;
    }

    /**
     * Naziv i vreme svakog obroka za dati dan ('Y-m-d'), za prikaz jelovnika:
     * [1 => ['naziv' => 'Doručak', 'vreme' => '07:00–09:30'], ...]
     * Vikendom je umesto večere "Lanč paket (uz ručak)", u vreme ručka.
     */
    public static function zaDan(array $tipovi, string $datum): array
    {
        $obroci = [];
        foreach ($tipovi as $tip) {
            $obroci[(int)$tip->id] = ['naziv' => $tip->naziv, 'vreme' => $tip->radnoVreme()];
        }
        if (self::jeVikend(strtotime($datum)) && isset($obroci[self::VECERA], $obroci[self::RUCAK])) {
            $obroci[self::VECERA] = ['naziv' => 'Lanč paket (uz ručak)', 'vreme' => $obroci[self::RUCAK]['vreme']];
        }
        return $obroci;
    }

    /** "07:00–09:30" */
    public function radnoVreme(): string
    {
        return Format::vreme($this->vreme_od) . '–' . Format::vreme($this->vreme_do);
    }
}
