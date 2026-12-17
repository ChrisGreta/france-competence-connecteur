(function () {
  if (!window.pdfjsLib) { return; }
  pdfjsLib.GlobalWorkerOptions.workerSrc = 'assets/pdf.worker.min.js';

  function textePage(contenu) {
    var lignes = {}, ordre = [];
    contenu.items.forEach(function (item) {
      if (!item.str || !item.str.trim()) { return; }
      var y = Math.round(item.transform[5] * 2) / 2;
      if (!lignes[y]) { lignes[y] = []; ordre.push(y); }
      lignes[y].push({ x: item.transform[4], s: item.str });
    });
    ordre.sort(function (a, b) { return b - a; });
    return ordre.map(function (y) {
      return lignes[y].sort(function (a, b) { return a.x - b.x; })
        .map(function (o) { return o.s; }).join(' ')
        .replace(/\u00a0/g, ' ').replace(/[ \t]+/g, ' ').trim();
    }).filter(function (l) { return l !== ''; }).join('\n');
  }

  var formulaires = document.querySelectorAll('form');
  for (var i = 0; i < formulaires.length; i++) {
    (function (formulaire) {
      var entree = formulaire.querySelector('input[type=file][name=reac]');
      if (!entree) { return; }
      var etat = document.createElement('p');
      etat.className = 'muted';
      etat.style.margin = '.4rem 0 0';
      formulaire.appendChild(etat);

      formulaire.addEventListener('submit', function (ev) {
        var fichier = entree.files && entree.files[0];
        if (!fichier || !/\.pdf$/i.test(fichier.name)) { return; }
        if (formulaire.querySelector('textarea[name=reac_texte]')) { return; }
        ev.preventDefault();
        etat.textContent = 'Lecture du PDF et extraction du texte dans le navigateur…';
        var champ = document.createElement('textarea');
        champ.name = 'reac_texte';
        champ.hidden = true;
        formulaire.appendChild(champ);

        var lecteur = new FileReader();
        lecteur.onload = function () {
          pdfjsLib.getDocument({ data: new Uint8Array(lecteur.result) }).promise
            .then(function (doc) {
              var pages = [];
              var suite = Promise.resolve();
              for (var p = 1; p <= doc.numPages; p++) {
                (function (numero) {
                  suite = suite.then(function () {
                    return doc.getPage(numero).then(function (page) {
                      return page.getTextContent();
                    }).then(function (contenu) {
                      pages.push(textePage(contenu));
                      etat.textContent = 'Extraction : page ' + numero + ' sur ' + doc.numPages + '…';
                    });
                  });
                })(p);
              }
              return suite.then(function () {
                champ.value = pages.join('\n\n');
                etat.textContent = 'Texte extrait (' + champ.value.length + ' caractères). Envoi au serveur…';
                HTMLFormElement.prototype.submit.call(formulaire);
              });
            })
            .catch(function (e) {
              etat.textContent = 'Extraction impossible : ' + (e && e.message ? e.message : e);
              formulaire.removeChild(champ);
            });
        };
        lecteur.onerror = function () {
          etat.textContent = 'Fichier illisible par le navigateur.';
          formulaire.removeChild(champ);
        };
        lecteur.readAsArrayBuffer(fichier);
      });
    })(formulaires[i]);
  }
})();
