<?php
/**
 * PRIKAZ: studenti i kartice – pretraga, kategorija studenta i blokiranje kartice (samo administrator).
 * Klik na kategoriju otvara prozor sa formom (jedan za ceo spisak; puni ga skripta na dnu iz data-atributa dugmeta).
 *
 * Spisak promenljivih i imena polja forme su na vrhu admin_studenti.php.
 * Samo prikaz, bez upita u bazu; tekst iz baze se ispisuje kroz htmlspecialchars().
 * Pretraga i dugmad filtera su iste klase kao na Uplatama (admin_uplate.css), a css/admin_studenti.css dodaje redove spiska.
 */
$naslovStrane = 'Studenti';
$aktivnaStrana = 'admin_studenti.php';
$skripte = ['js/admin_studenti.js'];   // prozor za kategoriju
$stilovi = ['css/jelovnik.css', 'css/admin_uplate.css', 'css/admin_studenti.css'];   // .btn-choice, .empty-state, pretraga
require __DIR__ . '/delovi/zaglavlje.php';
require __DIR__ . '/delovi/admin_meni.php';

$prvaNaStrani = $ukupno === 0 ? 0 : ($strana - 1) * $poStrani + 1;
$poslednjaNaStrani = ($strana - 1) * $poStrani + count($studenti);
$ukupnoKartica = array_sum($brojPoStatusu);
?>
  <main class="app-main app-main-wide">

    <!-- ZAGLAVLJE -->
    <header class="page-header d-flex justify-content-between align-items-start gap-3">
      <div>
        <h1 class="page-title">Studenti</h1>
        <p class="page-date">Pretraga studenata, kategorija i blokiranje studentske kartice</p>
      </div>
      <?php require __DIR__ . '/delovi/korisnik.php'; ?>
    </header>

    <?php if ($poruka): ?>
      <div class="alert app-alert alert-<?php echo $poruka['tip'] === 'success' ? 'success' : 'danger'; ?> mb-3 mb-lg-4" role="alert">
        <?php echo htmlspecialchars($poruka['tekst']); ?>
      </div>
    <?php endif; ?>

    <section class="panel">
      <!-- Filter po statusu kartice i pretraga -->
      <div class="payments-tools d-flex flex-wrap align-items-center gap-2 mb-3">
        <nav class="d-flex flex-wrap gap-2" aria-label="Filter po statusu kartice">
          <?php foreach ($FILTERI as $vrednost => $naziv): ?>
            <?php
              $aktivan = $filterStatus === $vrednost;
              $broj = $vrednost === '' ? $ukupnoKartica : ($brojPoStatusu[$vrednost] ?? 0);
            ?>
            <a href="<?php echo htmlspecialchars(adminStudentiUrl(['status' => $vrednost, 'strana' => 1])); ?>"
               class="btn-choice btn-choice-sm<?php echo $aktivan ? ' active' : ''; ?>"<?php echo $aktivan ? ' aria-current="page"' : ''; ?>>
              <?php echo $naziv; ?>
              <span class="choice-count<?php echo $vrednost === 'blokirana' ? '' : ' choice-count-gray'; ?>"><?php echo $broj; ?></span>
            </a>
          <?php endforeach; ?>
        </nav>
        <div class="payments-search students-search ms-lg-auto" role="search">
          <?php echo ikonica('pretraga', 'search-icon'); ?>
          <input type="search" class="form-control app-input" name="q" form="formaFilteri" value="<?php echo htmlspecialchars($q); ?>"
                 maxlength="100" placeholder="Ime, indeks ili broj kartice" aria-label="Pretraga studenata" />
        </div>
      </div>

      <!-- Filteri po kategoriji (GET, zajedno sa pretragom); izbor odmah šalje formu, bez JS-a dugme „Primeni“ -->
      <div class="students-filters d-flex flex-wrap align-items-end gap-2 mb-3">
        <form method="get" action="admin_studenti.php" id="formaFilteri" class="d-flex flex-wrap align-items-end gap-2">
          <?php if ($filterStatus !== ''): ?>
            <input type="hidden" name="status" value="<?php echo htmlspecialchars($filterStatus); ?>" />
          <?php endif; ?>
          <div class="st-filter">
            <label for="filterFinansiranje" class="st-filter-label">Finansiranje</label>
            <select class="form-select app-input" id="filterFinansiranje" name="finansiranje" data-salje-formu>
              <?php foreach ($FILTERI_FINANSIRANJA as $vrednost => $naziv): ?>
                <option value="<?php echo $vrednost; ?>"<?php echo $filterFinansiranje === $vrednost ? ' selected' : ''; ?>><?php echo $naziv; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="st-filter">
            <label for="filterPrebivaliste" class="st-filter-label">Prebivalište</label>
            <select class="form-select app-input" id="filterPrebivaliste" name="prebivaliste" data-salje-formu>
              <?php foreach ($FILTERI_PREBIVALISTA as $vrednost => $naziv): ?>
                <option value="<?php echo $vrednost; ?>"<?php echo $filterPrebivaliste === $vrednost ? ' selected' : ''; ?>><?php echo $naziv; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="st-filter">
            <label for="filterDom" class="st-filter-label">U domu</label>
            <select class="form-select app-input" id="filterDom" name="dom" data-salje-formu>
              <?php foreach ($FILTERI_DOMA as $vrednost => $naziv): ?>
                <option value="<?php echo $vrednost; ?>"<?php echo $filterDom === $vrednost ? ' selected' : ''; ?>><?php echo $naziv; ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <noscript><button type="submit" class="btn btn-app btn-app-outline st-filter-btn">Primeni</button></noscript>
          <?php if ($imaFiltera): ?>
            <a href="<?php echo htmlspecialchars(adminStudentiUrl(['finansiranje' => '', 'prebivaliste' => '', 'dom' => '', 'strana' => 1])); ?>"
               class="st-filter-reset">Poništi filtere</a>
          <?php endif; ?>
        </form>

        <form method="post" action="admin_studenti.php" class="ms-md-auto">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
          <input type="hidden" name="akcija" value="izvoz" />
          <?php echo $skrivenaPoljaFiltera; ?>
          <button type="submit" class="btn btn-app btn-app-outline st-filter-btn"<?php echo $ukupno === 0 ? ' disabled' : ''; ?>>
            <?php echo ikonica('preuzmi'); ?> Izvezi CSV<span class="visually-hidden"> (<?php echo $ukupno; ?> <?php echo Format::mnozina($ukupno, 'student', 'studenta', 'studenata'); ?>)</span>
          </button>
        </form>
      </div>

      <?php if (empty($studenti)): ?>
        <div class="empty-state text-center">
          <span class="tint-box tint-blue mx-auto"><?php echo ikonica('studenti'); ?></span>
          <p class="empty-title">Nema studenata za ovu pretragu</p>
          <p class="empty-text">Proveri ime ili broj, ili izaberi „Svi“.</p>
        </div>
      <?php else: ?>
        <div class="students-head d-none d-lg-grid" aria-hidden="true">
          <span>Student</span><span>Indeks i ustanova</span><span>Kartica</span><span class="text-end">Stanje</span><span>Status</span><span></span>
        </div>

        <?php foreach ($studenti as $s): ?>
          <?php
            $blokirana = $s['status'] === 'blokirana';
            $imePrezime = $s['ime'] . ' ' . $s['prezime'];
          ?>
          <article class="student-row<?php echo $blokirana ? ' is-blocked' : ''; ?>">
            <div class="st-name min-w-0">
              <p class="pay-name"><?php echo htmlspecialchars($imePrezime); ?></p>
              <p class="pay-sub text-truncate"><?php echo htmlspecialchars($s['email']); ?></p>
            </div>
            <div class="st-school min-w-0">
              <p class="st-index"><?php echo htmlspecialchars($s['broj_indeksa']); ?></p>
              <p class="pay-sub text-truncate"><?php echo htmlspecialchars($s['ustanova']); ?></p>
              <button type="button" class="st-category" data-bs-toggle="modal" data-bs-target="#prozorKategorija"
                      data-student-id="<?php echo (int)$s['id']; ?>"
                      data-ime="<?php echo htmlspecialchars($imePrezime); ?>"
                      data-finansiranje="<?php echo htmlspecialchars($s['finansiranje']); ?>"
                      data-prebivaliste="<?php echo htmlspecialchars($s['prebivaliste']); ?>"
                      data-u-domu="<?php echo (int)$s['u_domu']; ?>"
                      aria-label="Izmeni kategoriju: <?php echo htmlspecialchars($imePrezime . ', ' . $s['kategorija']); ?>">
                <?php echo htmlspecialchars($s['kategorija']); ?> <?php echo ikonica('olovka'); ?>
              </button>
            </div>
            <div class="st-card"><?php echo htmlspecialchars(Format::brojKartice($s['broj_kartice'])); ?></div>
            <div class="st-balance"><?php echo Format::novac($s['stanje']); ?></div>
            <div class="st-status">
              <span class="tag ms-0 <?php echo $blokirana ? 'tag-red' : 'tag-green'; ?>"><?php echo $blokirana ? 'Blokirana' : 'Aktivna'; ?></span>
            </div>
            <form method="post" action="admin_studenti.php" class="st-action"
                  <?php if (!$blokirana): ?>data-potvrda="<?php echo htmlspecialchars('Blokirati karticu za ' . $imePrezime . '? Student više neće moći da se prijavi, dopuni karticu, kupi obroke ni dobije obrok na kasi.'); ?>"<?php endif; ?>>
              <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
              <input type="hidden" name="akcija" value="<?php echo $blokirana ? 'odblokiraj' : 'blokiraj'; ?>" />
              <input type="hidden" name="kartica_id" value="<?php echo (int)$s['kartica_id']; ?>" />
              <?php echo $skrivenaPoljaFiltera; ?>
              <?php if ($blokirana): ?>
                <button type="submit" class="btn-pay btn-pay-ok"
                        aria-label="Odblokiraj karticu: <?php echo htmlspecialchars($imePrezime); ?>"><?php echo ikonica('kvacica'); ?> Odblokiraj</button>
              <?php else: ?>
                <button type="submit" class="btn-pay btn-pay-no"
                        aria-label="Blokiraj karticu: <?php echo htmlspecialchars($imePrezime); ?>"><?php echo ikonica('brava'); ?> Blokiraj</button>
              <?php endif; ?>
            </form>
          </article>
        <?php endforeach; ?>
      <?php endif; ?>

      <!-- Strane -->
      <div class="payments-foot d-flex flex-wrap justify-content-between align-items-center gap-3">
        <p class="mb-0">
          <?php if ($ukupno > 0): ?>
            Prikazano <?php echo $prvaNaStrani; ?>–<?php echo $poslednjaNaStrani; ?> od <strong><?php echo $ukupno; ?></strong>
            <?php echo Format::mnozina($ukupno, 'studenta', 'studenta', 'studenata'); ?>
          <?php else: ?>
            Prikazano 0 studenata
          <?php endif; ?>
        </p>
        <?php if ($brojStrana > 1): ?>
          <nav class="d-flex align-items-center gap-2" aria-label="Strane">
            <?php if ($strana > 1): ?>
              <a href="<?php echo htmlspecialchars(adminStudentiUrl(['strana' => $strana - 1])); ?>" class="btn btn-app btn-app-outline" rel="prev">Prethodna</a>
            <?php else: ?>
              <span class="btn btn-app btn-app-outline disabled" aria-disabled="true">Prethodna</span>
            <?php endif; ?>
            <span class="st-page"><?php echo $strana; ?> / <?php echo $brojStrana; ?></span>
            <?php if ($strana < $brojStrana): ?>
              <a href="<?php echo htmlspecialchars(adminStudentiUrl(['strana' => $strana + 1])); ?>" class="btn btn-app btn-app-outline" rel="next">Sledeća</a>
            <?php else: ?>
              <span class="btn btn-app btn-app-outline disabled" aria-disabled="true">Sledeća</span>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      </div>
    </section>

    <!-- Prozor za izmenu kategorije (jedan za sve studente) -->
    <div class="modal fade" id="prozorKategorija" tabindex="-1" aria-labelledby="prozorKategorijaNaslov" aria-hidden="true">
      <div class="modal-dialog modal-dialog-centered">
        <form method="post" action="admin_studenti.php" class="modal-content category-modal">
          <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars($csrfToken); ?>" />
          <input type="hidden" name="akcija" value="kategorija" />
          <input type="hidden" name="student_id" id="kategorijaStudentId" value="" />
          <?php echo $skrivenaPoljaFiltera; ?>

          <div class="modal-header">
            <div>
              <h2 class="modal-title" id="prozorKategorijaNaslov">Kategorija studenta</h2>
              <p class="pay-sub" id="kategorijaIme"></p>
            </div>
            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
          </div>

          <div class="modal-body">
            <label for="kategorijaFinansiranje" class="form-label">Finansiranje</label>
            <select class="form-select app-input mb-3" id="kategorijaFinansiranje" name="finansiranje">
              <?php foreach ($FINANSIRANJA as $vrednost => $naziv): ?>
                <option value="<?php echo $vrednost; ?>"><?php echo $naziv; ?></option>
              <?php endforeach; ?>
            </select>

            <label for="kategorijaPrebivaliste" class="form-label">Mesto stanovanja</label>
            <select class="form-select app-input" id="kategorijaPrebivaliste" name="prebivaliste">
              <?php foreach ($PREBIVALISTA as $vrednost => $naziv): ?>
                <option value="<?php echo $vrednost; ?>"><?php echo $naziv; ?></option>
              <?php endforeach; ?>
            </select>
            <p class="pay-sub mt-2" id="kategorijaDom" hidden>
              Student ima aktivan ugovor u studentskom domu – kategorija ne može da se promeni dok ugovor važi
              (prvo raskid ugovora na strani Smeštaj).
            </p>

            <div class="note-box mt-3">
              <?php echo ikonica('info'); ?>
              <p>
                Budžet – budžetska cena obroka; samofinansiranje – <?php echo htmlspecialchars($opisCeneSf); ?>
                (podešava se na strani „Jelovnik i cene“).
                Ko živi u Kragujevcu (a nije u domu) može da kupi samo ručak.
                Već kupljeni obroci na koje kategorija nema pravo ne mogu da se iskoriste i ističu poslednjeg dana meseca.
              </p>
            </div>
          </div>

          <div class="modal-footer">
            <button type="button" class="btn btn-app btn-app-outline" data-bs-dismiss="modal">Odustani</button>
            <button type="submit" class="btn btn-primary btn-app"><?php echo ikonica('sacuvaj'); ?> Sačuvaj kategoriju</button>
          </div>
        </form>
      </div>
    </div>
  </main>


<?php require __DIR__ . '/delovi/podnozje.php'; ?>
