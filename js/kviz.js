// Dugme se isključuje posle slanja, da dupli klik ne pošalje formu dva puta
(function () {
  const forma = document.getElementById('formaKviza');
  const dugme = document.getElementById('dugmePosalji');
  if (!forma || !dugme) {
    return;   // strana sa rezultatom nema formu
  }
  forma.addEventListener('submit', function () {
    dugme.disabled = true;
  });
})();
