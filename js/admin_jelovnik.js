// Cene obroka: izračunate cene za samofinansirajuće dok se kuca i izbor faktor / ručno.
// Samo prikaz i pomoć pri unosu – server sve ponovo proverava i računa (admin_jelovnik.php, src/Cenovnik.php).
(function () {
  const forma = document.getElementById('formaCena');
  if (!forma) {
    return;
  }
  const faktor = document.getElementById('faktor');
  const izbori = forma.querySelectorAll('input[name="nacin_samofinansiranja"]');
  const grupe = forma.querySelectorAll('[data-grupa]');

  // "92,5" i "92.5" su isti broj; prazno ili pogrešno -> NaN
  const broj = (tekst) => {
    const vrednost = String(tekst).trim().replace(',', '.');
    return vrednost === '' ? NaN : Number(vrednost);
  };
  // 360 -> "360", 157.5 -> "157,50" (isto kao u polju cene na serveru)
  const zaPolje = (cena) => (Number.isInteger(cena) ? String(cena) : cena.toFixed(2).replace('.', ','));

  /** Budžetska cena × faktor za jedan obrok, ili null kad jedno od polja nije broj */
  function izracunata(tipId) {
    const budzet = broj(forma.querySelector('[data-budzet="' + tipId + '"]').value);
    const f = broj(faktor.value);
    if (Number.isNaN(budzet) || Number.isNaN(f)) {
      return null;
    }
    return Math.round(budzet * f * 100) / 100;
  }

  function osveziIzracunate() {
    forma.querySelectorAll('[data-izracunata]').forEach(function (polje) {
      const cena = izracunata(polje.dataset.izracunata);
      polje.value = cena === null ? '–' : zaPolje(cena);
    });
  }

  function izabraniNacin() {
    const izabran = forma.querySelector('input[name="nacin_samofinansiranja"]:checked');
    return izabran ? izabran.value : 'faktor';
  }

  // Polja neizabranog načina se isključuju: ne šalju se i pregledač ih ne proverava
  function primeniNacin() {
    const nacin = izabraniNacin();
    grupe.forEach(function (grupa) {
      const aktivna = grupa.dataset.grupa === nacin;
      grupa.querySelectorAll('input').forEach(function (polje) {
        polje.disabled = !aktivna;
      });
    });
  }

  izbori.forEach(function (izbor) {
    izbor.addEventListener('change', function () {
      if (izabraniNacin() === 'rucno') {
        // Ručna cena koja još nije sačuvana ni promenjena dobija trenutnu izračunatu cenu
        forma.querySelectorAll('[data-rucna]').forEach(function (polje) {
          if (polje.dataset.uneta === '0' && polje.dataset.izmenjeno !== '1') {
            const cena = izracunata(polje.dataset.rucna);
            if (cena !== null) {
              polje.value = zaPolje(cena);
            }
          }
        });
      }
      primeniNacin();
    });
  });

  forma.querySelectorAll('[data-rucna]').forEach(function (polje) {
    polje.addEventListener('input', function () {
      polje.dataset.izmenjeno = '1';
    });
  });
  forma.querySelectorAll('[data-budzet]').forEach((polje) => polje.addEventListener('input', osveziIzracunate));
  faktor.addEventListener('input', osveziIzracunate);

  osveziIzracunate();
  primeniNacin();
})();
