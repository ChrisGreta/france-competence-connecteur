<?php
declare(strict_types=1);
/**
 * Onglet « Documents » : bibliothèque des PDF officiels, rangés par source
 * (RNCP / programme du cycle 4) puis par matière.
 * Inclus depuis index.php ; $config et $page sont déjà définis.
 */

$docLignes = [];
$docErreur = '';
$docSource = (string) ($_GET['src'] ?? '');

try {
    $docPdo = Db::pdo($config['db']);
    $stmtDocs = $docPdo->query(
        'SELECT source, groupe, ordre_groupe, code, titre, reference, date_publication, '
        . 'url_officielle, fichier, file_sha256, statut, niveau_application, document_id, numero_fiche '
        . 'FROM doc_v_catalogue'
    );
    $docLignes = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
    $stmtDocs->closeCursor();
} catch (Throwable $docException) {
    $docErreur = $docException->getMessage();
}

$docAvis = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && (string) ($_POST['action'] ?? '') === 'doc_texte') {
    $docCode = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_POST['code'] ?? ''));
    try {
        if (!isset($auth) || !$auth->checkCsrf(isset($_POST['csrf']) ? (string) $_POST['csrf'] : null)) {
            throw new RuntimeException('Jeton de formulaire invalide.');
        }
        if ($docCode === '') {
            throw new RuntimeException('Document inconnu.');
        }
        $docFichier = $_FILES['texte'] ?? null;
        if (!is_array($docFichier) || (int) ($docFichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Aucun fichier reçu.');
        }
        $docNomFichier = strtolower((string) $docFichier['name']);
        $docTmp = (string) $docFichier['tmp_name'];
        if (str_ends_with($docNomFichier, '.txt')) {
            $docTexte = (string) file_get_contents($docTmp);
        } elseif (str_ends_with($docNomFichier, '.pdf')) {
            $docTexte = docTexteDepuisPdf($docTmp);
            if (trim($docTexte) === '') {
                throw new RuntimeException('Aucun texte extrait de ce PDF : il est probablement scanné. Déposez la version .txt produite par pdftotext -layout.');
            }
        } else {
            throw new RuntimeException('Formats acceptés : PDF ou TXT.');
        }
        if (trim($docTexte) === '') {
            throw new RuntimeException('Le fichier est vide.');
        }
        $docDossier = dirname(__DIR__) . '/tmp/docs';
        if (!is_dir($docDossier) && !mkdir($docDossier, 0775, true) && !is_dir($docDossier)) {
            throw new RuntimeException('Dossier tmp/docs impossible à créer.');
        }
        file_put_contents($docDossier . '/' . $docCode . '.txt', $docTexte);
        $docMaj = $docPdo->prepare('UPDATE doc_document SET fichier = ?, file_sha256 = ?, statut = ? WHERE code = ?');
        $docMaj->execute(['docs/' . $docCode . '.txt', hash('sha256', $docTexte), 'brut', $docCode]);
        $docAvis = 'Texte enregistré pour ' . $docCode . ' : contenu stocké, pas encore découpé en compétences.';
        $docLignes = [];
        $stmtDocs = $docPdo->query(
            'SELECT source, groupe, ordre_groupe, code, titre, reference, date_publication, '
            . 'url_officielle, fichier, file_sha256, statut, niveau_application, document_id, numero_fiche '
            . 'FROM doc_v_catalogue'
        );
        $docLignes = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
        $stmtDocs->closeCursor();
    } catch (Throwable $e) {
        $docAvis = 'Chargement refusé : ' . $e->getMessage();
    }
}

$docLibelles = [
    'education_nationale' => 'Programme du cycle 4',
    'rncp' => 'RNCP',
];
$docStatuts = [
    'annonce' => ['contenu non chargé', 'warn'],
    'brut' => ['texte extrait, non découpé', 'warn'],
    'parse' => ['contenu parsé', 'ok'],
    'partiel' => ['parsé en partie', 'warn'],
    'erreur' => ['parsing en échec', 'ko'],
];

echo '<style>'
    . '.doc-onglets{display:flex;flex-wrap:wrap;gap:.4rem;margin:1rem 0 1.4rem}'
    . '.doc-onglets a{padding:.4rem .75rem;border-radius:6px;text-decoration:none;background:#eef3f8;color:#14304a;font-size:14px}'
    . '.doc-onglets a.on{background:#14304a;color:#fff;font-weight:600}'
    . '.doc-titre-source{margin:1.6rem 0 .8rem}'
    . '.doc-compte{display:block;font-weight:400;font-size:13px;color:#5b6b7c;margin-top:.15rem}'
    . '.doc-groupe{background:#fff;border:1px solid #dfe6ee;border-radius:8px;margin:0 0 1rem;overflow:hidden}'
    . '.doc-groupe h3{margin:0;padding:.7rem .9rem;background:#f4f7fb;border-bottom:1px solid #e6ecf3;font-size:15px}'
    . '.doc-item{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.4rem .9rem;padding:.85rem .9rem;border-top:1px solid #eef2f6}'
    . '.doc-item:first-of-type{border-top:0}'
    . '.doc-nom{font-weight:600;font-size:14px;line-height:1.35;margin:0}'
    . '.doc-meta{color:#5b6b7c;font-size:12.5px;line-height:1.45;margin:.2rem 0 0}'
    . '.doc-actions{display:flex;flex-direction:column;align-items:flex-end;gap:.35rem;white-space:nowrap}'
    . '@media(max-width:640px){.doc-item{grid-template-columns:1fr}.doc-actions{flex-direction:row;align-items:center;justify-content:space-between;width:100%;white-space:normal}.doc-titre-source{font-size:18px}}'
    . '</style>';

echo '<h1>Documents</h1>';
echo '<p class="muted">Les PDF officiels disponibles dans le buffer, rangés par source puis par matière. '
    . 'Un même texte peut couvrir plusieurs matières : il apparaît alors sous chacune d elles, sans être dupliqué.</p>';

if ($docAvis !== '') {
    echo '<p class="' . (str_starts_with($docAvis, 'Texte enregistré') ? 'ok' : 'err') . '">' . View::e($docAvis) . '</p>';
}
if ($docErreur !== '') {
    echo '<div class="err">La bibliothèque documentaire n est pas encore installée : '
        . 'lancer <a href="?p=maj">Mise à jour</a> pour appliquer les scripts 010 à 012 '
        . '(détail technique : ' . View::e($docErreur) . ').</div>';
    return;
}

/* Sélecteur de source */
echo '<div class="doc-onglets">';
$docChoix = ['' => 'Tout'] + $docLibelles;
foreach ($docChoix as $docCle => $docTexte) {
    $docActif = $docSource === $docCle;
    $docLien = '?p=documents' . ($docCle !== '' ? '&amp;src=' . urlencode($docCle) : '');
    echo '<a href="' . $docLien . '"' . ($docActif ? ' class="on"' : '') . '>' . View::e($docTexte) . '</a>';
}
echo '</div>';

/* Regroupement source -> matière ou fiche */
$docArbre = [];
foreach ($docLignes as $docLigne) {
    $docSrc = (string) $docLigne['source'];
    if ($docSource !== '' && $docSource !== $docSrc) {
        continue;
    }
    $docGroupe = (string) $docLigne['groupe'];
    $docArbre[$docSrc][$docGroupe]['ordre'] = (int) $docLigne['ordre_groupe'];
    $docArbre[$docSrc][$docGroupe]['lignes'][] = $docLigne;
}

if ($docArbre === []) {
    echo '<p class="muted">Aucun document référencé pour cette source.</p>';
    return;
}

foreach ($docLibelles as $docCle => $docTexte) {
    if (!isset($docArbre[$docCle])) {
        continue;
    }
    $docGroupes = $docArbre[$docCle];
    uasort($docGroupes, static function (array $a, array $b): int {
        return [$a['ordre'], count($a['lignes'])] <=> [$b['ordre'], count($b['lignes'])];
    });
    $docTotal = 0;
    foreach ($docGroupes as $docBloc) {
        $docTotal += count($docBloc['lignes']);
    }
    echo '<h2 class="doc-titre-source">' . View::e($docTexte)
        . '<span class="doc-compte">' . (int) $docTotal . ' document(s) · ' . count($docGroupes) . ' matière(s)</span></h2>';

    foreach ($docGroupes as $docMatiere => $docBloc) {
        echo '<section class="doc-groupe">';
        echo '<h3>' . View::e($docMatiere) . '</h3>';
        foreach ($docBloc['lignes'] as $docDoc) {
            $docEtat = $docStatuts[(string) $docDoc['statut']] ?? [(string) $docDoc['statut'], 'warn'];
            $docDate = (string) ($docDoc['date_publication'] ?? '');
            $docMeta = [];
            if ((string) ($docDoc['reference'] ?? '') !== '') {
                $docMeta[] = (string) $docDoc['reference'];
            }
            if ($docDate !== '') {
                $docMeta[] = 'Publié le ' . $docDate;
            }
            if ((string) ($docDoc['niveau_application'] ?? '') !== '') {
                $docMeta[] = (string) $docDoc['niveau_application'];
            }
            $docMeta[] = (string) $docDoc['code'];
            echo '<article class="doc-item">';
            echo '<div><p class="doc-nom">' . View::e((string) $docDoc['titre']) . '</p>'
                . '<p class="doc-meta">' . View::e(implode(' · ', $docMeta)) . '</p></div>';
            echo '<div class="doc-actions"><span class="tag ' . View::e($docEtat[1]) . '">' . View::e($docEtat[0]) . '</span>';
            if (!empty($docDoc['url_officielle'])) {
                echo '<a href="' . View::e((string) $docDoc['url_officielle']) . '" target="_blank" rel="noopener">Télécharger le PDF</a>';
            } elseif (!empty($docDoc['fichier'])) {
                echo '<span class="muted">déposé : ' . View::e((string) $docDoc['fichier']) . '</span>';
            } else {
                echo '<span class="muted">aucun fichier</span>';
            }
            echo '</div>';
            echo '<form method="post" enctype="multipart/form-data" action="?p=documents" style="display:flex;gap:.4rem;align-items:center;flex-wrap:wrap;margin:.45rem 0 0">'
                . View::csrfField($csrf)
                . '<input type="hidden" name="action" value="doc_texte">'
                . '<input type="hidden" name="code" value="' . View::e((string) $docDoc['code']) . '">'
                . '<input type="file" name="texte" accept=".pdf,.txt" required style="font-size:12px">'
                . '<button type="submit" class="small" style="background:#fff;color:#14304a;border:1px solid #c7d3e0;border-radius:4px;padding:.3rem .7rem;font-size:13px;cursor:pointer">Charger le programme</button></form>';
            $docCharge = in_array((string) $docDoc['statut'], ['parse', 'partiel'], true);
            echo '<p class="doc-meta" style="margin:.35rem 0 0">' . ($docCharge
                ? 'Contenu chargé et découpé : ce texte alimente les compétences des certifications rattachées.'
                : 'Texte non chargé : le PDF est référencé, mais son contenu n a pas encore été extrait ni découpé.') . '</p>';
            echo '</article>';
        }
        echo '</section>';
    }
}

/**
 * Texte d'un PDF : pdftotext, puis Ghostscript, puis l'extracteur PHP.
 * Même chaîne de repli que l'import REAC, sans dépendance obligatoire.
 */
function docTexteDepuisPdf(string $chemin): string
{
    $cible = sys_get_temp_dir() . '/doc-' . bin2hex(random_bytes(4)) . '.txt';
    foreach (['pdftotext' => 'pdftotext -layout ', 'gs' => 'gs -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -sOutputFile='] as $binaire => $gabarit) {
        $present = $binaire === 'pdftotext' ? ReacImporter::pdftotextDisponible() : ReacImporter::ghostscriptDisponible();
        if (!$present) {
            continue;
        }
        @unlink($cible);
        $commande = $binaire === 'pdftotext'
            ? $gabarit . escapeshellarg($chemin) . ' ' . escapeshellarg($cible) . ' 2>&1'
            : $gabarit . escapeshellarg($cible) . ' ' . escapeshellarg($chemin) . ' 2>&1';
        @exec($commande);
        if (is_file($cible)) {
            $texte = (string) file_get_contents($cible);
            @unlink($cible);
            if (trim($texte) !== '') {
                return $texte;
            }
        }
    }
    if (class_exists('PdfText')) {
        return PdfText::extraire($chemin);
    }
    return '';
}
