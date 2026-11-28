// Kod IPS-a se stanje kartice ne menja, pa se umesto "Stanje posle plaćanja" prikazuje napomena
(function () {
  const forma = document.getElementById('formaStanarine');
  if (!forma) {
    return;
  }
  const iznos = forma.dataset.iznos || '';
  function osvezi() {
    const ips = forma.querySelector('input[name="nacin"]:checked')?.value === 'ips_qr';
    document.getElementById('redStanjePosle').hidden = ips;
    const nemaNovca = document.getElementById('nemaNovca');
    if (nemaNovca) {
      nemaNovca.hidden = ips;
    }
    document.getElementById('ipsNapomena').hidden = !ips;
    document.getElementById('dugmePlati').textContent = ips ? 'Nastavi na IPS QR uplatu' : 'Plati ' + iznos;
  }
  forma.addEventListener('change', osvezi);
  osvezi();
})();
