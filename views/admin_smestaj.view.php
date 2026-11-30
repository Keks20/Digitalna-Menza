<?php
/**
 * PRIKAZ: admin – smeštaj: ko je platio stanarinu za mesec, pravljenje mesečnih zaduženja,
 * sobe sa popunjenošću, aktivni ugovori, dodela sobe i raskid ugovora (deo „Sobe i ugovori“).
 *
 * U Figmi nema ovog ekrana – prati izgled "Uplate i obaveštenja" (filteri, pretraga, redovi tabele).
 * Spisak promenljivih je na vrhu admin_smestaj.php.
 * Samo prikaz, bez upita u bazu; tekst iz baze se ispisuje kroz htmlspecialchars().
 */
$naslovStrane = 'Smeštaj';
$aktivnaStrana = 'admin_smestaj.php';
// .btn-choice je iz jelovnik.css; filteri i pretraga (.btn-choice-sm, .payments-search) iz admin_uplate.css
$stilovi = ['css/jelovnik.css', 'css/admin_uplate.css', 'css/admin_studenti.css', 'css/admin_smestaj.css'];   // .choice-count-gray iz admin_studenti.css
$skripte = ['js/admin_smestaj.js'];   // klik na slobodnu sobu je bira u formi za dodelu
require __DIR__ . '/delovi/zaglavlje.php';
require __DIR__ . '/delovi/admin_meni.php';

$procenatNaplate = $zbir['ukupno'] > 0 ? round($zbir['naplaceno'] / $zbir['ukupno'] * 100) : 0;

/** Skrivena polja da GET forme (dom, pretraga) zadrže ostatak filtera */
function skriveniFilter(array $polja): string
{
    $html = '';
    foreach ($polja as $ime => $vrednost) {
        if ($vrednost !== '') {
            $html .= '<input type="hidden" name="' . $ime . '" value="' . htmlspecialchars($vrednost) . '" />';
        }
    }
    return $html;
}
?>
  <main class="app-main app-main-wide">

    <header class="page-header d-flex justify-content-between align-items-start gap-3">
      <div>
        <h1 class="page-title">Smeštaj</h1>
        <p class="page-date">Stanarine po mesecima, sobe i ugovori</p>
      </div>
      <?php require __DIR__ . '/delovi/korisnik.php'; ?>
    </header>

    <?php if ($poruka): ?>
      <div class="alert app-alert alert-<?php echo $poruka['tip'] === 'success' ? 'success' : 'danger'; ?> mb-3 mb-lg-4" role="alert"><?php echo htmlspecialchars($poruka['tekst']); ?></div>
    <?php endif; ?>

    <!-- Deo stranice: zaduženja ili sobe i ugovori -->
    <nav class="d-flex flex-wrap gap-2 mb-3 mb-lg-4" aria-label="Deo stranice">
      <?php foreach ($DELOVI as $vrednost => $naziv): ?>
        <a href="<?php echo htmlspecialchars($vrednost === 'sobe' ? 'admin_smestaj.php?deo=sobe' : adminSmestajUrl()); ?>"
           class="btn-choice btn-choice-sm<?php echo $deo === $vrednost ? ' active' : ''; ?>"<?php echo $deo === $vrednost ? ' aria-current="page"' : ''; ?>><?php echo $naziv; ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($deo === 'zaduzenja'): ?>
    <!-- Mesec i dugme za nova zaduženja -->
    <div class="month-bar d-flex flex-wrap align-items-center gap-3 mb-3 mb-lg-4">
      <div class="month-switch d-flex align-items-center">
        <a href="<?php echo htmlspecialchars(adminSmestajUrl(['mesec' => $prethodniMesec])); ?>" class="week-arrow" aria-label="Prethodni mesec" title="Prethodni mesec"><?php echo ikonica('levo'); ?></a>
        <span class="month-name"><?php echo htmlspecialchars($nazivMeseca); ?></span>
        <a href="<?php echo htmlspecialchars(adminSmestajUrl(['mesec' => $sledeciMesec])); ?>" class="week-arrow" aria-label="Sledeći mesec" title="Sledeći mesec"><?php echo ikonica('desno'); ?></a>
      </div>
      <?php if ($mozeNapraviti): ?>
        <form method="post" action="admin_smestaj.php" class="ms-lg-auto"
              data-potvrda="<?php echo htmlspecialchars('Napraviti zaduženja za ' . $nazivMeseca . ' svim aktivnim ugovorima? Ugovori koji već imaju zaduženje se preskaču.'); ?>">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
          <input type="hidden" name="akcija" value="napravi_zaduzenja" />
          <input type="hidden" name="mesec" value="<?php echo htmlspecialchars($mesec); ?>" />
          <button type="submit" class="btn btn-primary btn-app"><?php echo ikonica('plus'); ?> Napravi zaduženja za <?php echo htmlspecialchars(lcfirst($nazivMeseca)); ?></button>
        </form>
      <?php endif; ?>
    </div>

    <!-- Zbir za mesec -->
    <div class="row g-3 g-lg-4 mb-3 mb-lg-4">
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-blue"><?php echo ikonica('zgrada'); ?></span>
          <p class="stat-num"><?php echo (int)$zbir['broj']; ?></p>
          <p class="stat-text">Zaduženja za mesec</p>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-green"><?php echo ikonica('kvacica'); ?></span>
          <p class="stat-num"><?php echo (int)$zbir['placeno_broj']; ?> <span>/ <?php echo (int)$zbir['broj']; ?></span></p>
          <p class="stat-text">Plaćeno</p>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-orange"><?php echo ikonica('upozorenje'); ?></span>
          <p class="stat-num<?php echo $zbir['kasni_broj'] > 0 ? ' amount-red' : ''; ?>"><?php echo (int)$zbir['kasni_broj']; ?></p>
          <p class="stat-text">Kasni sa plaćanjem</p>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-green"><?php echo ikonica('novac'); ?></span>
          <p class="stat-num stat-money"><?php echo Format::novac($zbir['naplaceno']); ?></p>
          <p class="stat-text">Naplaćeno od <?php echo Format::novac($zbir['ukupno']); ?> (<?php echo $procenatNaplate; ?>%)</p>
        </section>
      </div>
    </div>

    <!-- Tabela -->
    <section class="panel">
      <div class="payments-tools d-flex flex-wrap align-items-center gap-2 mb-3">
        <nav class="d-flex flex-wrap gap-2" aria-label="Filter po statusu">
          <?php foreach ($FILTERI as $vrednost => $naziv): ?>
            <?php $aktivan = $filterStatus === $vrednost; ?>
            <a href="<?php echo htmlspecialchars(adminSmestajUrl(['status' => $vrednost])); ?>"
               class="btn-choice btn-choice-sm<?php echo $aktivan ? ' active' : ''; ?>"<?php echo $aktivan ? ' aria-current="page"' : ''; ?>>
              <?php echo $naziv; ?>
              <?php if ($vrednost === 'kasni' && $zbir['kasni_broj'] > 0): ?>
                <span class="choice-count"><?php echo (int)$zbir['kasni_broj']; ?></span>
              <?php endif; ?>
            </a>
          <?php endforeach; ?>
        </nav>

        <div class="d-flex flex-wrap gap-2 ms-lg-auto">
          <?php if (count($domovi) > 1): ?>
            <form method="get" action="admin_smestaj.php">
              <?php echo skriveniFilter(['mesec' => $mesec, 'status' => $filterStatus, 'q' => $pretraga]); ?>
              <label class="visually-hidden" for="filterDom">Dom</label>
              <select class="form-select app-input dorm-select" id="filterDom" name="dom" data-salje-formu>
                <option value="">Svi domovi</option>
                <?php foreach ($domovi as $d): ?>
                  <option value="<?php echo htmlspecialchars($d); ?>" <?php echo $dom === $d ? 'selected' : ''; ?>><?php echo htmlspecialchars($d); ?></option>
                <?php endforeach; ?>
              </select>
              <noscript><button type="submit" class="btn btn-app btn-app-outline">Prikaži</button></noscript>
            </form>
          <?php endif; ?>

          <form method="get" action="admin_smestaj.php" class="payments-search" role="search">
            <?php echo skriveniFilter(['mesec' => $mesec, 'status' => $filterStatus, 'dom' => $dom]); ?>
            <?php echo ikonica('pretraga', 'search-icon'); ?>
            <input type="search" class="form-control app-input" name="q" value="<?php echo htmlspecialchars($pretraga); ?>"
                   placeholder="Ime, indeks ili kartica" aria-label="Pretraga studenata" />
          </form>
        </div>
      </div>

      <?php if (empty($zaduzenja)): ?>
        <div class="empty-state text-center">
          <span class="tint-box tint-blue mx-auto"><?php echo ikonica('zgrada'); ?></span>
          <?php if ($filterStatus === '' && $dom === '' && $pretraga === ''): ?>
            <p class="empty-title">Nema zaduženja za <?php echo htmlspecialchars(lcfirst($nazivMeseca)); ?></p>
            <p class="empty-text">
              <?php echo $mozeNapraviti ? 'Klikni „Napravi zaduženja" iznad da ih napraviš svim aktivnim ugovorima.' : 'Za ovaj mesec zaduženja nisu pravljena.'; ?>
            </p>
          <?php else: ?>
            <p class="empty-title">Nema zaduženja za izabrani filter</p>
            <p class="empty-text">Probaj drugi status ili dom, ili obriši tekst iz pretrage.</p>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <div class="rent-head d-none d-md-grid" aria-hidden="true">
          <span>Student</span><span>Soba</span><span class="text-end">Iznos</span><span>Rok</span><span>Status</span>
        </div>
        <?php foreach ($zaduzenja as $z): ?>
          <?php
            if ($z['placeno']) {
                [$status, $boja] = ['Plaćeno', 'tag-green'];
            } else {
                [$status, $boja] = $z['kasni'] ? ['Kasni', 'tag-red'] : ['Neplaćeno', 'tag-orange'];
            }
          ?>
          <article class="rent-row<?php echo $z['kasni'] ? ' is-late' : ''; ?>">
            <div class="rent-student min-w-0">
              <p class="rent-name"><?php echo htmlspecialchars($z['ime'] . ' ' . $z['prezime']); ?></p>
              <p class="rent-sub"><?php echo htmlspecialchars($z['broj_indeksa']); ?> · <?php echo htmlspecialchars(Format::brojKartice($z['broj_kartice'])); ?></p>
            </div>
            <div class="rent-room">
              <?php echo htmlspecialchars($z['dom']); ?> · <?php echo htmlspecialchars($z['paviljon']); ?> · <?php echo htmlspecialchars($z['soba']); ?>
            </div>
            <div class="rent-amount"><?php echo Format::novac($z['iznos']); ?></div>
            <div class="rent-due"><span class="d-md-none">rok </span><?php echo Format::datum($z['rok_placanja']); ?></div>
            <div class="rent-status">
              <span class="tag ms-0 <?php echo $boja; ?>"><?php echo $status; ?></span>
              <?php if ($z['placeno'] && $z['datum_placanja']): ?>
                <span class="rent-paid"><?php echo date('d.m.', strtotime($z['datum_placanja'])); ?></span>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>

    <?php else: ?>
    <!-- ===================== SOBE I UGOVORI ===================== -->

    <!-- Zbir: slobodni kreveti, popunjenost, ugovori, studenti bez ugovora -->
    <div class="row g-3 g-lg-4 mb-3 mb-lg-4">
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-green"><?php echo ikonica('kvacica'); ?></span>
          <p class="stat-num"><?php echo (int)($kreveta['ukupno'] - $kreveta['zauzeto']); ?></p>
          <p class="stat-text">Slobodnih kreveta</p>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-blue"><?php echo ikonica('zgrada'); ?></span>
          <p class="stat-num"><?php echo (int)$kreveta['procenat']; ?>%</p>
          <p class="stat-text">Popunjenost · <?php echo (int)$kreveta['zauzeto']; ?> od <?php echo (int)$kreveta['ukupno']; ?> kreveta</p>
          <div class="progress rooms-progress" role="progressbar" aria-label="Popunjenost kreveta"
               aria-valuenow="<?php echo (int)$kreveta['procenat']; ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="progress-bar" style="width: <?php echo (int)$kreveta['procenat']; ?>%"></div>
          </div>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-blue"><?php echo ikonica('kalendar-ok'); ?></span>
          <p class="stat-num"><?php echo count($ugovori); ?></p>
          <p class="stat-text">Aktivnih ugovora</p>
        </section>
      </div>
      <div class="col-6 col-xl-3">
        <section class="stat-card h-100">
          <span class="tint-box tint-orange"><?php echo ikonica('studenti'); ?></span>
          <p class="stat-num"><?php echo (int)$brojBezUgovora; ?></p>
          <p class="stat-text">Studenata bez ugovora</p>
        </section>
      </div>
    </div>

    <div class="row g-3 g-lg-4 align-items-start">
      <div class="col-xl-8">

        <!-- Sobe po domu i paviljonu; kreveti su kvadratići (pun = zauzet) -->
        <section class="panel mb-3 mb-lg-4">
          <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
            <h2 class="panel-title mb-0">Sobe</h2>
            <ul class="rooms-legend" aria-label="Oznake">
              <li><span class="room-dot is-free" aria-hidden="true"></span> slobodna</li>
              <li><span class="room-dot is-partial" aria-hidden="true"></span> ima mesta</li>
              <li><span class="room-dot is-full" aria-hidden="true"></span> popunjena</li>
              <li><span class="bed is-taken" aria-hidden="true"></span> zauzet krevet</li>
            </ul>
          </div>
          <?php if ($izborSobe): ?>
            <p class="rooms-hint">
              <?php echo ikonica('info'); ?>
              <span>Klikni sobu sa slobodnim krevetom da je izabereš za
                <strong><?php echo htmlspecialchars($izabraniStudent['ime'] . ' ' . $izabraniStudent['prezime']); ?></strong>.</span>
            </p>
          <?php endif; ?>
          <?php foreach ($sobePoDomu as $nazivDoma => $paviljoni): ?>
            <?php foreach ($paviljoni as $paviljon => $sobeUPaviljonu): ?>
              <h3 class="rooms-group"><?php echo htmlspecialchars($nazivDoma); ?> <span>· paviljon <?php echo htmlspecialchars($paviljon); ?></span></h3>
              <ul class="rooms-grid">
                <?php foreach ($sobeUPaviljonu as $soba): ?>
                  <?php
                    $slobodno = max(0, $soba['broj_kreveta'] - $soba['zauzeto']);
                    $stanjeSobe = $soba['zauzeto'] === 0 ? 'is-free' : ($slobodno === 0 ? 'is-full' : 'is-partial');
                    $opisSobe = 'Soba ' . $soba['broj'] . ', ' . ($slobodno === 0 ? 'popunjena' : 'slobodno ' . $slobodno . ' od ' . $soba['broj_kreveta'] . ' kreveta');
                    $dugme = $izborSobe && $slobodno > 0;
                  ?>
                  <li>
                    <?php if ($dugme): ?>
                      <button type="button" class="room-tile <?php echo $stanjeSobe; ?> is-pickable" data-izaberi-sobu="<?php echo (int)$soba['id']; ?>"
                              aria-pressed="<?php echo (int)$formaDodele['soba_id'] === (int)$soba['id'] ? 'true' : 'false'; ?>"
                              aria-label="<?php echo htmlspecialchars('Izaberi: ' . $nazivDoma . ', paviljon ' . $paviljon . ', ' . lcfirst($opisSobe)); ?>">
                    <?php else: ?>
                      <div class="room-tile <?php echo $stanjeSobe; ?>">
                        <span class="visually-hidden"><?php echo htmlspecialchars($opisSobe); ?></span>
                    <?php endif; ?>
                      <span class="room-no" aria-hidden="true"><?php echo htmlspecialchars($soba['broj']); ?></span>
                      <span class="room-beds" aria-hidden="true">
                        <?php for ($k = 0; $k < $soba['broj_kreveta']; $k++): ?><span class="bed<?php echo $k < $soba['zauzeto'] ? ' is-taken' : ''; ?>"></span><?php endfor; ?>
                      </span>
                    <?php echo $dugme ? '</button>' : '</div>'; ?>
                  </li>
                <?php endforeach; ?>
              </ul>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </section>

        <!-- Aktivni ugovori -->
        <section class="panel">
          <h2 class="panel-title">Aktivni ugovori <span class="choice-count choice-count-gray"><?php echo count($ugovori); ?></span></h2>
          <?php if (empty($ugovori)): ?>
            <div class="empty-state text-center">
              <span class="tint-box tint-blue mx-auto"><?php echo ikonica('zgrada'); ?></span>
              <p class="empty-title">Nema aktivnih ugovora</p>
              <p class="empty-text">Sobu dodeljuješ u delu „Dodeli sobu“.</p>
            </div>
          <?php else: ?>
            <div class="contract-head d-none d-md-grid" aria-hidden="true">
              <span>Student</span><span>Soba i godina</span><span>Važi</span><span class="text-end">Mesečno</span><span></span>
            </div>
            <?php foreach ($ugovori as $u): ?>
              <?php
                $imeUgovora = $u['ime'] . ' ' . $u['prezime'];
                $sobaUgovora = $u['dom'] . ' · ' . $u['paviljon'] . ' ' . $u['soba'];
              ?>
              <article class="contract-row">
                <div class="contract-student d-flex align-items-center gap-2 min-w-0">
                  <span class="avatar avatar-sm" aria-hidden="true"><?php echo htmlspecialchars(mb_substr($u['ime'], 0, 1) . mb_substr($u['prezime'], 0, 1)); ?></span>
                  <div class="min-w-0">
                    <p class="rent-name"><?php echo htmlspecialchars($imeUgovora); ?></p>
                    <p class="rent-sub"><?php echo htmlspecialchars($u['broj_indeksa']); ?><?php if ($u['broj_kartice']): ?><span class="d-block text-nowrap"><?php echo htmlspecialchars(Format::brojKartice($u['broj_kartice'])); ?></span><?php endif; ?></p>
                  </div>
                </div>
                <div class="contract-room">
                  <span class="room-chip"><?php echo htmlspecialchars($u['paviljon'] . ' ' . $u['soba']); ?></span>
                  <span class="d-md-block"><span class="d-md-none"> · </span><?php echo htmlspecialchars($u['dom'] . ' · ' . $u['skolska_godina']); ?></span>
                </div>
                <div class="contract-period">
                  <span class="d-md-block">od <?php echo date('d.m.Y.', strtotime($u['vazi_od'])); ?></span>
                  <span class="d-md-block">do <?php echo date('d.m.Y.', strtotime($u['vazi_do'])); ?></span>
                </div>
                <div class="contract-price"><?php echo Format::novac($u['mesecna_cena']); ?></div>
                <form method="post" action="admin_smestaj.php?deo=sobe" class="contract-action"
                      data-potvrda="<?php echo htmlspecialchars('Raskinuti ugovor za ' . $imeUgovora . ' (' . $sobaUgovora . ')? Ugovor važi do danas; neplaćena stanarina za ovaj i ranije mesece ostaje dug, a neplaćena zaduženja za buduće mesece se brišu.'); ?>">
                  <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
                  <input type="hidden" name="akcija" value="raskini" />
                  <input type="hidden" name="ugovor_id" value="<?php echo (int)$u['id']; ?>" />
                  <button type="submit" class="btn-pay btn-pay-no" aria-label="Raskini ugovor: <?php echo htmlspecialchars($imeUgovora); ?>">
                    <?php echo ikonica('iks'); ?> Raskini
                  </button>
                </form>
              </article>
            <?php endforeach; ?>
          <?php endif; ?>
        </section>
      </div>

      <!-- Dodela sobe: 1) student bez ugovora, 2) soba i uslovi ugovora (na telefonu i tabletu prva) -->
      <div class="col-xl-4 order-first order-xl-last">
        <section class="panel assign-panel" id="dodela">
          <h2 class="panel-title">Dodeli sobu</h2>
          <?php $korak2 = $izabraniStudent !== null && !$izabraniStudent['ima_ugovor']; ?>
          <ol class="assign-steps">
            <li class="<?php echo $korak2 ? 'is-done' : 'is-active'; ?>"<?php echo $korak2 ? '' : ' aria-current="step"'; ?>>
              <span class="step-no"><?php echo $korak2 ? ikonica('kvacica') : '1'; ?></span> Student
            </li>
            <li class="<?php echo $korak2 ? 'is-active' : ''; ?>"<?php echo $korak2 ? ' aria-current="step"' : ''; ?>>
              <span class="step-no">2</span> Soba i ugovor
            </li>
          </ol>

          <?php if (!empty($greskeDodele)): ?>
            <div class="alert app-alert alert-danger mb-3" role="alert">
              <?php foreach ($greskeDodele as $g): ?><div><?php echo htmlspecialchars($g); ?></div><?php endforeach; ?>
            </div>
          <?php endif; ?>

          <?php if ($korak2): ?>
            <div class="assign-student d-flex align-items-center gap-3 mb-3">
              <span class="avatar" aria-hidden="true"><?php echo htmlspecialchars(mb_substr($izabraniStudent['ime'], 0, 1) . mb_substr($izabraniStudent['prezime'], 0, 1)); ?></span>
              <div class="min-w-0 flex-fill">
                <p class="rent-name"><?php echo htmlspecialchars($izabraniStudent['ime'] . ' ' . $izabraniStudent['prezime']); ?></p>
                <p class="rent-sub"><?php echo htmlspecialchars($izabraniStudent['broj_indeksa']); ?><?php if ($izabraniStudent['broj_kartice']): ?><span class="d-block text-nowrap">kartica <?php echo htmlspecialchars(Format::brojKartice($izabraniStudent['broj_kartice'])); ?></span><?php endif; ?></p>
              </div>
              <a href="<?php echo htmlspecialchars(adminSobeUrl(['student' => ''])); ?>#dodela" class="assign-change">Promeni</a>
            </div>

            <?php if (empty($slobodneSobe)): ?>
              <p class="empty-text mb-0">Nema slobodnih kreveta – sve sobe su popunjene.</p>
            <?php else: ?>
              <form method="post" action="<?php echo htmlspecialchars(adminSobeUrl()); ?>">
                <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
                <input type="hidden" name="akcija" value="dodeli" />
                <input type="hidden" name="student_id" value="<?php echo (int)$izabraniStudent['id']; ?>" />

                <label for="dodelaSoba" class="form-label">Soba (slobodni kreveti)</label>
                <select class="form-select app-input mb-3" id="dodelaSoba" name="soba_id" required>
                  <option value="">Izaberi sobu ili klikni sobu na planu</option>
                  <?php foreach ($slobodneSobe as $soba): ?>
                    <option value="<?php echo (int)$soba['id']; ?>"<?php echo (int)$formaDodele['soba_id'] === (int)$soba['id'] ? ' selected' : ''; ?>>
                      <?php echo htmlspecialchars($soba['dom'] . ' · ' . $soba['paviljon'] . ' ' . $soba['broj']); ?>
                      – slobodno <?php echo $soba['broj_kreveta'] - $soba['zauzeto']; ?> od <?php echo $soba['broj_kreveta']; ?>
                    </option>
                  <?php endforeach; ?>
                </select>

                <div class="row g-2">
                  <div class="col-6">
                    <label for="dodelaGodina" class="form-label">Školska godina</label>
                    <input type="text" class="form-control app-input mb-3" id="dodelaGodina" name="skolska_godina" required
                           maxlength="7" pattern="\d{4}/\d{2}" value="<?php echo htmlspecialchars($formaDodele['skolska_godina']); ?>" />
                  </div>
                  <div class="col-6">
                    <label for="dodelaCena" class="form-label">Mesečna cena (RSD)</label>
                    <input type="text" inputmode="decimal" class="form-control app-input mb-3" id="dodelaCena" name="mesecna_cena" required
                           value="<?php echo htmlspecialchars($formaDodele['mesecna_cena']); ?>" />
                  </div>
                  <div class="col-6">
                    <label for="dodelaOd" class="form-label">Važi od</label>
                    <input type="date" class="form-control app-input mb-3" id="dodelaOd" name="vazi_od" required
                           value="<?php echo htmlspecialchars($formaDodele['vazi_od']); ?>" />
                  </div>
                  <div class="col-6">
                    <label for="dodelaDo" class="form-label">Važi do</label>
                    <input type="date" class="form-control app-input mb-3" id="dodelaDo" name="vazi_do" required
                           value="<?php echo htmlspecialchars($formaDodele['vazi_do']); ?>" />
                  </div>
                </div>
                <button type="submit" class="btn btn-primary btn-app w-100"><?php echo ikonica('kvacica'); ?> Dodeli sobu</button>
              </form>
              <div class="note-box mt-3">
                <?php echo ikonica('info'); ?>
                <p>Zaduženje za stanarinu se pravi dugmetom „Napravi zaduženja“ na delu Zaduženja. Student iz Kragujevca sa ugovorom može da kupuje sva tri obroka.</p>
              </div>
            <?php endif; ?>
          <?php else: ?>
            <form method="get" action="admin_smestaj.php" class="payments-search assign-search mb-3" role="search">
              <input type="hidden" name="deo" value="sobe" />
              <?php echo ikonica('pretraga', 'search-icon'); ?>
              <input type="search" class="form-control app-input" name="trazi" value="<?php echo htmlspecialchars($trazi); ?>"
                     maxlength="100" placeholder="Ime, indeks ili kartica" aria-label="Pretraga studenata bez ugovora" />
            </form>
            <p class="assign-caption">Bez aktivnog ugovora<?php echo $trazi !== '' ? ' · „' . htmlspecialchars($trazi) . '“' : ''; ?></p>
            <?php if (empty($bezUgovora)): ?>
              <p class="empty-text mb-0">Nema studenata bez ugovora za ovu pretragu.</p>
            <?php else: ?>
              <ul class="assign-list">
                <?php foreach ($bezUgovora as $s): ?>
                  <li>
                    <span class="avatar avatar-sm" aria-hidden="true"><?php echo htmlspecialchars(mb_substr($s['ime'], 0, 1) . mb_substr($s['prezime'], 0, 1)); ?></span>
                    <div class="min-w-0 flex-fill">
                      <p class="rent-name"><?php echo htmlspecialchars($s['ime'] . ' ' . $s['prezime']); ?></p>
                      <p class="rent-sub">
                        <?php echo htmlspecialchars($s['broj_indeksa']); ?>
                        <?php if ($s['prebivaliste'] === 'kragujevac'): ?><span class="tag tag-gray ms-1">Kragujevac</span><?php endif; ?>
                      </p>
                    </div>
                    <a href="<?php echo htmlspecialchars(adminSobeUrl(['student' => (int)$s['id']])); ?>#dodela" class="assign-pick"
                       aria-label="Izaberi: <?php echo htmlspecialchars($s['ime'] . ' ' . $s['prezime']); ?>">Izaberi <?php echo ikonica('desno'); ?></a>
                  </li>
                <?php endforeach; ?>
              </ul>
              <?php if (count($bezUgovora) === BROJ_U_PRETRAZI): ?>
                <p class="rent-sub mt-2 mb-0">Prikazano prvih <?php echo BROJ_U_PRETRAZI; ?> – suzi pretragu.</p>
              <?php endif; ?>
            <?php endif; ?>
          <?php endif; ?>
        </section>
      </div>
    </div>
    <?php endif; ?>

  </main>
<?php require __DIR__ . '/delovi/podnozje.php'; ?>
