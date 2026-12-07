<?php
/**
 * LOGIKA: unos jelovnika po danu i menzi i izmena cena obroka (samo administrator).
 * Izgled je u views/admin_jelovnik.view.php.
 *
 * Adresa: admin_jelovnik.php?menza=1&dan=2026-11-05 (podrazumevano: prva menza, danas)
 *
 * Forma šalje POST sa poljem "akcija":
 *   sacuvaj  – čuva jela za izabrani dan; dugme "objavi" (studenti vide) ili "nacrt" (U izmeni)
 *   kopiraj  – kopira jela iz prethodnog dana u izabrani dan, kao nacrt
 *   cene     – menja budžetske cene obroka i cenu za samofinansirajuće (važe odmah; već kupljeni obroci
 *              zadržavaju staru cenu). Cena za samofinansirajuće je ili budžetska × faktor (od 1 do 10, korak 0,5),
 *              ili posebna (ručna) cena za svaki obrok – od budžetske cene istog obroka do NAJVISA_CENA.
 *              Pri povratku na faktor ručne cene ostaju u bazi, samo se ne koriste.
 *              Sve se čuva u jednoj transakciji (src/Cenovnik.php), a u dnevnik akcija ide jedan upis sa svim promenama.
 * Čuvanje, objava i kopiranje jelovnika se takođe upisuju u dnevnik (akcija 'jelovnik').
 * Posle uspešnog čuvanja radi se preusmeravanje na isti dan (Post/Redirect/Get),
 * pa osvežavanje stranice ne šalje formu ponovo.
 *
 * Prikaz dobija:
 *   $admin              Admin        prijavljeni administrator
 *   $menze              array        [['id', 'naziv', ..., 'izabrana' (bool), 'url'], ...]
 *   $izabranaMenza      array        menza čiji se jelovnik unosi
 *   $izabraniDan        string       'Y-m-d'
 *   $dani               array        7 dana: ['datum', 'dan', 'broj', 'izabran', 'danas', 'status', 'url']
 *   $nedeljaOpis        string       npr. "2–8. novembar 2026."
 *   $prethodnaNedeljaUrl, $sledecaNedeljaUrl  string
 *   $tipoviObroka       TipObroka[]  doručak, ručak, večera: id, naziv, cena, radnoVreme()
 *   $forma              array        [tip_obroka_id => [['jelo' => '...', 'posno' => bool], ...]] – BROJ_JELA redova po obroku
 *   $statusDana         string       'objavljen' | 'u_izmeni' | 'nije_unet'
 *   $ceneUFormi         array        [tip_obroka_id => '120'] vrednosti za polja budžetskih cena
 *   $NACINI             array        ['faktor' => 'Uvećanje budžetske cene', 'rucno' => 'Posebna cena za svaki obrok']
 *   $nacinUFormi        string       'faktor' | 'rucno' – izabrano dugme
 *   $faktorUFormi       string       npr. '3' ili '2.5' – vrednost polja faktor
 *   $izracunate         array        [tip_obroka_id => 360.0] – budžetska × faktor (samo za čitanje; js/admin_jelovnik.js računa ponovo dok se kuca)
 *   $rucneUFormi        array        [tip_obroka_id => '400'] – ručne cene; dok nisu unete, popunjene izračunatom cenom
 *   $rucneUnete         array        [tip_obroka_id => bool] – false: ručna cena još nije sačuvana (JavaScript je popunjava pri prelasku na ručni unos)
 *   $FAKTOR             array        ['min' => 1, 'max' => 10, 'korak' => 0.5] – za polje faktor
 *   $NAZIVI_STATUSA     array        ['objavljen' => 'Objavljen', ...] za značke
 *   $poruka             array|null   ['tip' => 'success'|'danger', 'tekst' => '...'] posle čuvanja
 *   $greske             string[]     greške u formi (forma ostaje popunjena)
 *   $csrfToken          string
 *
 * Imena polja u formi:
 *   jela[<tip_obroka_id>][<0..BROJ_JELA-1>][jelo], jela[<tip_obroka_id>][<0..BROJ_JELA-1>][posno] (checkbox)
 *   cena[<tip_obroka_id>], nacin_samofinansiranja (faktor | rucno), faktor, cena_samofinansiranje[<tip_obroka_id>]
 *   akcija, dugme (objavi | nacrt), csrf_token
 */
$dozvoljeneUloge = ['admin'];
require_once __DIR__ . '/includes/provera_admina.php';
require_once __DIR__ . '/src/MenzaRepository.php';
require_once __DIR__ . '/src/Cenovnik.php';
require_once __DIR__ . '/src/JelovnikRepository.php';
require_once __DIR__ . '/src/Format.php';
require_once __DIR__ . '/src/Poruka.php';
require_once __DIR__ . '/src/Kalendar.php';
require_once __DIR__ . '/src/AdminDnevnikRepository.php';

const BROJ_JELA = 3;          // toliko polja po obroku (kao u Figmi)
const MAKS_DUZINA_JELA = 150; // kolona jelovnik.jelo je VARCHAR(150)
const NAJNIZA_CENA = 1;
const NAJVISA_CENA = 10000;

$NAZIVI_STATUSA = [
    'objavljen' => 'Objavljen',
    'u_izmeni' => 'U izmeni',
    'nije_unet' => 'Nije unet',
];

$menzaRepo = new MenzaRepository();
$jelovnikRepo = new JelovnikRepository();

$menze = $menzaRepo->list();
$cenovnik = Cenovnik::ucitaj();
$tipoviObroka = $cenovnik->tipovi();
$NACINI = Cenovnik::NACINI;
$FAKTOR = ['min' => Cenovnik::NAJMANJI_FAKTOR, 'max' => Cenovnik::NAJVECI_FAKTOR, 'korak' => Cenovnik::KORAK_FAKTORA];

/** Broj iz polja forme ("120", "92,5") ili null kad nije broj */
function brojIzPolja($vrednost): ?float
{
    $vrednost = str_replace(',', '.', trim((string)$vrednost));
    return is_numeric($vrednost) ? (float)$vrednost : null;
}

/** Vrednost za polje cene: 120 -> "120", 92.5 -> "92,50" */
function cenaZaPolje(float $cena): string
{
    return $cena == floor($cena) ? (string)(int)$cena : number_format($cena, 2, ',', '');
}

// ---------- Izabrana menza i dan (iz adrese ili iz forme) ----------
$izabranaMenza = $menze[0];
$menzaId = (int)($_POST['menza'] ?? $_GET['menza'] ?? 0);
foreach ($menze as $menza) {
    if ((int)$menza['id'] === $menzaId) {
        $izabranaMenza = $menza;
    }
}
$izabranaMenzaId = (int)$izabranaMenza['id'];
$izabraniDan = Kalendar::datumIzAdrese($_POST['dan'] ?? $_GET['dan'] ?? null, date('Y-m-d'));

/** Link ka unosu jelovnika za datu menzu i dan */
function adminJelovnikUrl(int $menzaId, string $dan): string
{
    return 'admin_jelovnik.php?' . http_build_query(['menza' => $menzaId, 'dan' => $dan]);
}

/** Prazna forma: BROJ_JELA praznih redova za svaki obrok */
/**
 * Opis izmena jelovnika jednog dana za dnevnik akcija, po obroku: dodata (+) i uklonjena (−) jela i promena oznake „Posno“.
 * $stari = [tip_id => [StavkaJelovnika, ...]] (iz baze), $novi = [tip_id => [['jelo' => ..., 'posno' => bool], ...]].
 * Primer: "Ručak: + Pasulj, − Gulaš, posno: Pasulj". Prazan string kad se jela nisu promenila.
 */
function opisIzmenaJelovnika(array $stari, array $novi, array $tipoviObroka): string
{
    $delovi = [];
    foreach ($tipoviObroka as $tip) {
        $pre = [];
        foreach ($stari[$tip->id] ?? [] as $stavka) {
            $pre[$stavka->jelo] = (bool)$stavka->posno;
        }
        $posle = [];
        foreach ($novi[$tip->id] ?? [] as $jelo) {
            $posle[$jelo['jelo']] = !empty($jelo['posno']);
        }
        $promene = [];
        foreach (array_diff_key($posle, $pre) as $jelo => $posno) {
            $promene[] = '+ ' . $jelo;
        }
        foreach (array_diff_key($pre, $posle) as $jelo => $posno) {
            $promene[] = '− ' . $jelo;
        }
        foreach (array_intersect_key($posle, $pre) as $jelo => $posno) {
            if ($posno !== $pre[$jelo]) {
                $promene[] = ($posno ? 'posno: ' : 'nije posno: ') . $jelo;
            }
        }
        if ($promene) {
            $delovi[] = $tip->naziv . ': ' . implode(', ', $promene);
        }
    }
    return implode('; ', $delovi);
}

function praznaForma(array $tipoviObroka): array
{
    $forma = [];
    foreach ($tipoviObroka as $tip) {
        $forma[$tip->id] = array_fill(0, BROJ_JELA, ['jelo' => '', 'posno' => false]);
    }
    return $forma;
}

/** Forma popunjena jelima iz baze */
function formaIzBaze(array $tipoviObroka, array $jelovnik): array
{
    $forma = praznaForma($tipoviObroka);
    foreach ($jelovnik as $tipId => $stavke) {
        foreach (array_slice($stavke, 0, BROJ_JELA) as $i => $stavka) {
            $forma[$tipId][$i] = ['jelo' => $stavka->jelo, 'posno' => $stavka->posno];
        }
    }
    return $forma;
}

$greske = [];
$forma = null;

// =====================================================================
// POST – čuvanje
// =====================================================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $akcija = $_POST['akcija'] ?? '';
    $nazad = adminJelovnikUrl($izabranaMenzaId, $izabraniDan);

    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $dnevnik->odbijenToken($admin, $akcija === 'cene' ? 'cene' : 'jelovnik', (string)$akcija);
        Poruka::postavi('danger', 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.');
        header('Location: ' . $nazad);
        exit;
    }

    // ---------- Jela za dan ----------
    if ($akcija === 'sacuvaj') {
        $objavi = ($_POST['dugme'] ?? '') === 'objavi';
        $poslato = $_POST['jela'] ?? [];
        $forma = praznaForma($tipoviObroka);
        $zaCuvanje = [];
        $brojJela = 0;

        foreach ($tipoviObroka as $tip) {
            for ($i = 0; $i < BROJ_JELA; $i++) {
                $jelo = trim((string)($poslato[$tip->id][$i]['jelo'] ?? ''));
                $posno = !empty($poslato[$tip->id][$i]['posno']);
                $forma[$tip->id][$i] = ['jelo' => $jelo, 'posno' => $posno];

                if ($jelo === '') {
                    continue;   // prazno polje se preskače
                }
                if (mb_strlen($jelo) > MAKS_DUZINA_JELA) {
                    $greske[] = $tip->naziv . ', ' . ($i + 1) . '. jelo: najviše ' . MAKS_DUZINA_JELA . ' znakova.';
                    continue;
                }
                $zaCuvanje[$tip->id][] = ['jelo' => $jelo, 'posno' => $posno];
                $brojJela++;
            }
        }

        if ($objavi && $brojJela === 0) {
            $greske[] = 'Za objavu je potrebno bar jedno jelo.';
        }

        if (empty($greske)) {
            $ishod = $brojJela === 0 ? 'obrisan' : ($objavi ? 'objavljen' : 'sačuvan kao nacrt');
            $izmene = opisIzmenaJelovnika($jelovnikRepo->zaDanSvi($izabranaMenzaId, $izabraniDan), $zaCuvanje, $tipoviObroka);
            $jelovnikRepo->sacuvajDan($izabranaMenzaId, $izabraniDan, $zaCuvanje, $objavi, $dnevnik->zapis($admin, 'jelovnik',
                fn() => 'Jelovnik za ' . Format::datum($izabraniDan) . ' (' . $izabranaMenza['naziv'] . ') ' . $ishod . ', ' . $brojJela . ' '
                    . Format::mnozina($brojJela, 'jelo', 'jela', 'jela') . ($izmene !== '' ? '; ' . $izmene : '; jela bez izmene') . '.'));
            if ($brojJela === 0) {
                Poruka::postavi('success', 'Jelovnik za ' . Format::datum($izabraniDan) . ' je obrisan.');
            } elseif ($objavi) {
                Poruka::postavi('success', 'Jelovnik za ' . Format::datum($izabraniDan) . ' je objavljen – studenti ga vide.');
            } else {
                Poruka::postavi('success', 'Jelovnik za ' . Format::datum($izabraniDan) . ' je sačuvan kao nacrt (studenti ga još ne vide).');
            }
            header('Location: ' . $nazad);
            exit;
        }
        // Ima grešaka: stranica se prikazuje sa poslatim vrednostima ($forma)
        $dnevnik->odbijeno($admin, 'jelovnik', 'Odbijeno čuvanje jelovnika za ' . Format::datum($izabraniDan) . ' ('
            . $izabranaMenza['naziv'] . '): ' . implode(' ', $greske));
    }

    // ---------- Kopiranje od prethodnog dana ----------
    elseif ($akcija === 'kopiraj') {
        $juce = Kalendar::pomeri($izabraniDan, -1);
        $jelovnikJuce = $jelovnikRepo->zaDanSvi($izabranaMenzaId, $juce);

        if (empty($jelovnikJuce)) {
            $dnevnik->odbijeno($admin, 'jelovnik', 'Odbijeno kopiranje u ' . Format::datum($izabraniDan) . ' (' . $izabranaMenza['naziv']
                . '): za ' . Format::datum($juce) . ' nema jelovnika.');
            Poruka::postavi('danger', 'Za ' . Format::datum($juce) . ' nema jelovnika koji bi se kopirao.');
        } else {
            $stavke = [];
            foreach ($jelovnikJuce as $tipId => $jela) {
                foreach ($jela as $stavka) {
                    $stavke[$tipId][] = ['jelo' => $stavka->jelo, 'posno' => $stavka->posno];
                }
            }
            $jelovnikRepo->sacuvajDan($izabranaMenzaId, $izabraniDan, $stavke, false, $dnevnik->zapis($admin, 'jelovnik',
                fn() => 'Jelovnik od ' . Format::datum($juce) . ' kopiran u ' . Format::datum($izabraniDan) . ' (' . $izabranaMenza['naziv'] . ') kao nacrt.'));
            Poruka::postavi('success', 'Jela od ' . Format::datum($juce) . ' su kopirana kao nacrt – proveri ih pa objavi.');
        }
        header('Location: ' . $nazad);
        exit;
    }

    // ---------- Cene obroka ----------
    elseif ($akcija === 'cene') {
        $poslateCene = (array)($_POST['cena'] ?? []);
        $poslateRucne = (array)($_POST['cena_samofinansiranje'] ?? []);
        $nacin = (string)($_POST['nacin_samofinansiranja'] ?? '');
        $faktor = brojIzPolja($_POST['faktor'] ?? '');
        $budzetske = [];
        $rucne = [];

        foreach ($tipoviObroka as $tip) {
            $cena = brojIzPolja($poslateCene[$tip->id] ?? '');
            if ($cena === null || $cena < NAJNIZA_CENA || $cena > NAJVISA_CENA) {
                $greske[] = $tip->naziv . ': budžetska cena mora biti broj od ' . NAJNIZA_CENA . ' do ' . NAJVISA_CENA . ' RSD.';
                continue;
            }
            $budzetske[$tip->id] = round($cena, 2);
        }

        if (!isset($NACINI[$nacin])) {
            $greske[] = 'Izaberi kako se računa cena za samofinansirajuće.';
        } elseif ($nacin === 'faktor') {
            if ($faktor === null || !Cenovnik::ispravanFaktor($faktor)) {
                $greske[] = 'Faktor mora biti broj od ' . $FAKTOR['min'] . ' do ' . $FAKTOR['max'] . ', u koracima od 0,5.';
            } else {
                // Izračunata cena ne sme da pređe najvišu cenu koju sistem prima
                foreach ($tipoviObroka as $tip) {
                    if (isset($budzetske[$tip->id]) && round($budzetske[$tip->id] * $faktor, 2) > NAJVISA_CENA) {
                        $greske[] = $tip->naziv . ': budžetska cena × faktor je veća od ' . Format::cena(NAJVISA_CENA) . '.';
                    }
                }
            }
        } else {
            // Ručni unos: sva tri obroka moraju imati cenu, od budžetske cene istog obroka do NAJVISA_CENA
            foreach ($tipoviObroka as $tip) {
                $rucna = brojIzPolja($poslateRucne[$tip->id] ?? '');
                $najmanje = $budzetske[$tip->id] ?? NAJNIZA_CENA;
                if ($rucna === null) {
                    $greske[] = $tip->naziv . ': unesi cenu za samofinansirajuće.';
                } elseif ($rucna < $najmanje || $rucna > NAJVISA_CENA) {
                    $greske[] = $tip->naziv . ': cena za samofinansirajuće mora biti od ' . Format::cena($najmanje)
                        . (isset($budzetske[$tip->id]) ? ' (budžetska cena)' : '') . ' do ' . Format::cena(NAJVISA_CENA) . '.';
                } else {
                    $rucne[$tip->id] = round($rucna, 2);
                }
            }
        }

        if (empty($greske)) {
            // Promene (staro → novo) se upisuju u dnevnik u istoj transakciji sa cenama
            $promene = Cenovnik::sacuvaj($nacin, (float)$faktor, $budzetske, $rucne,
                $dnevnik->zapis($admin, 'cene', fn($opis) => 'Cene obroka – ' . $opis . '.'));
            if ($promene === '') {
                $dnevnik->upisi($admin, 'cene', 'Cene obroka sačuvane bez promena.');
            }
            Poruka::postavi('success', 'Cene su sačuvane i važe od sada. Već kupljeni obroci zadržavaju staru cenu.');
            header('Location: ' . $nazad);
            exit;
        }
        $dnevnik->odbijeno($admin, 'cene', 'Odbijena izmena cena: ' . implode(' ', $greske));
    }

    else {
        $dnevnik->odbijeno($admin, 'jelovnik', 'Odbijen zahtev na strani Jelovnik i cene: nepoznata akcija.');
        header('Location: ' . $nazad);
        exit;
    }
}

// =====================================================================
// Podaci za prikaz
// =====================================================================

// Poruka iz prethodnog zahteva (posle preusmeravanja) – prikazuje se samo jednom
$poruka = Poruka::uzmi();

// Dugmad za menze: link zadržava izabrani dan
foreach ($menze as $i => $menza) {
    $menze[$i]['izabrana'] = (int)$menza['id'] === $izabranaMenzaId;
    $menze[$i]['url'] = adminJelovnikUrl((int)$menza['id'], $izabraniDan);
}

// Dani u nedelji sa statusom jelovnika
$ponedeljak = Kalendar::ponedeljak($izabraniDan);
$statusi = $jelovnikRepo->statusNedelje($izabranaMenzaId, $ponedeljak);
$dani = Kalendar::daniNedelje($izabraniDan);
foreach ($dani as $i => $dan) {
    $dani[$i]['status'] = $statusi[$dan['datum']];
    $dani[$i]['url'] = adminJelovnikUrl($izabranaMenzaId, $dan['datum']);
}
$statusDana = $statusi[$izabraniDan];

$nedeljaOpis = Format::nedelja($ponedeljak);
$prethodnaNedeljaUrl = adminJelovnikUrl($izabranaMenzaId, Kalendar::pomeri($izabraniDan, -7));
$sledecaNedeljaUrl = adminJelovnikUrl($izabranaMenzaId, Kalendar::pomeri($izabraniDan, 7));

// Forma: posle greške ostaju poslate vrednosti, inače jela iz baze
if ($forma === null) {
    $forma = formaIzBaze($tipoviObroka, $jelovnikRepo->zaDanSvi($izabranaMenzaId, $izabraniDan));
}

// Cene: posle greške u ceni ostaju poslate vrednosti
$posleGreskeUCeni = ($_POST['akcija'] ?? '') === 'cene';
$nacinUFormi = $cenovnik->nacin();
$faktorUFormi = (string)round($cenovnik->faktor(), 1);   // polje type="number" traži tačku: "2.5"
if ($posleGreskeUCeni) {
    $poslatNacin = (string)($_POST['nacin_samofinansiranja'] ?? '');
    $nacinUFormi = isset($NACINI[$poslatNacin]) ? $poslatNacin : $nacinUFormi;
    // Polja neizabranog načina JavaScript isključuje (ne šalju se) – tada ostaje vrednost iz baze
    $faktorUFormi = isset($_POST['faktor']) ? (string)$_POST['faktor'] : $faktorUFormi;
}
$ceneUFormi = [];
$izracunate = [];
$rucneUFormi = [];
$rucneUnete = [];
foreach ($tipoviObroka as $tip) {
    $tipId = (int)$tip->id;
    $izracunate[$tipId] = $cenovnik->izracunataCena($tipId);
    $rucna = $cenovnik->rucnaCena($tipId);
    $rucneUnete[$tipId] = $rucna !== null;
    $ceneUFormi[$tipId] = $posleGreskeUCeni ? (string)($_POST['cena'][$tipId] ?? '') : cenaZaPolje($cenovnik->budzetskaCena($tipId));
    // Dok ručna cena nije uneta, polje se popunjava trenutnom izračunatom cenom
    $rucneUFormi[$tipId] = ($posleGreskeUCeni && isset($_POST['cena_samofinansiranje'][$tipId]))
        ? (string)$_POST['cena_samofinansiranje'][$tipId]
        : cenaZaPolje($rucna ?? $izracunate[$tipId]);
}

$csrfToken = $adminAuth->generateCsrfToken();

require __DIR__ . '/views/admin_jelovnik.view.php';
