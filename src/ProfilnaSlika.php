<?php

/**
 * Obrada profilne slike posle provere tipa i dimenzija (profil.php).
 *
 * Ako je u PHP-u uključen GD, slika se iseca na kvadrat (sredina), smanjuje na VELICINA × VELICINA piksela i
 * snima iznova kao JPG – tako se uklanjaju i podaci iz fotoaparata (EXIF, npr. GPS lokacija).
 * Bez GD-a server ne može da menja sliku, pa prihvata samo kvadratnu sliku do NAJVISE_BEZ_GD piksela
 * (isečak u pregledaču, js/profilna_slika.js, uvek šalje kvadratnu sliku 512 × 512).
 */
class ProfilnaSlika
{
    /** Veličina slike koja se čuva kad je GD uključen */
    public const VELICINA = 256;

    /** Najveća strana kvadratne slike koja se prihvata kad GD nije uključen */
    public const NAJVISE_BEZ_GD = 1024;

    /** Da li server može da menja sliku (PHP proširenje GD) */
    public static function gdUkljucen(): bool
    {
        return extension_loaded('gd') && function_exists('imagecreatetruecolor');
    }

    /**
     * Provera slike kad GD nije uključen: vraća poruku o grešci ili '' ako je slika u redu.
     * $sirina, $visina iz getimagesize().
     */
    public static function greskaBezGd(int $sirina, int $visina): string
    {
        if ($sirina !== $visina || $sirina > self::NAJVISE_BEZ_GD) {
            return 'Slika mora biti kvadratna, najviše ' . self::NAJVISE_BEZ_GD . ' × ' . self::NAJVISE_BEZ_GD . ' piksela.';
        }
        return '';
    }

    /**
     * Iseca sredinu slike na kvadrat, smanjuje je na VELICINA × VELICINA i snima kao JPG u $cilj.
     * $tip je MIME tip pročitan iz sadržaja fajla (image/jpeg, image/png, image/webp). Vraća false ako ne uspe.
     */
    public static function smanji(string $izvor, string $tip, string $cilj): bool
    {
        $ucitaj = [
            'image/jpeg' => 'imagecreatefromjpeg',
            'image/png' => 'imagecreatefrompng',
            'image/webp' => 'imagecreatefromwebp',
        ][$tip] ?? null;
        if ($ucitaj === null || !function_exists($ucitaj)) {
            return false;
        }

        $original = @$ucitaj($izvor);
        if ($original === false) {
            return false;
        }

        $sirina = imagesx($original);
        $visina = imagesy($original);
        $strana = min($sirina, $visina);
        $x = intdiv($sirina - $strana, 2);
        $y = intdiv($visina - $strana, 2);

        $nova = imagecreatetruecolor(self::VELICINA, self::VELICINA);
        // Providni delovi PNG/WebP slike postaju beli (JPG nema providnost)
        imagefill($nova, 0, 0, imagecolorallocate($nova, 255, 255, 255));
        imagecopyresampled($nova, $original, 0, 0, $x, $y, self::VELICINA, self::VELICINA, $strana, $strana);

        $uspeh = imagejpeg($nova, $cilj, 88);
        imagedestroy($original);
        imagedestroy($nova);
        return $uspeh;
    }
}
