<?php

/**
 * Izvoz tabele u CSV fajl koji srpski Excel otvara u kolonama:
 * UTF-8 sa BOM-om (da se č, ć, š, đ, ž vide ispravno) i separator ";".
 *
 * Zaštita od CSV injection: ćelija koja počinje sa = + - @, tabom ili znakom za novi red
 * dobija ' na početku, pa je Excel prikazuje kao tekst, a ne izvršava kao formulu.
 * Izuzetak važi samo za kolone sa iznosima (stanje, iznos transakcije): tu čist broj ("-1200,00") ostaje broj,
 * jer ne može biti formula. U svim ostalim kolonama (npr. telefon "+381641112222") pravilo važi bez izuzetka.
 */
class CsvIzvoz
{
    public const SEPARATOR = ';';

    /** Znaci od kojih Excel (i drugi programi za tabele) počinje formulu */
    private const OPASNI_POCECI = ['=', '+', '-', '@', "\t", "\r"];

    /** Vrednost ćelije bezbedna za otvaranje u Excelu; $iznos = true: kolona sa iznosom, čist broj ostaje broj */
    public static function bezbednaCelija($vrednost, bool $iznos = false): string
    {
        $tekst = (string)$vrednost;
        if ($iznos && preg_match('/^[+-]?\d+([.,]\d+)?$/', $tekst)) {
            return $tekst;
        }
        if ($tekst !== '' && in_array($tekst[0], self::OPASNI_POCECI, true)) {
            return "'" . $tekst;
        }
        return $tekst;
    }

    /**
     * Šalje fajl pregledaču za preuzimanje: zaglavlje, pa redovi (svaki red je niz vrednosti istim redom).
     * $koloneIznosa: redni brojevi kolona (od 0) sa iznosima, npr. [6, 7] – samo u njima čist broj ostaje broj.
     * Posle ovoga se na stranicu ne ispisuje ništa drugo.
     */
    public static function posalji(string $imeFajla, array $zaglavlje, array $redovi, array $koloneIznosa = []): void
    {
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $imeFajla . '"');
        header('Cache-Control: no-store');

        $izlaz = fopen('php://output', 'w');
        fwrite($izlaz, "\xEF\xBB\xBF");
        fputcsv($izlaz, array_map([self::class, 'bezbednaCelija'], $zaglavlje), self::SEPARATOR, '"', '');
        foreach ($redovi as $red) {
            $celije = [];
            foreach (array_values($red) as $i => $vrednost) {
                $celije[] = self::bezbednaCelija($vrednost, in_array($i, $koloneIznosa, true));
            }
            fputcsv($izlaz, $celije, self::SEPARATOR, '"', '');
        }
        fclose($izlaz);
    }
}
