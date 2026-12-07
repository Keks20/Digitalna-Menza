<?php
/**
 * Adrese lokalnih CSS i JS fajlova sa oznakom verzije.
 *
 * Putanji se dodaje ?v=<vreme poslednje izmene fajla>, pa pregledač posle svake izmene fajla
 * učitava novu verziju umesto one iz keša. Adrese sa CDN-a (http://, https://, //) i fajlovi
 * koji ne postoje vraćaju se nepromenjeni.
 *
 * Upotreba: Resurs::adresa('css/style.css')  →  'css/style.css?v=1764500000'
 */
class Resurs
{
    /** Koren aplikacije – putanje se računaju od njega. */
    private const KOREN = __DIR__ . '/..';

    public static function adresa(string $putanja): string
    {
        if ($putanja === '' || preg_match('#^([a-z][a-z0-9+.-]*:|//)#i', $putanja) || str_contains($putanja, '?')) {
            return $putanja;
        }

        $fajl = self::KOREN . '/' . ltrim($putanja, '/');
        if (!is_file($fajl)) {
            return $putanja;
        }

        return $putanja . '?v=' . filemtime($fajl);
    }
}
