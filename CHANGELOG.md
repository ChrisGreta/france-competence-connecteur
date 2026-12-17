# Journal des versions

## 7.28 — 17/12/2026
- XML : empreinte `xml_hash` par fiche (champs, blocs, IDCC et partenaires compris) et
  par bloc. Une fiche dont l empreinte n a pas change n est plus reecrite ; le rapport
  distingue desormais fiches ecrites, inchangees et ignorees. Schema 006 : deux colonnes
  ajoutees automatiquement par install.php, script rejouable (colonne deja presente ignoree).
- `rncp:poursuite` sans `--limite` traite toute l archive en une seule execution, et
  enchainait jusqu ici le socle CSV puis rendait la main : les deux etapes se suivent
  maintenant dans le meme passage. Un seul cron quotidien a 4 h suffit.
- Le total affiche est le nombre reel de fiches de l archive, compte une fois puis
  memorise a cote du fichier (xml.total), au lieu du nombre de fiches lues dans la tranche,
  qui donnait un denominateur egal au numerateur plus un.
- Mails et journal : ligne « Tranche : fiches ..., inchangees ..., blocs ..., ignorees ... ».

## 7.9 à 7.27 — 16 et 17/12/2026
- Versions livrées au fil des échanges (fiche certification, bloc REAC, journal, mails,
  archives) sans entrée dans ce journal. Le détail figure dans les échanges ; le journal
  reprend ici à la 7.28.


## 7.8 — 16/12/2026
- REAC : le PDF est accepté en dépôt et converti sur le serveur, sans dépendance
  obligatoire. Chaîne de repli : pdftotext s il existe, puis Ghostscript, puis un
  extracteur PDF en PHP pur (src/PdfText.php) qui décode les polices ToUnicode et
  reconstruit les lignes par ordonnée.
- Nouveau public/diag.php : environnement, extensions, binaires de conversion détectés,
  dossier temporaire, connexion à la base, sans afficher aucun secret.


## 7.7 — 16/12/2026
- Fiche : les compétences collées dans un même paragraphe, sans retour à la ligne, sont
  désormais séparées devant chaque verbe à l infinitif commençant par une majuscule
  (Préparer, Organiser, Mettre). Les virgules et points de liaison sont retirés en tête et
  en fin de ligne.


## 7.6 — 16/12/2026
- Fiche : la liste des compétences d un bloc s affiche en liste numérotée, une compétence
  par ligne, ouverte par défaut avec son décompte, au lieu d un bloc de texte. Les puces et
  numérotations déjà présentes dans le texte sont retirées, les doublons écartés.
- View::liste() fournit ce découpage, réutilisable par le futur écran de sous-cartes.


## 7.5 — 16/12/2026
- Page Mise à jour : téléversement direct de l archive zip, en plus du téléchargement par
  URL. Le fichier est contrôlé (signature zip, 50 Mo maximum), enregistré dans
  tmp/updates/ avec son empreinte, puis présenté avant écriture. Aucune URL ni empreinte
  à saisir : le pare-feu de l hébergeur ne bloque plus rien.


## 7.4 — 16/12/2026
- Page Mise à jour : affiche la version en cours, la date d écriture de version.txt et le
  début du CHANGELOG.md installé, sans attendre le téléchargement d une archive.


## 7.3 — 16/12/2026
- Import XML : le fragment de chaque fiche est lu avec readOuterXML() puis chargé dans un
  DOMDocument propre, au lieu de XMLReader::expand() qui rendait un document nul sur
  l hebergement mutualisé. C était la cause de l erreur DOMXPath.
- Le message d échec porte la mention « [moteur XML 7.3] », ce qui permet de vérifier que
  le fichier déployé est bien celui-ci.


## 7.2 — 16/12/2026
- Mise à jour : accepte aussi le lien de partage (paramètre file= du fragment) en plus du
  lien direct, et refuse tout téléchargement qui n est pas une archive zip, avec un
  message explicite au lieu d une empreinte différente.


## 7.1 — 16/12/2026
- Import XML : le fragment renvoyé par XMLReader::expand() n a pas de document
  propriétaire, ce qui faisait échouer DOMXPath (« null given ») dès la première fiche.
  L expansion se fait désormais dans un DOMDocument dédié, avec reconstruction du noeud
  si le document reste absent.


## 7.0 — 16/12/2026
- Page « Mise à jour » : téléchargement d une archive par lien https, empreinte SHA-256
  obligatoire, aperçu du journal des versions et du README, liste des fichiers à
  remplacer, sauvegarde des anciens fichiers dans tmp/updates/ avant écriture.
- `version.txt` pour comparer la version installée et la version proposée.

## 6.0 — 16/12/2026
- Onglet Mail : état de mail(), destinataire effectif, origine de l adresse, expéditeur,
  mode, et envoi d un message de test immédiat.

## 5.9 — 16/12/2026
- Résumé du cron adressé par défaut à security.operator_email quand cron.to est vide.
- Adresse invalide signalée dans cron.log au lieu d un silence.

## 5.8 — 16/12/2026
- Résumé d exécution du cron par mail : sujet avec état et position, corps avec les
  lignes du passage et le lien vers le Journal ; modes toujours, erreurs, fin.

## 5.7 — 16/12/2026
- Onglet Journal : 200 à 20 000 dernières lignes de tmp/cron.log, filtre libre, export.
- Archives séparées en socle CSV et complément XML ; le téléchargement XML fonctionne
  (le motif acceptait pas les points du nom export-fiches-rncp-vX.Y-DATE.zip).

## 5.6 — 16/12/2026
- Schémas 004 et 005 : plus de collation imposée, la clé étrangère vers rncp_certification
  passe sur une base dont la collation diffère.

## 5.4 — 16/12/2026
- Commande rncp:poursuite : socle CSV puis complément XML par tranches reprenables,
  curseur audit_curseur, verrou anti-chevauchement, archive décompressée une seule fois.
