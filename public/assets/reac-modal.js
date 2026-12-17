(function () {
  function ouvrir(boite) {
    if (!boite) { return; }
    if (typeof boite.showModal === 'function') {
      boite.showModal();
    } else {
      boite.setAttribute('open', 'open');
    }
  }

  var declencheurs = document.querySelectorAll('[data-dialog]');
  for (var i = 0; i < declencheurs.length; i++) {
    (function (bouton) {
      bouton.addEventListener('click', function () {
        ouvrir(document.getElementById(bouton.getAttribute('data-dialog')));
      });
    })(declencheurs[i]);
  }

  var apercus = document.querySelectorAll('[data-reac-open]');
  for (var j = 0; j < apercus.length; j++) {
    (function (bouton) {
      bouton.addEventListener('click', function () {
        var boite = document.getElementById('reac-apercu');
        if (!boite) { return; }
        var cadre = boite.querySelector('iframe');
        if (cadre && !cadre.getAttribute('src')) {
          cadre.setAttribute('src', 'index.php?pdf=' + encodeURIComponent(bouton.getAttribute('data-reac-open') || ''));
        }
        ouvrir(boite);
      });
    })(apercus[j]);
  }
})();
