<?php

/**
 * QR bon za obrok.
 *
 * Tekst u QR kodu: "DM1.<kartica_id>.<tip_obroka_id>.<vreme>.<potpis>"
 *   vreme  – Unix vreme kad je bon napravljen
 *   potpis – HMAC-SHA256 (prvih 16 znakova) od kartice, tipa i vremena, sa tajnim ključem iz config.php
 *
 * Bez ključa niko ne može da napravi ispravan bon, a stari bon (npr. snimak ekrana)
 * prestaje da važi posle VAZI_SEKUNDI. Stranica Moji obroci zato traži novi bon svakih OSVEZAVANJE sekundi,
 * dok se bon ne iskoristi.
 * Bon važi samo jednom: kasa pri izdavanju upisuje njegov potpis u iskorisceni_obroci.bon_kljuc.
 * Da li student još ima obroka proverava kasa pri izdavanju, ne bon.
 */
class Bon
{
    public const OSVEZAVANJE = 15;
    public const VAZI_SEKUNDI = 20;
    /** Bon pravi server, pa je dovoljna mala tolerancija za vreme u budućnosti */
    private const TOLERANCIJA = 5;
    private const PREFIKS = 'DM1';

    /** Pravi tekst bona za karticu i tip obroka */
    public static function napravi(int $karticaId, int $tipObrokaId, ?int $vreme = null): string
    {
        $vreme = $vreme ?? time();
        return self::PREFIKS . '.' . $karticaId . '.' . $tipObrokaId . '.' . $vreme . '.'
            . self::potpis($karticaId, $tipObrokaId, $vreme);
    }

    /**
     * Provera bona na kasi.
     * Vraća ['ispravan' => true, 'kartica_id' => 1, 'tip_obroka_id' => 2, 'vreme' => 1793915376, 'kljuc' => 'a1b2c3d4e5f6a7b8']
     * ili ['ispravan' => false, 'greska' => 'Bon je istekao – student treba da osveži stranicu.']
     */
    public static function proveri(string $tekst, ?int $sada = null): array
    {
        $sada = $sada ?? time();
        $delovi = self::procitaj($tekst);
        if ($delovi === null) {
            return ['ispravan' => false, 'greska' => 'Ovo nije QR bon Digitalne menze.'];
        }
        [$karticaId, $tipObrokaId, $vreme, $potpis] = $delovi;

        if (!hash_equals(self::potpis($karticaId, $tipObrokaId, $vreme), $potpis)) {
            return ['ispravan' => false, 'greska' => 'Bon nije ispravan (pogrešan potpis).'];
        }
        if ($vreme > $sada + self::TOLERANCIJA) {
            return ['ispravan' => false, 'greska' => 'Bon nije ispravan (vreme u budućnosti).'];
        }
        if ($sada - $vreme > self::VAZI_SEKUNDI) {
            return ['ispravan' => false, 'greska' => 'Bon je istekao – student treba da osveži stranicu.'];
        }

        return ['ispravan' => true, 'kartica_id' => $karticaId, 'tip_obroka_id' => $tipObrokaId, 'vreme' => $vreme, 'kljuc' => $potpis];
    }

    /**
     * Ključ (potpis) bona date kartice, i kad je bon istekao; null kad tekst nije njen ispravan bon.
     * Stranica Moji obroci tako proverava da li je prikazani bon u međuvremenu iskorišćen.
     */
    public static function kljuc(string $tekst, int $karticaId): ?string
    {
        $delovi = self::procitaj($tekst);
        if ($delovi === null || $delovi[0] !== $karticaId || !hash_equals(self::potpis($delovi[0], $delovi[1], $delovi[2]), $delovi[3])) {
            return null;
        }
        return $delovi[3];
    }

    /** Delovi teksta bona [kartica_id, tip_obroka_id, vreme, potpis] ili null kad oblik nije dobar; potpis ovde nije proveren */
    private static function procitaj(string $tekst): ?array
    {
        $delovi = explode('.', trim($tekst));
        if (count($delovi) !== 5 || $delovi[0] !== self::PREFIKS
            || !ctype_digit($delovi[1]) || !ctype_digit($delovi[2]) || !ctype_digit($delovi[3])) {
            return null;
        }
        return [(int)$delovi[1], (int)$delovi[2], (int)$delovi[3], $delovi[4]];
    }

    private static function potpis(int $karticaId, int $tipObrokaId, int $vreme): string
    {
        return substr(hash_hmac('sha256', $karticaId . '|' . $tipObrokaId . '|' . $vreme, self::tajna()), 0, 16);
    }

    private static function tajna(): string
    {
        static $tajna = null;
        if ($tajna === null) {
            $config = include __DIR__ . '/../config.php';
            $tajna = $config['qr_tajna'] ?? 'digitalna-menza-razvoj-2026';
        }
        return $tajna;
    }
}
