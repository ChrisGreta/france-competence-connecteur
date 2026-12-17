<?php
declare(strict_types=1);

/**
 * Diagnostic affiche dans le backoffice : environnement, extensions, binaires de
 * conversion PDF, dossier temporaire, configuration et base. Aucun secret n est
 * affiche ; seuls le nom de la base, l hote et le chemin temporaire le sont.
 */
final class Diag
{
    public static function page(array $config): void
    {
        echo '<h1>Diagnostic</h1>';
        echo '<p class="muted">Environnement, extensions, convertisseurs PDF, dossier temporaire et base. '
            . 'Aucun secret n est affiche.</p>';
        Suivi::page();

        foreach (self::sections($config) as $section) {
            echo '<h2>' . View::e($section['titre']) . '</h2><table><tbody>';
            foreach ($section['lignes'] as $ligne) {
                $etat = (string) ($ligne['etat'] ?? '');
                $tag = '';
                if ($etat === 'ok') {
                    $tag = ' <span class="tag ok">OK</span>';
                } elseif ($etat === 'warn') {
                    $tag = ' <span class="tag warn">a verifier</span>';
                } elseif ($etat === 'ko') {
                    $tag = ' <span class="tag ko">echec</span>';
                }
                echo '<tr><th style="width:280px">' . View::e($ligne['libelle']) . '</th><td>'
                    . View::e($ligne['valeur']) . $tag . '</td></tr>';
            }
            echo '</tbody></table>';
        }
    }

    /** @return array<int, array{titre: string, lignes: array<int, array{libelle: string, valeur: string, etat?: string}>}> */
    public static function sections(array $config): array
    {
        $racine = dirname(__DIR__);
        $sections = [];

        $version = trim((string) @file_get_contents($racine . '/version.txt'));
        $env = [];
        $env[] = ['libelle' => 'Version installee', 'valeur' => $version !== '' ? $version : 'inconnue', 'etat' => 'ok'];
        $env[] = ['libelle' => 'PHP', 'valeur' => PHP_VERSION . ' (' . PHP_SAPI . ')',
            'etat' => version_compare(PHP_VERSION, '8.1', '>=') ? 'ok' : 'ko'];
        $env[] = ['libelle' => 'Serveur', 'valeur' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? 'inconnu')];
        $env[] = ['libelle' => 'Date du serveur', 'valeur' => date_default_timezone_get() . ' - ' . date('Y-m-d H:i:s')];
        $sections[] = ['titre' => 'Environnement', 'lignes' => $env];

        $ext = [];
        foreach (['pdo_mysql', 'mbstring', 'iconv', 'zip', 'zlib', 'session', 'json', 'dom', 'xmlreader', 'curl'] as $extension) {
            $presente = extension_loaded($extension);
            $ext[] = ['libelle' => $extension, 'valeur' => $presente ? 'presente' : 'absente', 'etat' => $presente ? 'ok' : 'ko'];
        }
        $desactivees = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $execPossible = function_exists('exec') && !in_array('exec', $desactivees, true);
        $ext[] = ['libelle' => 'exec()', 'valeur' => $execPossible ? 'disponible' : 'desactivee', 'etat' => $execPossible ? 'ok' : 'warn'];
        $ext[] = ['libelle' => 'Limite de televersement', 'valeur' => ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size')];
        $ext[] = ['libelle' => 'Memoire par requete', 'valeur' => (string) ini_get('memory_limit')];
        $sections[] = ['titre' => 'Extensions et limites', 'lignes' => $ext];

        $pdf = [];
        $voie = false;
        foreach (['pdftotext' => 'pdftotext', 'gs' => 'Ghostscript', 'mutool' => 'MuPDF', 'qpdf' => 'qpdf'] as $binaire => $libelle) {
            $chemin = '';
            if ($execPossible) {
                $sortie = [];
                $code = 1;
                @exec('command -v ' . $binaire . ' 2>/dev/null', $sortie, $code);
                if ($code === 0 && $sortie !== []) {
                    $chemin = trim((string) $sortie[0]);
                }
            }
            if ($chemin !== '') {
                $voie = true;
            }
            $pdf[] = ['libelle' => $libelle, 'valeur' => $chemin !== '' ? $chemin : 'absent', 'etat' => $chemin !== '' ? 'ok' : 'warn'];
        }
        $extracteur = is_file($racine . '/src/PdfText.php');
        $pdf[] = ['libelle' => 'Extracteur PHP', 'valeur' => $extracteur ? 'present (src/PdfText.php)' : 'absent', 'etat' => $extracteur ? 'ok' : 'ko'];
        $pdf[] = ['libelle' => 'Voie retenue', 'valeur' => $voie || $extracteur
            ? 'conversion possible sur le serveur'
            : 'aucune conversion possible : deposer le texte (.txt)', 'etat' => $voie || $extracteur ? 'ok' : 'ko'];
        $sections[] = ['titre' => 'Convertisseurs PDF', 'lignes' => $pdf];

        $tmpChemin = (string) ($config['paths']['tmp'] ?? ($racine . '/tmp'));
        $tmp = [];
        $tmp[] = ['libelle' => 'Dossier temporaire', 'valeur' => $tmpChemin];
        $existe = is_dir($tmpChemin);
        $tmp[] = ['libelle' => 'Existe', 'valeur' => $existe ? 'oui' : 'non', 'etat' => $existe ? 'ok' : 'ko'];
        $ecriture = false;
        if ($existe) {
            $sonde = rtrim($tmpChemin, '/') . '/.diag-' . bin2hex(random_bytes(4));
            if (@file_put_contents($sonde, 'ok') !== false) {
                $ecriture = true;
                @unlink($sonde);
            }
        }
        $tmp[] = ['libelle' => 'Ecriture', 'valeur' => $ecriture ? 'OK' : 'echec', 'etat' => $ecriture ? 'ok' : 'ko'];
        $cronLog = rtrim($tmpChemin, '/') . '/cron.log';
        $tmp[] = ['libelle' => 'Journal du cron', 'valeur' => is_file($cronLog)
            ? number_format((int) filesize($cronLog) / 1024, 0, ',', ' ') . ' Ko, derniere ecriture le ' . date('Y-m-d H:i:s', (int) filemtime($cronLog))
            : 'absent'];
        $verrou = rtrim($tmpChemin, '/') . '/cron.lock';
        $tmp[] = ['libelle' => 'Verrou de cron', 'valeur' => is_file($verrou) ? 'present : passage en cours ou interrompu' : 'absent'];
        $reac = glob(rtrim($tmpChemin, '/') . '/RNCP*', GLOB_ONLYDIR) ?: [];
        $tmp[] = ['libelle' => 'Documents REAC stockes', 'valeur' => count($reac) . ' dossier(s) RNCP'];
        $sections[] = ['titre' => 'Dossier temporaire', 'lignes' => $tmp];

        $conf = [];
        $configPresente = is_file($racine . '/config.php');
        $conf[] = ['libelle' => 'config.php', 'valeur' => $configPresente ? 'present' : 'absent', 'etat' => $configPresente ? 'ok' : 'ko'];
        $conf[] = ['libelle' => 'Base visee', 'valeur' => (string) ($config['db']['name'] ?? '?') . ' sur ' . (string) ($config['db']['host'] ?? '?')];
        $cle = (string) ($config['security']['secret_key'] ?? '');
        $conf[] = ['libelle' => 'Cle du backoffice', 'valeur' => $cle !== '' ? 'definie' : 'absente', 'etat' => $cle !== '' ? 'ok' : 'ko'];
        $to = (string) ($config['cron']['to'] ?? '');
        $conf[] = ['libelle' => 'Destinataire des mails', 'valeur' => $to !== '' ? $to : (string) ($config['security']['operator_email'] ?? '?')];
        $sections[] = ['titre' => 'Configuration', 'lignes' => $conf];

        $base = [];
        try {
            $pdo = Db::pdo($config['db']);
            $nombre = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
            $base[] = ['libelle' => 'Connexion', 'valeur' => 'OK, ' . $nombre . ' table(s)', 'etat' => 'ok'];
            $schema = true;
            foreach (['rncp_certification', 'rncp_bloc'] as $table) {
                $stmt = $pdo->prepare('SHOW COLUMNS FROM ' . $table . " LIKE 'xml_hash'");
                $stmt->execute();
                if ($stmt->fetch() === false) {
                    $schema = false;
                }
            }
            $base[] = ['libelle' => 'Schema 006 (xml_hash)', 'valeur' => $schema ? 'applique' : 'manquant : ouvrir install.php une fois',
                'etat' => $schema ? 'ok' : 'ko'];
            $statutLien = false;
            try {
                $stmt = $pdo->query("SHOW COLUMNS FROM reac_lien LIKE 'statut'");
                $statutLien = $stmt !== false && $stmt->fetch() !== false;
            } catch (Throwable) {
                $statutLien = false;
            }
            $base[] = ['libelle' => 'Schema 007 (statut des liens)', 'valeur' => $statutLien ? 'applique' : 'manquant : ouvrir install.php une fois',
                'etat' => $statutLien ? 'ok' : 'ko'];
            $compte = (int) $pdo->query('SELECT COUNT(*) FROM rncp_certification')->fetchColumn();
            $base[] = ['libelle' => 'Certifications en base', 'valeur' => number_format($compte, 0, ',', ' ')];
            try {
                $etat = $pdo->query("SELECT position, total, fini, maj FROM audit_curseur WHERE source = 'rncp_xml'")->fetch();
                $base[] = ['libelle' => 'Curseur XML', 'valeur' => is_array($etat)
                    ? $etat['position'] . ' / ' . $etat['total'] . ((int) $etat['fini'] === 1 ? ', termine' : ', en cours') . ' - ' . $etat['maj']
                    : 'aucun passage enregistre'];
            } catch (Throwable $e) {
                $base[] = ['libelle' => 'Curseur XML', 'valeur' => 'table audit_curseur absente'];
            }
            try {
                $ligne = $pdo->query('SELECT source_kind, started_at, status FROM audit_import ORDER BY id DESC LIMIT 1')->fetch();
                $base[] = ['libelle' => 'Dernier import', 'valeur' => is_array($ligne)
                    ? $ligne['source_kind'] . ' - ' . $ligne['started_at'] . ' - ' . $ligne['status']
                    : 'aucun'];
            } catch (Throwable $e) {
                $base[] = ['libelle' => 'Dernier import', 'valeur' => 'table audit_import absente'];
            }
        } catch (Throwable $e) {
            $base[] = ['libelle' => 'Connexion', 'valeur' => 'echec : ' . $e->getMessage(), 'etat' => 'ko'];
        }
        $sections[] = ['titre' => 'Base de donnees', 'lignes' => $base];

        return $sections;
    }
}
