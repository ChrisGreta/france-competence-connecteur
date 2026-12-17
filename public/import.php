<?php
declare(strict_types=1);

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $file = $root . '/src/' . $class . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$configFile = $root . '/config.php';
if (!is_file($configFile)) {
    http_response_code(500);
    exit('config.php absent.');
}
$config = require $configFile;
$key = (string) ($config['security']['secret_key'] ?? '');
$configured = strlen($key) >= 16 && !preg_match('/(changeme|a-changer|change-me)/i', $key);

$auth = new Auth($config);
$auth->start();
$sessionActive = $auth->check();
$parSession = $sessionActive && $auth->checkCsrf(isset($_POST['csrf']) ? (string) $_POST['csrf'] : null);
$parCle = $configured && $_SERVER['REQUEST_METHOD'] === 'POST'
    && hash_equals($key, (string) ($_POST['key'] ?? ''));
$autorise = $parCle || $parSession;

if (!$autorise) {
    View::header('Import RNCP', false);
    echo '<div class="login" style="max-width:580px"><h1>Import du RNCP</h1>';
    if (!$configured) {
        echo '<div class="err">Renseigner security.secret_key dans config.php.</div>';
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        echo '<div class="err">Clé refusée.</div>';
    }
    echo '<p class="muted">Deux étapes séparées, pour ne pas surcharger le serveur : le CSV pose le socle '
        . '(fiches, blocs, nomenclatures), l XML complète ensuite (activités, capacités, prérequis, IDCC).</p>';
    echo '<form method="post">';
    if ($sessionActive) {
        echo $auth->csrfTokenField();
    } else {
        echo '<input type="password" name="key" autocomplete="off" style="width:100%;box-sizing:border-box;margin-bottom:.6rem">';
    }
    echo '<label style="display:block;margin-bottom:.3rem;font-size:14px"><input type="radio" name="etape" value="csv" checked> Étape 1 — importer le CSV (socle)</label>';
    echo '<label style="display:block;margin-bottom:.3rem;font-size:14px"><input type="radio" name="etape" value="xml"> Étape 2 — compléter par l XML</label>';
    echo '<label style="display:block;margin-bottom:.6rem;font-size:14px"><input type="checkbox" name="download_only" value="1"> télécharger seulement, sans charger en base</label>';
    echo '<button type="submit" style="width:100%">Lancer cette étape</button></form>';
    echo '<p class="muted">Chaque étape dure quelques minutes. L XML ne crée aucune fiche : il complète celles du CSV.</p></div>';
    View::footer();
    exit;
}

@set_time_limit(0);
@ini_set('memory_limit', '512M');
ignore_user_abort(true);
while (ob_get_level() > 0) {
    ob_end_flush();
}

$etape = (string) ($_POST['etape'] ?? 'csv') === 'xml' ? 'xml' : 'csv';
$telechargerSeul = isset($_POST['download_only']) && $_POST['download_only'] === '1';

header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Import RNCP</title>';
echo '<style>body{font-family:ui-monospace,Menlo,monospace;background:#101820;color:#dfe8f0;padding:1.4rem;font-size:13px}'
    . 'h1{font-family:system-ui,sans-serif;font-size:17px}a{color:#8fc4ef}.ok{color:#7fd39a}.ko{color:#f08a8a}</style></head><body>';
echo '<h1>Import du RNCP — ' . ($etape === 'xml' ? 'complément XML' : 'socle CSV') . '</h1><pre>';

function say(string $message, bool $error = false): void
{
    echo ($error ? '<span class="ko">' : '') . htmlspecialchars($message, ENT_QUOTES, 'UTF-8') . ($error ? '</span>' : '') . "\n";
    @flush();
}

$lockPath = rtrim((string) $config['paths']['tmp'], '/') . '/import.lock';
if (!is_dir(dirname($lockPath))) {
    @mkdir(dirname($lockPath), 0775, true);
}
$lock = @fopen($lockPath, 'c');
if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
    say('Un import est deja en cours. Reessayer dans quelques minutes.', true);
    echo '</pre></body></html>';
    exit;
}

try {
    $http = new Http((string) $config['http']['user_agent'], (int) $config['http']['timeout']);
    $source = new RncpSource($http);

    say($etape === 'xml' ? 'Recherche du dernier export XML...' : 'Recherche du dernier export CSV...');
    $export = $source->latestExport($etape);
    say('Export retenu : ' . $export['title'] . ' (' . $export['date'] . ')');

    $download = $source->download($export, (string) $config['paths']['tmp']);
    say('Fichier : ' . $download['path']);
    say('SHA-256 : ' . $download['sha256']);

    if ($telechargerSeul) {
        say('Telechargement seul demande : aucun chargement en base.', true);
    } elseif ($etape === 'xml') {
        say('Complément des fiches...');
        $importer = new RncpXmlImporter(Db::pdo($config['db']), $config);
        $resultat = $importer->importZip($download['path'], $download['url'], $download['date']);
        say('Run ' . $resultat['run_id'] . ' termine.', true);
        say('Fiches completees : ' . $resultat['fiches'] . ' | blocs : ' . $resultat['blocs']
            . ' | ignorees (absentes du CSV) : ' . $resultat['ignorees']);
    } else {
        say('Chargement du socle...');
        $importer = new RncpImporter(Db::pdo($config['db']), $config);
        $resultat = $importer->importZip($download['path'], $download['url'], $download['date']);
        say('Run ' . $resultat['run_id'] . ' termine.', true);
        say('Fiches : ' . $resultat['certification'] . ' | blocs : ' . $resultat['bloc']
            . ' | competences : ' . $resultat['competence'] . ' | nomenclatures : ' . $resultat['nomenclature']);
    }

    $stmt = Db::pdo($config['db'])->prepare('SELECT status, message FROM audit_import WHERE id = ?');
    $stmt->execute([$resultat['run_id']]);
    $run = $stmt->fetch();
    if (is_array($run) && !empty($run['message'])) {
        say('Remarques : ' . $run['message']);
    }
    say('');
    say($etape === 'csv'
        ? 'Etape suivante : relancer la page en choisissant « compléter par l XML ».'
        : 'Le complement XML est termine.', true);
} catch (Throwable $e) {
    say('ECHEC : ' . $e->getMessage(), true);
    say('Verifier le journal d erreurs du domaine et l ecran Imports du backoffice.');
}

flock($lock, LOCK_UN);
fclose($lock);

echo '</pre><p><a href="index.php">Retour au backoffice</a> · <a href="import.php">Autre étape</a></p></body></html>';
