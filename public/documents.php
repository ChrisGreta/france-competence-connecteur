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
    $docLignes = $docPdo->query(
        'SELECT source, groupe, ordre_groupe, code, titre, reference, date_publication, '
        . 'url_officielle, fichier, file_sha256, statut, niveau_application, document_id, numero_fiche '
        . 'FROM doc_v_catalogue'
    )->fetchAll(PDO::FETCH_ASSOC);
} catch (Throwable $docException) {
    $docErreur = $docException->getMessage();
}

$docLibelles = [
    'education_nationale' => 'Programme du cycle 4',
    'rncp' => 'RNCP',
];
$docStatuts = [
    'annonce' => ['à récupérer', 'warn'],
    'brut' => ['PDF déposé', 'ok'],
    'parse' => ['parsé', 'ok'],
    'partiel' => ['parsé partiellement', 'warn'],
    'erreur' => ['erreur', 'ko'],
];

echo '<h1>Documents</h1>';
echo '<p class="muted">Les PDF officiels disponibles dans le buffer, rangés par source puis par matière. '
    . 'Un même texte peut couvrir plusieurs matières : il apparaît alors sous chacune d elles, sans être dupliqué.</p>';

if ($docErreur !== '') {
    echo '<div class="err">La bibliothèque documentaire n est pas encore installée : '
        . 'lancer <a href="?p=maj">Mise à jour</a> pour appliquer les scripts 010 à 012 '
        . '(détail technique : ' . View::e($docErreur) . ').</div>';
    return;
}

/* Sélecteur de source */
echo '<div class="doc-sources" style="display:flex;gap:.4rem;flex-wrap:wrap;margin:1rem 0 1.4rem">';
$docChoix = ['' => 'Tout'] + $docLibelles;
foreach ($docChoix as $docCle => $docTexte) {
    $docActif = $docSource === $docCle;
    $docLien = '?p=documents' . ($docCle !== '' ? '&amp;src=' . urlencode($docCle) : '');
    echo '<a href="' . $docLien . '" style="padding:.4rem .75rem;border-radius:6px;text-decoration:none;'
        . ($docActif ? 'background:#14304a;color:#fff;font-weight:600' : 'background:#eef3f8;color:#14304a')
        . '">' . View::e($docTexte) . '</a>';
}
echo '</div>';

/* Regroupement source -> groupe (matière ou fiche) */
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
    echo '<h2 style="margin-top:1.6rem">' . View::e($docTexte)
        . ' <span class="muted" style="font-weight:400;font-size:14px">(' . (int) $docTotal . ' document(s), '
        . count($docGroupes) . ' matière(s))</span></h2>';

    foreach ($docGroupes as $docMatiere => $docBloc) {
        echo '<div class="card" style="margin-bottom:1rem">';
        echo '<h3 style="margin:.2rem 0 .7rem">' . View::e($docMatiere) . '</h3>';
        echo '<table style="box-shadow:none"><thead><tr><th>Document</th><th>Texte officiel</th>'
            . '<th>Niveau</th><th>État</th><th>PDF</th></tr></thead><tbody>';
        foreach ($docBloc['lignes'] as $docDoc) {
            $docEtat = $docStatuts[(string) $docDoc['statut']] ?? [(string) $docDoc['statut'], 'warn'];
            $docDate = (string) ($docDoc['date_publication'] ?? '');
            echo '<tr>';
            echo '<td><strong>' . View::e((string) $docDoc['titre']) . '</strong>'
                . '<br><span class="muted">' . View::e((string) $docDoc['code'])
                . ($docDoc['file_sha256'] !== null && $docDoc['file_sha256'] !== ''
                    ? ' — empreinte ' . View::e(substr((string) $docDoc['file_sha256'], 0, 12))
                    : '')
                . '</span></td>';
            echo '<td>' . View::e((string) ($docDoc['reference'] ?? ''))
                . ($docDate !== '' ? '<br><span class="muted">' . View::e($docDate) . '</span>' : '') . '</td>';
            echo '<td>' . View::e((string) ($docDoc['niveau_application'] ?? '')) . '</td>';
            echo '<td><span class="tag ' . View::e($docEtat[1]) . '">' . View::e($docEtat[0]) . '</span></td>';
            if (!empty($docDoc['url_officielle'])) {
                echo '<td><a href="' . View::e((string) $docDoc['url_officielle'])
                    . '" target="_blank" rel="noopener">Télécharger</a>'
                    . (!empty($docDoc['fichier']) ? '<br><span class="muted">déposé</span>' : '') . '</td>';
            } else {
                echo '<td class="muted">' . (!empty($docDoc['fichier'])
                    ? 'déposé : ' . View::e((string) $docDoc['fichier']) : 'aucun fichier') . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
    }
}
