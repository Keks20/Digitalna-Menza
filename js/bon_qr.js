// QR bon za obrok: prvi tekst stiže sa stranom (data-tekst), a posle se svakih
// data-osvezi sekundi traži novi sa servera (data-adresa), jer stari bon ističe.
// Kad server javi da je bon iskorišćen na kasi, osvežavanje staje i prikazuje se dugme "Novi bon".
(function () {
  const mesto = document.getElementById("bonQr");
  if (!window.QRCode || !mesto) {
    return;
  }

  const odbrojavanje = document.getElementById("bonOdbrojavanje");
  let sekundi = parseInt(mesto.dataset.osvezi, 10) || 15;
  let preostalo = sekundi;
  let uToku = false;
  let iskoriscen = false;

  const qr = new QRCode(mesto, {
    text: mesto.dataset.tekst,
    width: 240,
    height: 240,
    correctLevel: QRCode.CorrectLevel.M,
  });
  // Ime koda je u aria-label elementa #bonQr; slika i canvas iz biblioteke se ne čitaju posebno
  mesto.querySelectorAll("img").forEach(function (slika) {
    slika.alt = "";
  });

  function prikaziOdbrojavanje() {
    if (odbrojavanje) {
      odbrojavanje.textContent = preostalo;
    }
  }

  function prikaziIskoriscen() {
    iskoriscen = true;
    document.getElementById("bonVazi").hidden = true;
    document.getElementById("bonIskoriscen").hidden = false;
  }

  function osvezi() {
    uToku = true;
    const adresa = mesto.dataset.adresa + "&trenutni=" + encodeURIComponent(mesto.dataset.tekst) + "&od=" + mesto.dataset.od;
    fetch(adresa, { credentials: "same-origin", cache: "no-store" })
      .then(function (odgovor) {
        return odgovor.json();
      })
      .then(function (podaci) {
        if (podaci.iskoriscen) {
          prikaziIskoriscen();
        } else if (podaci.tekst) {
          qr.makeCode(podaci.tekst);
          mesto.dataset.tekst = podaci.tekst;
          sekundi = podaci.osvezi || sekundi;
        } else {
          // Obroka te vrste više nema (npr. obrok je izdat po broju kartice) – strana se učitava ponovo
          window.location.reload();
        }
      })
      .catch(function () {
        // Bez interneta stari kod ostaje; pokušava se ponovo za 3 sekunde
        sekundi = 3;
      })
      .finally(function () {
        uToku = false;
        preostalo = sekundi;
        prikaziOdbrojavanje();
      });
  }

  prikaziOdbrojavanje();
  setInterval(function () {
    if (uToku || iskoriscen) {
      return;
    }
    preostalo -= 1;
    if (preostalo <= 0) {
      osvezi();
    } else {
      prikaziOdbrojavanje();
    }
  }, 1000);

  // Dok je ekran zaključan odbrojavanje stoji, pa se po povratku na stranicu odmah traži nov kod
  document.addEventListener("visibilitychange", function () {
    if (!document.hidden && !uToku && !iskoriscen) {
      osvezi();
    }
  });
})();
