// Dugmad − / + i pregled kupovine (samo prikaz – server sve ponovo računa)
(function () {
  const forma = document.getElementById('formaKupovine');
  if (!forma) {
    return;
  }
  const stanje = parseFloat(forma.dataset.stanje) || 0;
  const polja = forma.querySelectorAll('.stepper-input');
  const novac = (x) => x.toLocaleString('sr-RS', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' RSD';
  const broj = (x) => x.toLocaleString('sr-RS', { maximumFractionDigits: 2 });

  forma.querySelectorAll('.stepper-btn').forEach(function (dugme) {
    dugme.addEventListener('click', function () {
      const polje = document.getElementById(dugme.dataset.za);
      const max = parseInt(polje.max, 10);
      const najmanje = parseInt(polje.dataset.najmanje, 10) || 1;
      const korak = parseInt(dugme.dataset.korak, 10);
      let nova = (parseInt(polje.value, 10) || 0) + korak;
      // Između 0 (vrsta se ne kupuje) i najmanje količine nema dozvoljenih vrednosti, pa se preskaču
      if (nova > 0 && nova < najmanje) {
        nova = korak > 0 ? najmanje : 0;
      }
      polje.value = Math.min(max, Math.max(0, nova));
      osvezi();
    });
  });

  // Količina manja od najmanje dozvoljene zaustavlja slanje forme uz poruku pregledača
  function proveriNajmanje(polje) {
    const kolicina = parseInt(polje.value, 10) || 0;
    const najmanje = parseInt(polje.dataset.najmanje, 10) || 1;
    polje.setCustomValidity(kolicina > 0 && kolicina < najmanje
      ? polje.dataset.naziv + ': najmanje ' + najmanje + ' (ili 0 ako se ne kupuje).' : '');
  }

  function osvezi() {
    let ukupno = 0;
    const lista = document.getElementById('pregledStavke');
    lista.textContent = '';
    polja.forEach(function (polje) {
      proveriNajmanje(polje);
      const kolicina = Math.max(0, parseInt(polje.value, 10) || 0);
      const cena = parseFloat(polje.dataset.cena);
      const iznos = kolicina * cena;
      ukupno += iznos;
      document.querySelector('[data-iznos-za="' + polje.id.replace('kolicina-', '') + '"]').textContent = novac(iznos);
      if (kolicina > 0) {
        // Red pravim preko textContent, da naziv iz baze ne može da ubaci HTML
        const red = document.createElement('div');
        red.className = 'summary-row';
        const opis = document.createElement('span');
        opis.textContent = polje.dataset.naziv + ' · ' + kolicina + ' × ' + broj(cena) + ' RSD';
        const vrednost = document.createElement('strong');
        vrednost.textContent = novac(iznos);
        red.append(opis, vrednost);
        lista.append(red);
      }
    });
    const posle = stanje - ukupno;
    document.getElementById('pregledUkupno').textContent = novac(ukupno);
    // Iznos koji student vidi ide uz formu – server odbija kupovinu ako se cena u međuvremenu promenila
    document.getElementById('ukupnoPrikazano').value = ukupno.toFixed(2);
    const pregledStanje = document.getElementById('pregledStanje');
    pregledStanje.textContent = novac(posle);
    pregledStanje.classList.toggle('amount-red', posle < 0);
    document.getElementById('nemaNovca').hidden = posle >= 0;
    document.getElementById('dugmeKupi').textContent = ukupno > 0 ? 'Kupi obroke — ' + novac(ukupno) : 'Kupi obroke';
  }

  polja.forEach((polje) => polje.addEventListener('input', osvezi));
  osvezi();
})();
