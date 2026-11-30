<?php

/**
 * Izvoz tabele u CSV fajl koji srpski Excel otvara u kolonama:
 * UTF-8 sa BOM-om (da se č, ć, š, đ, ž vide ispravno) i separator ";".
 *
 * Zaštita od CSV injection: ćelija koja počinje sa = + - @, tabom ili znakom za novi red
 * dobija ' na početku, pa je Excel prikazuje kao tekst, a ne izvršava kao formulu.
 * Izuzetak je čist broj ("-1200,00", "+5"): on ne može biti formula, pa ostaje broj (iznosi u istoriji).
 */
class CsvIzvoz
{
    public const SEPARATOR = ';';

    /** Znaci od kojih Excel (i drugi programi za tabele) počinje formulu */
    private const OPASNI_POCECI = ['=', '+', '-', '@', "\t", "\r"];

    /** Vrednost ćelije bezbedna za otvaranje u Excelu */
    public static function bezbednaCelija($vrednost): string
    {
        $tekst = (string)$vrednost;
        if (preg_match('/^[+-]?\d+([.,]\d+)?$/', $tekst)) {
            return $tekst;
        }
        if ($tekst !== '' && in_array($tekst[0], self::OPASNI_POCECI, true)) {
            return "'" . $tekst;
        }
        return $tekst;
    }

    /**
     * Šalje fajl pregledaču za preuzimanje: zaglavlje, pa redovi (svaki red je niz vrednosti istim redom).
     * Posle ovoga se na stranicu ne ispisuje ništa drugo.
     */
    public static function posalji(string $imeFajla, array $zaglavlje, array $redovi): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $imeFajla . '"');
        header('Cache-Control: no-store');

        $izlaz = fopen('php://output', 'w');
        fwrite($izlaz, "\xEF\xBB\xBF");
        fputcsv($izlaz, array_map([self::class, 'bezbednaCelija'], $zaglavlje), self::SEPARATOR, '"', '');
        foreach ($redovi as $red) {
            fputcsv($izlaz, array_map([self::class, 'bezbednaCelija'], $red), self::SEPARATOR, '"', '');
        }
        fclose($izlaz);
    }
}
