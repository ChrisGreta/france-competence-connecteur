<?php
declare(strict_types=1);

/**
 * Suivi des taches : etat du deploiement git, fichiers installes et prochain
 * passage du cron de mise a jour (toutes les cinq minutes par defaut).
 * Lecture seule, aucun secret affiche.
 */
final class Suivi
{
    private const PERIODE_CRON = 300;

    private const FICHIERS = [
        'version.txt',
        'CHANGELOG.md',
        'public/index.php',
        'src/Etiquettes.php',
        'src/RncpXmlImporter.php',
        'bin/rncp.php',
        'schema/008_etiquettes.sql',
        'schema/009_volume.sql',
    ];

    public static function racine(): string
    {
        return dirname(__DIR__);
    }

    /** @return array{version: string, version_le: ?int, head: string, branche: string, dernier: ?int, prochain: ?int} */
    public static function etat(): array
    {
        $racine = self::racine();
        $versionFichier = $racine . '/version.txt';
        $version = is_file($versionFichier) ? trim((string) file_get_contents($versionFichier)) : 'absent';
        $versionLe = is_file($versionFichier) ? (int) filemtime($versionFichier) : null;

        $git = $racine . '/.git';
        $head = '';
        $branche = '';
        if (is_file($git . '/HEAD')) {
            $ref = trim((string) file_get_contents($git . '/HEAD'));
            if (str_starts_with($ref, 'ref: ')) {
                $branche = substr($ref, 5);
                $chemin = $git . '/' . $branche;
                if (is_file($chemin)) {
                    $head = trim((string) file_get_contents($chemin));
                } elseif (is_file($git . '/packed-refs')) {
                    foreach (explode("\n", (string) file_get_contents($git . '/packed-refs')) as $ligne) {
                        if (str_ends_with(trim($ligne), ' ' . $branche)) {
                            $head = substr(trim($ligne), 0, 40);
                        }
                    }
                }
            } else {
                $head = $ref;
            }
        }

        $dernier = null;
        foreach ([$git . '/FETCH_HEAD', $git . '/' . ($branche !== '' ? $branche : 'refs/heads/main'), $versionFichier] as $temoin) {
            if (is_file($temoin)) {
                $dernier = (int) filemtime($temoin);
                break;
            }
        }
        $prochain = $dernier === null ? null : $dernier + self::PERIODE_CRON;

        return [
            'version' => $version,
            'version_le' => $versionLe,
            'head' => $head,
            'branche' => $branche !== '' ? $branche : 'inconnue',
            'dernier' => $dernier,
            'prochain' => $prochain,
        ];
    }

    /** @return array<int, array{chemin: string, taille: ?int, le: ?int, empreinte: string}> */
    public static function fichiers(): array
    {
        $racine = self::racine();
        $liste = [];
        foreach (self::FICHIERS as $chemin) {
            $absolu = $racine . '/' . $chemin;
            $liste[] = [
                'chemin' => $chemin,
                'taille' => is_file($absolu) ? (int) filesize($absolu) : null,
                'le' => is_file($absolu) ? (int) filemtime($absolu) : null,
                'empreinte' => is_file($absolu) ? substr((string) hash_file('sha256', $absolu), 0, 12) : '',
            ];
        }
        return $liste;
    }

    public static function horodatage(?int $temps): string
    {
        return $temps === null ? 'inconnu' : date('d/m/Y H:i:s', $temps);
    }

    public static function echeance(?int $prochain): string
    {
        if ($prochain === null) {
            return 'inconnue';
        }
        $restant = $prochain - time();
        if ($restant <= 0) {
            return 'attendu depuis ' . self::minutes(-$restant) . ', le cron va passer';
        }
        return 'dans ' . self::minutes($restant);
    }

    private static function minutes(int $secondes): string
    {
        $minutes = intdiv($secondes, 60);
        $reste = $secondes % 60;
        if ($minutes === 0) {
            return $reste . ' s';
        }
        return $minutes . ' min ' . str_pad((string) $reste, 2, '0', STR_PAD_LEFT) . ' s';
    }

    public static function page(): void
    {
        $etat = self::etat();
        echo '<h2>Suivi des tâches</h2>';
        echo '<p class="muted">Le dépôt est mis à jour par une tâche cron de cinq minutes : '
            . 'le compte à rebours part de la dernière mise à jour constatée sur le disque.</p>';
        echo '<table><tbody>';
        echo '<tr><th style="width:280px">Version installée</th><td>' . View::e($etat['version'])
            . ' <span class="muted">(' . View::e(self::horodatage($etat['version_le'])) . ')</span></td></tr>';
        echo '<tr><th>Branche et commit</th><td>' . View::e($etat['branche'])
            . ($etat['head'] !== '' ? ' · ' . View::e(substr($etat['head'], 0, 10)) : ' · dépôt git non détecté') . '</td></tr>';
        echo '<tr><th>Dernière mise à jour</th><td>' . View::e(self::horodatage($etat['dernier'])) . '</td></tr>';
        echo '<tr><th>Prochain passage du cron</th><td>' . View::e(self::horodatage($etat['prochain']))
            . ' <span class="muted">(' . View::e(self::echeance($etat['prochain'])) . ')</span></td></tr>';
        echo '</tbody></table>';

        echo '<h3>Fichiers déployés</h3>';
        echo '<table><thead><tr><th>Fichier</th><th>Taille</th><th>Modifié</th><th>Empreinte</th></tr></thead><tbody>';
        foreach (self::fichiers() as $fichier) {
            echo '<tr><td>' . View::e($fichier['chemin']) . '</td><td>'
                . ($fichier['taille'] === null ? '<span class="tag ko">absent</span>' : number_format($fichier['taille'], 0, ',', ' ') . ' o')
                . '</td><td>' . View::e(self::horodatage($fichier['le'])) . '</td><td>'
                . View::e($fichier['empreinte']) . '</td></tr>';
        }
        echo '</tbody></table>';
        echo '<p class="muted">Après un passage réussi, la version et l empreinte de chaque fichier changent ; '
            . 'si elles restent identiques alors que le dépôt a bougé, la tâche cron ne s exécute pas.</p>';
    }
    /** Bandeau compact : version, commit et compte a rebours du prochain cron. */
    public static function carte(): void
    {
        $etat = self::etat();
        echo '<div class="card" style="display:flex;gap:1rem;align-items:center;flex-wrap:wrap;justify-content:space-between;margin-bottom:1rem">';
        echo '<div><div class="l">Déploiement</div><strong>version ' . View::e($etat['version']) . '</strong>'
            . ' <span class="muted">' . View::e($etat['branche'])
            . ($etat['head'] !== '' ? ' · ' . View::e(substr($etat['head'], 0, 10)) : '') . '</span></div>';
        echo '<div><div class="l">Prochain passage du cron</div><strong>' . View::e(self::echeance($etat['prochain'])) . '</strong>'
            . ' <span class="muted">' . View::e(self::horodatage($etat['prochain'])) . '</span></div>';
        echo '<a href="?p=deploiement">Détail du déploiement</a>';
        echo '</div>';
    }
}
