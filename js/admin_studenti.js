// Prozor za kategoriju se puni podacima studenta na čije je dugme kliknuto
(function () {
  const prozor = document.getElementById('prozorKategorija');
  if (!prozor) {
    return;
  }
  prozor.addEventListener('show.bs.modal', function (dogadjaj) {
    const dugme = dogadjaj.relatedTarget;
    document.getElementById('kategorijaStudentId').value = dugme.dataset.studentId;
    document.getElementById('kategorijaIme').textContent = dugme.dataset.ime;
    document.getElementById('kategorijaFinansiranje').value = dugme.dataset.finansiranje;
    document.getElementById('kategorijaPrebivaliste').value = dugme.dataset.prebivaliste;
    document.getElementById('kategorijaDom').hidden = dugme.dataset.uDomu !== '1';
  });
})();
