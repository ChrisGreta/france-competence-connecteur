<?php
declare(strict_types=1);

/**
 * Diagnostic du connecteur RNCP : environnement, extensions, binaires de
 * conversion PDF, dossier temporaire. Aucun secret n est affiche.
 * A supprimer apres usage.
 */
header('Content-Type: text/plain; charset=utf-8');

$lignes = [];
$lignes[] = 'Diagnostic connecteur RNCP - ' . date('Y-m-d H:i:s');
$lignes[] = str_repeat('=', 60);
$lignes[] = 'PHP : ' . PHP_VERSION . ' (' . PHP_SAPI . ')';
$lignes[] = 'Version minimale 8.1 : ' . (version_compare(PHP_VERSION, '8.1', '>=') ? 'OK' : 'KO');
$lignes[] = '';

$lignes[] = 'Extensions';
foreach (['pdo_mysql', 'mbstring', 'iconv', 'zip', 'zlib', 'session', 'json', 'dom', 'xmlreader'] as $extension) {
    $lignes[] = '  ' . str_pad($extension, 12) . ' : ' . (extension_loaded($extension) ? 'OK' : 'absente');
}
$lignes[] = '';

$desactivees = array_map('trim', explode(',', (string) ini_get('disable_functions')));
$execPossible = function_exists('exec') && !in_array('exec', $desactivees, true);
$lignes[] = 'exec() : ' . ($execPossible ? 'disponible' : 'desactive');
$lignes[] = 'Limite upload : ' . ini_get('upload_max_filesize') . ' / post ' . ini_get('post_max_size');
$lignes[] = '';

$lignes[] = 'Convertisseurs PDF';
$binaires = ['pdftotext' => 'pdftotext', 'gs' => 'Ghostscript', 'mutool' => 'MuPDF', 'qpdf' => 'qpdf'];
foreach ($binaires as $binaire => $libelle) {
    $chemin = '';
    if ($execPossible) {
        $sortie = [];
        $code = 1;
        @exec('command -v ' . $binaire . ' 2>/dev/null', $sortie, $code);
        if ($code === 0 && $sortie !== []) {
            $chemin = trim((string) $sortie[0]);
        }
    }
    $lignes[] = '  ' . str_pad($libelle, 14) . ' : ' . ($chemin !== '' ? $chemin : 'absent');
}
$extracteur = __DIR__ . '/../src/PdfText.php';
$lignes[] = '  ' . str_pad('Extracteur PHP', 14) . ' : ' . (is_file($extracteur) ? 'present (src/PdfText.php)' : 'ABSENT');
$lignes[] = '';

$racine = dirname(__DIR__);
$temporaire = $racine . '/tmp';
$lignes[] = 'Dossier temporaire';
$lignes[] = '  chemin      : ' . $temporaire;
$lignes[] = '  existe      : ' . (is_dir($temporaire) ? 'oui' : 'non');
$lignes[] = '  inscriptible: ' . (is_dir($temporaire) && is_writable($temporaire) ? 'oui' : 'non');
$sonde = $temporaire . '/.diag-' . bin2hex(random_bytes(4));
if (is_dir($temporaire) && @file_put_contents($sonde, 'ok') !== false) {
    $lignes[] = '  ecriture    : OK';
    @unlink($sonde);
} else {
    $lignes[] = '  ecriture    : ECHEC';
}
$lignes[] = '';

$lignes[] = 'Configuration';
$configFichier = $racine . '/config.php';
$lignes[] = '  config.php   : ' . (is_file($configFichier) ? 'present' : 'absent');
if (is_file($configFichier)) {
    try {
        $config = require $configFichier;
        $lignes[] = '  rubrique db  : ' . (is_array($config) && isset($config['db']) ? 'presente' : 'absente');
        $lignes[] = '  base visee   : ' . (string) ($config['db']['name'] ?? '?') . ' sur ' . (string) ($config['db']['host'] ?? '?');
        $lignes[] = '  dossier tmp  : ' . (string) ($config['paths']['tmp'] ?? '?');
        if (is_array($config) && isset($config['db'])) {
            try {
                $pdo = new PDO(
                    'mysql:host=' . $config['db']['host'] . ';dbname=' . $config['db']['name'] . ';charset=utf8mb4',
                    (string) $config['db']['user'],
                    (string) $config['db']['pass'],
                    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]
                );
                $nombre = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
                $lignes[] = '  connexion    : OK, ' . $nombre . ' table(s)';
            } catch (Throwable $e) {
                $lignes[] = '  connexion    : ECHEC (' . $e->getMessage() . ')';
            }
        }
    } catch (Throwable $e) {
        $lignes[] = '  lecture      : ECHEC (' . $e->getMessage() . ')';
    }
}
$lignes[] = '';
$lignes[] = 'Fin du diagnostic. Supprimez ce fichier ensuite.';

echo implode("\n", $lignes) . "\n";
