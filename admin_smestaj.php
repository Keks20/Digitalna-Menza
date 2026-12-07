<?php
/**
 * LOGIKA: admin – smeštaj: ko je platio stanarinu za mesec, pravljenje mesečnih zaduženja,
 * sobe i ugovori (dodela sobe, premeštaj u drugu sobu i raskid ugovora).
 * Izgled je u views/admin_smestaj.view.php. Samo za ulogu admin.
 *
 * Adresa: admin_smestaj.php                                           – zaduženja, tekući mesec, svi
 *         admin_smestaj.php?mesec=2026-10-01&status=kasni&dom=Dom+1&q=Marko
 *         admin_smestaj.php?deo=sobe                                  – sobe i ugovori
 *         admin_smestaj.php?deo=sobe&trazi=Marko&student=12           – pretraga studenata bez ugovora i izabran student
 *         admin_smestaj.php?deo=sobe&premesti=5                       – premeštaj studenta iz aktivnog ugovora 5 u drugu sobu
 *
 * Forma za nova zaduženja šalje POST: akcija=napravi_zaduzenja, mesec, csrf_token
 * (može samo za tekući i sledeći mesec; ugovori koji već imaju zaduženje se preskaču).
 *
 * Dodela sobe – POST: akcija=dodeli, student_id, soba_id, skolska_godina ("2026/27"), mesecna_cena, vazi_od, vazi_do
 * ('Y-m-d'), csrf_token. Server proverava: student postoji, na budžetu je i ne živi u Kragujevcu (Student::imaPravoNaDom),
 * nema drugi aktivan ugovor, soba postoji i ima slobodan krevet, važi od ≤ važi do, važi do nije u prošlosti,
 * cena > 0 (najviše NAJVISA_STANARINA), školska godina "GGGG/GG" (uzastopne).
 * Kategorija, popunjenost i postojeći ugovor se ponovo proveravaju u transakciji sa zaključanim studentom i sobom
 * (SmestajRepository::dodeliSobu). Zaduženje za mesec se pravi dugmetom „Napravi zaduženja“ kao i do sad.
 *
 * Premeštaj u drugu sobu – POST: akcija=premesti, ugovor_id, soba_id, csrf_token. Ugovor ostaje isti (godina, cena,
 * datumi, zaduženja), menja se samo soba. Server proverava: ugovor je aktivan, soba postoji, nije ista i ima slobodan krevet
 * (ponovo u transakciji – SmestajRepository::premestiUSobu).
 *
 * Raskid ugovora – POST: akcija=raskini, ugovor_id, csrf_token (potvrda pre slanja preko data-potvrda).
 * aktivan = 0, važi do = danas; neplaćena zaduženja za tekući i ranije mesece ostaju (student ih duguje),
 * neplaćena za buduće mesece se brišu (SmestajRepository::raskiniUgovor).
 * Dodela, premeštaj, raskid i pravljenje zaduženja se upisuju u dnevnik akcija ('smestaj', 'zaduzenja') – uspešni u istoj
 * transakciji sa promenom, a odbijeni (istekao CSRF token, greške forme, puna soba, student bez prava, nepostojeći ugovor...)
 * sa ishodom 'odbijeno' i razlogom.
 *
 * Prikaz dobija:
 *   $admin            Admin
 *   $deo              string      'zaduzenja' | 'sobe' – koji deo stranice se prikazuje
 *   $DELOVI           array       ['zaduzenja' => 'Zaduženja', 'sobe' => 'Sobe i ugovori']
 *   $mesec            string      'Y-m-01'
 *   $nazivMeseca      string      npr. 'Novembar 2026'
 *   $prethodniMesec   string      'Y-m-01' (za strelicu levo)
 *   $sledeciMesec     string      'Y-m-01' (za strelicu desno)
 *   $FILTERI          array       ['' => 'Sve', 'neplaceno' => 'Neplaćeno', 'kasni' => 'Kasni', 'placeno' => 'Plaćeno']
 *   $filterStatus     string
 *   $dom              string      '' = svi domovi
 *   $pretraga         string      ime, indeks ili broj kartice
 *   $domovi           string[]    ['Dom 1', 'Dom 2', ...]
 *   $zaduzenja        array       [['id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice', 'dom', 'paviljon', 'soba',
 *                                   'iznos', 'rok_placanja', 'placeno', 'datum_placanja', 'kasni' => bool], ...] neplaćena prva
 *   $zbir             array       ['broj', 'placeno_broj', 'kasni_broj', 'ukupno', 'naplaceno'] za ceo mesec (bez filtera)
 *   $mozeNapraviti    bool        da li se za ovaj mesec prikazuje dugme "Napravi zaduženja"
 *   $poruka           array|null  ['tip' => 'success'|'danger', 'tekst' => '...']
 *   $csrfToken        string
 *   adminSmestajUrl([...])        funkcija – link sa trenutnim filterom i izmenama, npr. adminSmestajUrl(['status' => 'kasni'])
 * Samo za deo 'sobe':
 *   $sobePoDomu       array       ['Dom 1' => ['A' => [['id', 'dom', 'paviljon', 'broj', 'broj_kreveta', 'zauzeto'], ...], 'B' => [...]], ...]
 *                                 u svakom paviljonu prvo sobe sa slobodnim krevetom, pa popunjene (obe grupe po broju sobe);
 *                                 paviljoni se prikazuju kao kolone tabele, jedan pored drugog
 *   $paviljonZbir     array       ['Dom 1' => ['A' => ['slobodno' => 7, 'ukupno' => 20], ...], ...] – slobodni kreveti u zaglavlju kolone
 *   $kreveta          array       ['ukupno' => 40, 'zauzeto' => 20, 'procenat' => 50] (kartice zbira, traka popunjenosti)
 *   $brojBezUgovora   int         koliko studenata sa pravom na dom (budžet, van Kragujevca) nema aktivan ugovor
 *   $izborSobe        bool        true = izabran je student za dodelu ili ugovor za premeštaj i ima slobodnih soba: slobodne sobe
 *                                 su dugmad koja biraju sobu u formi (js/admin_smestaj.js); bez JavaScript-a soba se bira iz liste
 *   $slobodneSobe     array       sobe sa bar jednim slobodnim krevetom (za izbor u formi), isti oblik kao u $sobePoDomu;
 *                                 kod premeštaja bez sobe u kojoj student sada živi
 *   $ugovori          array       aktivni ugovori: [['id', 'student_id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice',
 *                                 'soba_id', 'dom', 'paviljon', 'soba', 'skolska_godina', 'mesecna_cena', 'vazi_od', 'vazi_do'], ...]
 *   $premestanje      array|null  aktivan ugovor iz $ugovori kome se menja soba (?premesti=id) ili null = panel za dodelu
 *   $formaPremestanja array       ['soba_id' => 0] – izabrana nova soba
 *   $greskePremestanja string[]   greške u formi za premeštaj
 *   $trazi            string      tekst pretrage studenata bez ugovora
 *   $bezUgovora       array       najviše 10 studenata bez aktivnog ugovora koji smeju da dobiju sobu (budžet, van Kragujevca):
 *                                 [['id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice'], ...]
 *   $izabraniStudent  array|null  ['id', 'ime', 'prezime', 'broj_indeksa', 'broj_kartice', 'finansiranje', 'prebivaliste',
 *                                 'ima_ugovor' => bool, 'ima_pravo' => bool] – kome se dodeljuje soba
 *   $bezPrava         string      poruka kad izabrani student nema pravo na sobu ('' = ima pravo ili nije izabran)
 *   $formaDodele      array       ['soba_id', 'skolska_godina', 'mesecna_cena', 'vazi_od', 'vazi_do'] – vrednosti polja
 *   $greskeDodele     string[]    greške u formi za dodelu (forma ostaje popunjena)
 *   adminSobeUrl([...])           funkcija – link na deo „Sobe i ugovori“ sa pretragom i izabranim studentom
 */
$dozvoljeneUloge = ['admin'];
require_once __DIR__ . '/includes/provera_admina.php';
require_once __DIR__ . '/src/SmestajRepository.php';
require_once __DIR__ . '/src/Poruka.php';
require_once __DIR__ . '/src/Format.php';
require_once __DIR__ . '/src/AdminDnevnikRepository.php';

const NAJVISA_STANARINA = 100000;
const BROJ_U_PRETRAZI = 10;

$DELOVI = [
    'zaduzenja' => 'Zaduženja',
    'sobe' => 'Sobe i ugovori',
];
$deo = (string)($_GET['deo'] ?? 'zaduzenja');
if (!isset($DELOVI[$deo])) {
    $deo = 'zaduzenja';
}

$FILTERI = [
    '' => 'Sve',
    'neplaceno' => 'Neplaćeno',
    'kasni' => 'Kasni',
    'placeno' => 'Plaćeno',
];

$smestajRepo = new SmestajRepository();
$domovi = $smestajRepo->domovi();
$tekuci = date('Y-m-01');
$sledeci = date('Y-m-01', strtotime('first day of next month'));

// ---------- Filter iz adrese ----------
$mesec = (string)($_POST['mesec'] ?? $_GET['mesec'] ?? $tekuci);
$datumMeseca = DateTime::createFromFormat('!Y-m-d', $mesec);
if ($datumMeseca === false || $datumMeseca->format('Y-m-d') !== $mesec || $datumMeseca->format('d') !== '01') {
    $mesec = $tekuci;
}

$filterStatus = (string)($_GET['status'] ?? '');
if (!isset($FILTERI[$filterStatus])) {
    $filterStatus = '';
}
$dom = (string)($_GET['dom'] ?? '');
if (!in_array($dom, $domovi, true)) {
    $dom = '';
}
$pretraga = trim((string)($_GET['q'] ?? ''));

/** Link na stranicu sa trenutnim filterom; prazne vrednosti i tekući mesec se izostavljaju */
function adminSmestajUrl(array $izmene = []): string
{
    global $mesec, $filterStatus, $dom, $pretraga, $tekuci;
    $parametri = array_merge(['mesec' => $mesec, 'status' => $filterStatus, 'dom' => $dom, 'q' => $pretraga], $izmene);
    $parametri = array_filter($parametri, fn($v) => $v !== '' && $v !== null);
    if (($parametri['mesec'] ?? '') === $tekuci) {
        unset($parametri['mesec']);
    }
    return 'admin_smestaj.php' . ($parametri ? '?' . http_build_query($parametri) : '');
}

// ---------- Sobe i ugovori: pretraga, izabran student i ugovor za premeštaj iz adrese ----------
$trazi = mb_substr(trim((string)($_GET['trazi'] ?? '')), 0, 100);
$izabraniStudentId = (int)($_POST['student_id'] ?? $_GET['student'] ?? 0);
$premestiUgovorId = ($_POST['akcija'] ?? '') === 'premesti'
    ? (int)($_POST['ugovor_id'] ?? 0)
    : (int)($_GET['premesti'] ?? 0);
$formaPremestanja = ['soba_id' => 0];
$greskePremestanja = [];

/** Link na deo „Sobe i ugovori“; prazne vrednosti se izostavljaju */
function adminSobeUrl(array $izmene = []): string
{
    global $trazi, $izabraniStudentId;
    $parametri = array_merge(['deo' => 'sobe', 'trazi' => $trazi, 'student' => $izabraniStudentId ?: ''], $izmene);
    $parametri = array_filter($parametri, fn($v) => $v !== '' && $v !== null && $v !== 0);
    return 'admin_smestaj.php?' . http_build_query($parametri);
}

/** Ispravan datum 'Y-m-d' ili null */
function datumIzForme(string $vrednost): ?string
{
    $datum = DateTime::createFromFormat('!Y-m-d', $vrednost);
    return ($datum !== false && $datum->format('Y-m-d') === $vrednost) ? $vrednost : null;
}

// Školska godina počinje 1. septembra: u novembru 2026. to je "2026/27", u martu 2027. takođe "2026/27"
$pocetnaGodina = (int)date('n') >= 9 ? (int)date('Y') : (int)date('Y') - 1;
$poslednjaCena = $smestajRepo->poslednjaMesecnaCena();
$formaDodele = [
    'soba_id' => 0,
    'skolska_godina' => $pocetnaGodina . '/' . substr((string)($pocetnaGodina + 1), -2),
    'mesecna_cena' => $poslednjaCena !== null ? (string)(float)$poslednjaCena : '',
    'vazi_od' => date('Y-m-d'),
    'vazi_do' => ($pocetnaGodina + 1) . '-06-30',
];
$greskeDodele = [];

// ---------- Dodela sobe ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'dodeli') {
    $deo = 'sobe';
    $formaDodele = [
        'soba_id' => (int)($_POST['soba_id'] ?? 0),
        'skolska_godina' => trim((string)($_POST['skolska_godina'] ?? '')),
        'mesecna_cena' => trim((string)($_POST['mesecna_cena'] ?? '')),
        'vazi_od' => trim((string)($_POST['vazi_od'] ?? '')),
        'vazi_do' => trim((string)($_POST['vazi_do'] ?? '')),
    ];
    $studentDodele = $smestajRepo->studentZaDodelu($izabraniStudentId);
    $cena = str_replace(',', '.', $formaDodele['mesecna_cena']);
    $vaziOd = datumIzForme($formaDodele['vazi_od']);
    $vaziDo = datumIzForme($formaDodele['vazi_do']);
    $sobeIds = array_map('intval', array_column($smestajRepo->sobe(), 'id'));

    $tokenIspravan = $adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '');
    if (!$tokenIspravan) {
        $greskeDodele[] = 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.';
        $dnevnik->odbijenToken($admin, 'smestaj', 'dodeli');
    } else {
        if ($studentDodele === null) {
            $greskeDodele[] = 'Izaberi studenta iz pretrage.';
        } elseif (!$studentDodele['ima_pravo']) {
            $greskeDodele[] = SmestajRepository::porukaBezPrava($studentDodele['ime'] . ' ' . $studentDodele['prezime'],
                $studentDodele['finansiranje'], $studentDodele['prebivaliste']);
        } elseif ($studentDodele['ima_ugovor']) {
            $greskeDodele[] = $studentDodele['ime'] . ' ' . $studentDodele['prezime'] . ' već ima aktivan ugovor – prvo ga raskini.';
        }
        if (!in_array($formaDodele['soba_id'], $sobeIds, true)) {
            $greskeDodele[] = 'Izaberi sobu sa spiska.';
        }
        if (!preg_match('/^(\d{4})\/(\d{2})$/', $formaDodele['skolska_godina'], $godine)
            || ((int)$godine[1] + 1) % 100 !== (int)$godine[2]) {
            $greskeDodele[] = 'Školska godina se upisuje kao npr. ' . $pocetnaGodina . '/' . substr((string)($pocetnaGodina + 1), -2) . '.';
        }
        if (!is_numeric($cena) || (float)$cena <= 0 || (float)$cena > NAJVISA_STANARINA) {
            $greskeDodele[] = 'Mesečna cena mora biti broj veći od 0 (najviše ' . Format::novac(NAJVISA_STANARINA) . ').';
        }
        if ($vaziOd === null || $vaziDo === null) {
            $greskeDodele[] = 'Upiši ispravne datume „važi od“ i „važi do“.';
        } elseif ($vaziOd > $vaziDo) {
            $greskeDodele[] = 'Datum „važi od“ ne sme biti posle datuma „važi do“.';
        } elseif ($vaziDo < date('Y-m-d')) {
            $greskeDodele[] = 'Ugovor koji je već istekao ne može da se doda (važi do je u prošlosti).';
        }
    }

    if (empty($greskeDodele)) {
        try {
            $rezultat = $smestajRepo->dodeliSobu([
                'student_id' => $izabraniStudentId,
                'soba_id' => $formaDodele['soba_id'],
                'skolska_godina' => $formaDodele['skolska_godina'],
                'mesecna_cena' => round((float)$cena, 2),
                'vazi_od' => $vaziOd,
                'vazi_do' => $vaziDo,
            ], $dnevnik->zapis($admin, 'smestaj', fn($r) => 'Dodeljena soba ' . $r['soba'] . ': '
                . $r['student'] . ', ' . $formaDodele['skolska_godina'] . ', ' . Format::novac(round((float)$cena, 2))
                . ' mesečno, ' . Format::datum($vaziOd) . '–' . Format::datum($vaziDo) . '.'));
            Poruka::postavi('success', 'Soba ' . $rezultat['soba'] . ' je dodeljena: ' . $rezultat['student'] . '. Zaduženje za stanarinu se pravi'
                . ' dugmetom „Napravi zaduženja“ na delu Zaduženja.');
            header('Location: admin_smestaj.php?deo=sobe');
            exit;
        } catch (mysqli_sql_exception $e) {
            // Greška baze je i RuntimeException, pa se hvata prva – njen tekst nije za prikaz
            $greskeDodele[] = 'Dodela trenutno nije uspela. Pokušaj ponovo.';
        } catch (RuntimeException $e) {
            // Poruke iz dodeliSobu(): student nema pravo na dom, već ima ugovor, soba je u međuvremenu popunjena
            $greskeDodele[] = $e->getMessage();
        }
    }

    // Svaka odbijena dodela (osim isteklog tokena, upisanog gore) ide u dnevnik sa razlozima
    if (!empty($greskeDodele) && $tokenIspravan) {
        $dnevnik->odbijeno($admin, 'smestaj', 'Odbijena dodela sobe'
            . ($studentDodele ? ' (' . $studentDodele['ime'] . ' ' . $studentDodele['prezime'] . ')' : '') . ': ' . implode(' ', $greskeDodele));
    }
}

// ---------- Premeštaj u drugu sobu (isti ugovor) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'premesti') {
    $deo = 'sobe';
    $formaPremestanja['soba_id'] = (int)($_POST['soba_id'] ?? 0);
    $sobeIds = array_map('intval', array_column($smestajRepo->sobe(), 'id'));

    $tokenIspravan = $adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '');
    if (!$tokenIspravan) {
        $greskePremestanja[] = 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.';
        $dnevnik->odbijenToken($admin, 'smestaj', 'premesti');
    } elseif (!in_array($formaPremestanja['soba_id'], $sobeIds, true)) {
        $greskePremestanja[] = 'Izaberi novu sobu sa spiska.';
    } else {
        try {
            $rezultat = $smestajRepo->premestiUSobu($premestiUgovorId, $formaPremestanja['soba_id'],
                $dnevnik->zapis($admin, 'smestaj', fn($r) => 'Promenjena soba: ' . $r['student'] . ', '
                    . $r['stara'] . ' → ' . $r['nova'] . ' (isti ugovor).'));
            Poruka::postavi('success', 'Soba je promenjena: ' . $rezultat['student'] . ', ' . $rezultat['stara'] . ' → '
                . $rezultat['nova'] . '. Ugovor, cena i zaduženja ostaju isti.');
            header('Location: admin_smestaj.php?deo=sobe');
            exit;
        } catch (mysqli_sql_exception $e) {
            // Greška baze je i RuntimeException, pa se hvata prva – njen tekst nije za prikaz
            $greskePremestanja[] = 'Promena sobe trenutno nije uspela. Pokušaj ponovo.';
        } catch (RuntimeException $e) {
            // Poruke iz premestiUSobu(): ugovor raskinut, ista soba, nova soba je u međuvremenu popunjena
            $greskePremestanja[] = $e->getMessage();
        }
    }

    if (!empty($greskePremestanja) && $tokenIspravan) {
        $dnevnik->odbijeno($admin, 'smestaj', 'Odbijena promena sobe (ugovor #' . $premestiUgovorId . '): ' . implode(' ', $greskePremestanja));
    }
}

// ---------- Raskid ugovora ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'raskini') {
    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $dnevnik->odbijenToken($admin, 'smestaj', 'raskini');
        Poruka::postavi('danger', 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.');
    } else {
        $ugovorZaRaskid = (int)($_POST['ugovor_id'] ?? 0);
        $opisObrisanih = fn($r) => $r['obrisano'] > 0
            ? '; obrisano ' . $r['obrisano'] . ' ' . Format::mnozina($r['obrisano'], 'neplaćeno zaduženje', 'neplaćena zaduženja', 'neplaćenih zaduženja') . ' za buduće mesece'
            : '';
        try {
            $rezultat = $smestajRepo->raskiniUgovor($ugovorZaRaskid, $dnevnik->zapis($admin, 'smestaj',
                fn($r) => 'Raskinut ugovor: ' . $r['student'] . ', ' . $r['soba'] . ', važi do ' . Format::datum(date('Y-m-d')) . $opisObrisanih($r) . '.'));
            $obrisano = $opisObrisanih($rezultat);
            Poruka::postavi('success', 'Ugovor za ' . $rezultat['student'] . ' (' . $rezultat['soba'] . ') je raskinut i važi do danas'
                . $obrisano . '. Neplaćena stanarina za ovaj i ranije mesece ostaje dug.');
        } catch (mysqli_sql_exception $e) {
            $dnevnik->odbijeno($admin, 'smestaj', 'Odbijen raskid ugovora #' . $ugovorZaRaskid . ': greška baze.');
            Poruka::postavi('danger', 'Raskid trenutno nije uspeo. Pokušaj ponovo.');
        } catch (RuntimeException $e) {
            $dnevnik->odbijeno($admin, 'smestaj', 'Odbijen raskid ugovora #' . $ugovorZaRaskid . ': ' . $e->getMessage());
            Poruka::postavi('danger', $e->getMessage());
        }
    }
    header('Location: admin_smestaj.php?deo=sobe');
    exit;
}

// ---------- Nova zaduženja ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['akcija'] ?? '') === 'napravi_zaduzenja') {
    if (!$adminAuth->validateCsrfToken($_POST['csrf_token'] ?? '')) {
        $dnevnik->odbijenToken($admin, 'zaduzenja', 'napravi_zaduzenja');
        Poruka::postavi('danger', 'Sesija je istekla. Osveži stranicu i pokušaj ponovo.');
    } elseif ($mesec !== $tekuci && $mesec !== $sledeci) {
        $dnevnik->odbijeno($admin, 'zaduzenja', 'Odbijeno pravljenje zaduženja za ' . Format::mesecGodina($mesec)
            . ': dozvoljeni su samo tekući i sledeći mesec.');
        Poruka::postavi('danger', 'Zaduženja mogu da se naprave samo za tekući i sledeći mesec.');
    } else {
        // Nova zaduženja i zapis u dnevniku u jednoj transakciji (bez novih zaduženja zapis je „nijedno novo“)
        $broj = $dnevnik->uTransakciji($admin, 'zaduzenja', fn() => $smestajRepo->napraviZaduzenja($mesec),
            fn($n) => $n > 0
                ? 'Napravljeno ' . $n . ' ' . Format::mnozina($n, 'zaduženje', 'zaduženja', 'zaduženja') . ' stanarine za ' . Format::mesecGodina($mesec) . '.'
                : 'Pravljenje zaduženja za ' . Format::mesecGodina($mesec) . ': nijedno novo (svi aktivni ugovori ga već imaju).');
        Poruka::postavi('success', $broj > 0
            ? 'Napravljeno je ' . $broj . ' ' . Format::mnozina($broj, 'zaduženje', 'zaduženja', 'zaduženja') . ' za ' . Format::mesecGodina($mesec) . '.'
            : 'Svi aktivni ugovori već imaju zaduženje za ' . Format::mesecGodina($mesec) . '.');
    }
    header('Location: ' . adminSmestajUrl());
    exit;
}

// ---------- Prikaz ----------
$nazivMeseca = ucfirst(Format::mesecGodina($mesec));
$prethodniMesec = date('Y-m-01', strtotime($mesec . ' -1 month'));
$sledeciMesec = date('Y-m-01', strtotime($mesec . ' +1 month'));
$mozeNapraviti = $mesec === $tekuci || $mesec === $sledeci;

$zaduzenja = $smestajRepo->zaduzenjaZaMesec($mesec, ['status' => $filterStatus, 'dom' => $dom, 'pretraga' => $pretraga]);
$danas = date('Y-m-d');
foreach ($zaduzenja as &$z) {
    $z['placeno'] = (bool)$z['placeno'];
    $z['kasni'] = !$z['placeno'] && $z['rok_placanja'] < $danas;
}
unset($z);

$zbir = $smestajRepo->zbirZaMesec($mesec);

// ---------- Sobe i ugovori ----------
if ($deo === 'sobe') {
    $ugovori = $smestajRepo->aktivniUgovori();

    // Ugovor kome se menja soba – samo iz spiska aktivnih (raskinut ili nepostojeći ugovor = obična dodela)
    $premestanje = null;
    foreach ($ugovori as $u) {
        if ((int)$u['id'] === $premestiUgovorId) {
            $premestanje = $u;
        }
    }
    $trenutnaSobaId = $premestanje !== null ? (int)$premestanje['soba_id'] : 0;

    $sobePoDomu = [];
    $paviljonZbir = [];
    $slobodneSobe = [];
    $kreveta = ['ukupno' => 0, 'zauzeto' => 0];
    foreach ($smestajRepo->sobe() as $soba) {
        $sobePoDomu[$soba['dom']][$soba['paviljon']][] = $soba;
        $zauzeto = min($soba['zauzeto'], $soba['broj_kreveta']);
        $kreveta['ukupno'] += $soba['broj_kreveta'];
        $kreveta['zauzeto'] += $zauzeto;
        $paviljonZbir[$soba['dom']][$soba['paviljon']] ??= ['slobodno' => 0, 'ukupno' => 0];
        $paviljonZbir[$soba['dom']][$soba['paviljon']]['ukupno'] += $soba['broj_kreveta'];
        $paviljonZbir[$soba['dom']][$soba['paviljon']]['slobodno'] += $soba['broj_kreveta'] - $zauzeto;
        if ($soba['zauzeto'] < $soba['broj_kreveta'] && (int)$soba['id'] !== $trenutnaSobaId) {
            $slobodneSobe[] = $soba;
        }
    }
    $kreveta['procenat'] = $kreveta['ukupno'] > 0 ? (int)round($kreveta['zauzeto'] / $kreveta['ukupno'] * 100) : 0;

    // U svakom paviljonu prvo sobe sa slobodnim krevetom, pa popunjene; unutar grupe redosled iz baze (po broju sobe)
    foreach ($sobePoDomu as &$paviljoni) {
        foreach ($paviljoni as &$sobeUPaviljonu) {
            $slobodne = array_filter($sobeUPaviljonu, fn($s) => $s['zauzeto'] < $s['broj_kreveta']);
            $pune = array_filter($sobeUPaviljonu, fn($s) => $s['zauzeto'] >= $s['broj_kreveta']);
            $sobeUPaviljonu = array_merge($slobodne, $pune);
        }
        unset($sobeUPaviljonu);
    }
    unset($paviljoni);

    $bezUgovora = $smestajRepo->studentiBezUgovora($trazi, BROJ_U_PRETRAZI);
    $brojBezUgovora = $smestajRepo->brojBezUgovora();
    $izabraniStudent = $izabraniStudentId > 0 ? $smestajRepo->studentZaDodelu($izabraniStudentId) : null;
    $bezPrava = $izabraniStudent !== null && !$izabraniStudent['ima_pravo']
        ? SmestajRepository::porukaBezPrava($izabraniStudent['ime'] . ' ' . $izabraniStudent['prezime'],
            $izabraniStudent['finansiranje'], $izabraniStudent['prebivaliste'])
        : '';
    $izborSobe = !empty($slobodneSobe) && ($premestanje !== null
        || ($izabraniStudent !== null && $izabraniStudent['ima_pravo'] && !$izabraniStudent['ima_ugovor']));
}

$poruka = Poruka::uzmi();
$csrfToken = $adminAuth->generateCsrfToken();

require __DIR__ . '/views/admin_smestaj.view.php';
