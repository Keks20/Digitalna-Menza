<?php
/**
 * Kraj svake stranice: Bootstrap JS, js/zajednicko.js i skripte te stranice.
 * U view fajlovima nema <script> blokova ni onclick/onsubmit atributa – CSP dozvoljava samo skripte iz fajlova.
 *
 * Stranica pre uključivanja može da postavi:
 *   $skripte – niz putanja do JS fajlova, npr. ['js/login.js'] (nije obavezno)
 *            lokalni fajlovi dobijaju ?v=<vreme izmene> (src/Resurs.php), adrese sa CDN-a ostaju iste
 *
 * Upotreba u view fajlu:
 *   <?php require __DIR__ . '/delovi/podnozje.php'; ?>
 */
require_once __DIR__ . '/../../src/Resurs.php';

$skripte = $skripte ?? [];
?>
  <!-- Bootstrap JS (meni, modal, tabovi...) -->
  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <!-- Potvrde, štampa i filteri preko data- atributa (bez onclick/onsubmit, zbog CSP-a) -->
  <script src="<?php echo htmlspecialchars(Resurs::adresa('js/zajednicko.js')); ?>"></script>
<?php foreach ($skripte as $skripta): ?>
  <script src="<?php echo htmlspecialchars(Resurs::adresa($skripta)); ?>"></script>
<?php endforeach; ?>
</body>
</html>
