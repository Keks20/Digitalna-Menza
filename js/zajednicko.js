// Zajedničko ponašanje za sve stranice, preko data- atributa u view fajlovima
// (CSP ne dozvoljava onclick, onsubmit ni <script> blokove u stranici):
//   <form data-potvrda="Pitanje?">   – pre slanja pita korisnika; "Odustani" ne šalje formu
//   <button data-stampaj>             – otvara prozor za štampu (u njemu se bira "Sačuvaj kao PDF")
//   <select data-salje-formu>         – posle izbora odmah šalje svoju formu (filteri)
//   <element data-stampaj-odmah>      – prozor za štampu se otvara sam kad se strana učita
(function () {
  document.addEventListener('submit', function (dogadjaj) {
    const forma = dogadjaj.target;
    if (forma instanceof HTMLFormElement && forma.dataset.potvrda && !window.confirm(forma.dataset.potvrda)) {
      dogadjaj.preventDefault();
      dogadjaj.stopImmediatePropagation();
    }
  }, true);

  document.addEventListener('click', function (dogadjaj) {
    const dugme = dogadjaj.target.closest('[data-stampaj]');
    if (dugme) {
      window.print();
    }
  });

  document.addEventListener('change', function (dogadjaj) {
    const polje = dogadjaj.target;
    if (polje.matches && polje.matches('[data-salje-formu]') && polje.form) {
      polje.form.submit();
    }
  });

  if (document.querySelector('[data-stampaj-odmah]')) {
    window.addEventListener('load', function () {
      window.print();
    });
  }
})();
