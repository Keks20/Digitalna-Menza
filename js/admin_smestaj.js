// Sobe i ugovori: klik na slobodnu sobu je bira u formi za dodelu ili promenu sobe
// (lista "Soba" sa data-izbor-sobe ostaje glavni izbor i radi i bez JavaScript-a)
(function () {
  const izbor = document.querySelector('[data-izbor-sobe]');
  const plocice = document.querySelectorAll('[data-izaberi-sobu]');
  if (!izbor || plocice.length === 0) {
    return;
  }

  function oznaci() {
    plocice.forEach(function (plocica) {
      plocica.setAttribute('aria-pressed', plocica.dataset.izaberiSobu === izbor.value ? 'true' : 'false');
    });
  }

  plocice.forEach(function (plocica) {
    plocica.addEventListener('click', function () {
      izbor.value = plocica.dataset.izaberiSobu;
      oznaci();
      // Na telefonu i tabletu forma je iznad soba – vrati pogled na izabranu sobu u formi
      if (window.matchMedia('(max-width: 1199.98px)').matches) {
        izbor.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  });
  izbor.addEventListener('change', oznaci);
  oznaci();
})();
