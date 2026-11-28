// Profilna slika: pregled pre slanja i izbor kvadratnog isečka (pomeranje i uvećanje) na canvas-u.
// Pri slanju se umesto izabranog fajla šalje isečak 512 × 512 (JPG), pa server dobija kvadratnu sliku.
// Server svaku sliku ponovo proverava (tip po sadržaju, dimenzije); bez JavaScript-a se šalje izabrani fajl.
(function () {
  const polje = document.getElementById('slika');
  const forma = document.getElementById('formaSlike');
  if (!polje || !forma) {
    return;
  }
  const slika = document.getElementById('pregledSlike');
  const inicijali = document.getElementById('pregledInicijali');
  const napomena = document.getElementById('slikaNapomena');
  const isecak = document.getElementById('isecak');
  const platno = document.getElementById('isecakPlatno');
  const uvecanje = document.getElementById('isecakUvecanje');
  const najviseMb = parseInt(polje.dataset.najviseMb, 10);
  const pocetnaNapomena = napomena.textContent;

  const IZLAZ = 512;            // strana slike koja se šalje
  const NAJVISE_ULAZ_MB = 20;   // veća slika se ne učitava u pregledač
  const KORAK = 10;             // pomeranje strelicom, u tačkama prikaza

  const ctx = platno.getContext('2d');
  let original = null;          // učitana slika (Image)
  let strana = 280;             // strana prikaza u CSS pikselima
  let osnovna = 1;              // razmera pri kojoj slika tačno pokriva kvadrat
  let zum = 1;
  let x = 0;                    // pomeraj gornjeg levog ugla slike u prikazu
  let y = 0;
  let saljeSe = false;

  function poruka(tekst, greska) {
    napomena.textContent = tekst;
    napomena.classList.toggle('text-danger', !!greska);
  }

  /** Slika uvek pokriva ceo kvadrat – pomeraj se ograničava */
  function ogranici() {
    const s = osnovna * zum;
    const w = original.naturalWidth * s;
    const h = original.naturalHeight * s;
    x = Math.min(0, Math.max(strana - w, x));
    y = Math.min(0, Math.max(strana - h, y));
  }

  function nacrtaj() {
    if (!original) {
      return;
    }
    const dpr = window.devicePixelRatio || 1;
    ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    ctx.clearRect(0, 0, strana, strana);
    const s = osnovna * zum;
    ctx.drawImage(original, x, y, original.naturalWidth * s, original.naturalHeight * s);

    // Senka van kruga: tako će se slika videti na profilu
    ctx.save();
    ctx.fillStyle = 'rgba(15, 23, 42, 0.45)';
    ctx.beginPath();
    ctx.rect(0, 0, strana, strana);
    ctx.arc(strana / 2, strana / 2, strana / 2, 0, Math.PI * 2, true);
    ctx.fill('evenodd');
    ctx.restore();
  }

  function podesiVelicinu() {
    strana = Math.round(platno.getBoundingClientRect().width) || 280;
    const dpr = window.devicePixelRatio || 1;
    platno.width = Math.round(strana * dpr);
    platno.height = Math.round(strana * dpr);
  }

  /** Uvećanje oko tačke (cx, cy) prikaza, da deo ispod miša ostane na mestu */
  function postaviZum(novi, cx, cy) {
    novi = Math.min(parseFloat(uvecanje.max), Math.max(1, novi));
    const stari = osnovna * zum;
    const nova = osnovna * novi;
    cx = cx === undefined ? strana / 2 : cx;
    cy = cy === undefined ? strana / 2 : cy;
    x = cx - (cx - x) * (nova / stari);
    y = cy - (cy - y) * (nova / stari);
    zum = novi;
    uvecanje.value = String(novi);
    ogranici();
    nacrtaj();
    osveziPregled();
  }

  function pomeri(dx, dy) {
    x += dx;
    y += dy;
    ogranici();
    nacrtaj();
  }

  /** Isečak u traženoj veličini; providni delovi postaju beli (JPG) */
  function napraviIsecak(velicina) {
    const izlaz = document.createElement('canvas');
    izlaz.width = velicina;
    izlaz.height = velicina;
    const c = izlaz.getContext('2d');
    c.fillStyle = '#fff';
    c.fillRect(0, 0, velicina, velicina);
    const k = velicina / strana;
    const s = osnovna * zum * k;
    c.imageSmoothingQuality = 'high';
    c.drawImage(original, x * k, y * k, original.naturalWidth * s, original.naturalHeight * s);
    return izlaz;
  }

  function osveziPregled() {
    if (!original) {
      return;
    }
    slika.src = napraviIsecak(192).toDataURL('image/jpeg', 0.85);
    slika.hidden = false;
    if (inicijali) {
      inicijali.hidden = true;
    }
  }

  function zatvoriIsecak() {
    original = null;
    isecak.hidden = true;
  }

  polje.addEventListener('change', function () {
    const fajl = polje.files[0];
    poruka(pocetnaNapomena, false);
    polje.setCustomValidity('');
    zatvoriIsecak();
    if (!fajl) {
      return;
    }
    if (!/^image\/(jpeg|png|webp)$/.test(fajl.type)) {
      poruka('Slika mora biti JPG, PNG ili WebP.', true);
      polje.setCustomValidity(napomena.textContent);
      return;
    }
    if (fajl.size > NAJVISE_ULAZ_MB * 1024 * 1024) {
      poruka('Slika je prevelika – najviše ' + NAJVISE_ULAZ_MB + ' MB.', true);
      polje.setCustomValidity(napomena.textContent);
      return;
    }

    const adresa = URL.createObjectURL(fajl);
    const img = new Image();
    img.onload = function () {
      original = img;
      isecak.hidden = false;
      podesiVelicinu();
      osnovna = Math.max(strana / img.naturalWidth, strana / img.naturalHeight);
      zum = 1;
      uvecanje.value = '1';
      x = (strana - img.naturalWidth * osnovna) / 2;
      y = (strana - img.naturalHeight * osnovna) / 2;
      nacrtaj();
      osveziPregled();
      poruka('Izaberi deo slike, pa klikni „Postavi sliku“.', false);
    };
    img.onerror = function () {
      URL.revokeObjectURL(adresa);
      // Pregledač ne ume da prikaže sliku – šalje se fajl kakav jeste, uz staru proveru veličine
      if (fajl.size > najviseMb * 1024 * 1024) {
        poruka('Slika je prevelika – najviše ' + najviseMb + ' MB.', true);
        polje.setCustomValidity(napomena.textContent);
      }
    };
    img.src = adresa;
  });

  // Pomeranje mišem i prstom
  let vuce = null;
  platno.addEventListener('pointerdown', function (e) {
    if (!original) {
      return;
    }
    vuce = { x: e.clientX, y: e.clientY };
    platno.setPointerCapture(e.pointerId);
    platno.classList.add('is-dragging');
  });
  platno.addEventListener('pointermove', function (e) {
    if (!vuce) {
      return;
    }
    pomeri(e.clientX - vuce.x, e.clientY - vuce.y);
    vuce = { x: e.clientX, y: e.clientY };
  });
  function pusti() {
    if (vuce) {
      vuce = null;
      platno.classList.remove('is-dragging');
      osveziPregled();
    }
  }
  platno.addEventListener('pointerup', pusti);
  platno.addEventListener('pointercancel', pusti);

  // Uvećanje točkićem, klizačem i tasterima
  platno.addEventListener('wheel', function (e) {
    if (!original) {
      return;
    }
    e.preventDefault();
    const r = platno.getBoundingClientRect();
    postaviZum(zum * (e.deltaY < 0 ? 1.1 : 1 / 1.1), e.clientX - r.left, e.clientY - r.top);
  }, { passive: false });
  uvecanje.addEventListener('input', function () {
    if (original) {
      postaviZum(parseFloat(uvecanje.value));
    }
  });
  platno.addEventListener('keydown', function (e) {
    if (!original) {
      return;
    }
    const potezi = {
      ArrowLeft: [KORAK, 0], ArrowRight: [-KORAK, 0], ArrowUp: [0, KORAK], ArrowDown: [0, -KORAK]
    };
    if (potezi[e.key]) {
      e.preventDefault();
      pomeri(potezi[e.key][0], potezi[e.key][1]);
      osveziPregled();
    } else if (e.key === '+' || e.key === '=') {
      e.preventDefault();
      postaviZum(zum * 1.1);
    } else if (e.key === '-' || e.key === '−') {
      e.preventDefault();
      postaviZum(zum / 1.1);
    }
  });

  window.addEventListener('resize', function () {
    if (!original || isecak.hidden) {
      return;
    }
    const stara = strana;
    podesiVelicinu();
    const k = strana / stara;
    osnovna *= k;
    x *= k;
    y *= k;
    ogranici();
    nacrtaj();
  });

  // Slanje: isečak zamenjuje izabrani fajl
  forma.addEventListener('submit', function (e) {
    if (!original || saljeSe || typeof DataTransfer === 'undefined') {
      return;   // bez isečka se šalje izabrani fajl
    }
    e.preventDefault();
    saljeSe = true;
    napraviIsecak(IZLAZ).toBlob(function (blob) {
      if (!blob) {
        saljeSe = false;
        forma.submit();
        return;
      }
      const prenos = new DataTransfer();
      prenos.items.add(new File([blob], 'profilna.jpg', { type: 'image/jpeg' }));
      polje.files = prenos.files;
      forma.submit();
    }, 'image/jpeg', 0.9);
  });
})();
