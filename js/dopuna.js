// Pregled uplate se osvežava dok student bira iznos i način (samo prikaz – server sve ponovo proverava)
(function () {
  const forma = document.getElementById('formaDopune');
  if (!forma) {
    return;
  }
  const stanje = parseFloat(forma.dataset.stanje) || 0;
  const drugi = document.getElementById('drugiIznos');
  const novac = (x) => x.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' RSD';

  function osvezi() {
    const izabran = forma.querySelector('input[name="iznos"]:checked');
    let iznos = 0;
    if (izabran && izabran.value === 'drugi') {
      iznos = parseInt(drugi.value.replace(/\D/g, ''), 10) || 0;
    } else if (izabran) {
      iznos = parseInt(izabran.value, 10);
    }
    const nacin = forma.querySelector('input[name="nacin"]:checked');
    document.getElementById('pregledIznos').textContent = iznos ? novac(iznos) : '–';
    document.getElementById('pregledNacin').textContent = nacin ? nacin.dataset.naziv : '–';
    document.getElementById('pregledStanje').textContent = iznos ? novac(stanje + iznos) : '–';
  }

  // Kucanje u "Drugi iznos" bira tu opciju (gornja dugmad se odznače)
  ['focus', 'input'].forEach((dogadjaj) => drugi.addEventListener(dogadjaj, () => {
    document.getElementById('iznos-drugi').checked = true;
    osvezi();
  }));
  // Klik na ponuđeni iznos briše upisani drugi iznos
  forma.querySelectorAll('input[name="iznos"]:not(#iznos-drugi)').forEach((dugme) => dugme.addEventListener('change', () => {
    drugi.value = '';
  }));
  forma.addEventListener('change', osvezi);
  osvezi();
})();
