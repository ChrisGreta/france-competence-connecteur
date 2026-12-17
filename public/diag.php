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

$error = null;
$result = null;
$missingBefore = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $saisie = (string) ($_POST['key'] ?? '');
    if (!$configured) {
        $error = 'Aucune clé exploitable dans config.php.';
    } elseif (!hash_equals($key, $saisie)) {
        $error = 'Clé refusée.';
        usleep(500000);
    } else {
        try {
            $installer = new Installer($config);
            $missingBefore = $installer->missing();
            $result = $installer->install(isset($_POST['force']));
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
    }
}

View::header('Installation', false);
echo '<div class="login" style="max-width:640px">';
echo '<h1>Installation de la base</h1>';

if ($result !== null) {
    echo '<div class="msg">Installation terminée.</div>';
    echo '<p class="muted">Objets manquants avant : ' . (int) count($missingBefore) . '</p>';
    if ($missingBefore !== []) {
        echo '<ul class="items">';
        foreach ($missingBefore as $table) {
            echo '<li>' . View::e($table) . '</li>';
        }
        echo '</ul>';
    }
    echo '<p>Scripts appliqués : ' . View::e(implode(', ', $result['applied'])) . '</p>';
    echo '<p>Manquants après : ' . ($result['missing_after'] === [] ? 'aucun' : View::e(implode(', ', $result['missing_after']))) . '</p>';
    echo '<p><a href="index.php">Aller au backoffice</a></p>';
    echo '<p class="muted">Supprimer install.php une fois l installation faite.</p>';
} else {
    if (!$configured) {
        echo '<div class="err">Renseigner security.secret_key dans config.php.</div>';
    }
    if ($error !== null) {
        echo '<div class="err">' . View::e($error) . '</div>';
    }
    $installer = new Installer($config);
    $missing = $installer->missing();
    echo '<p class="muted">Tables attendues : ' . count($installer->requiredTables())
        . ' · présentes : ' . count($installer->existingTables())
        . ' · manquantes : ' . count($missing) . '</p>';
    if ($missing !== []) {
        echo '<p class="muted">Manquantes : ' . View::e(implode(', ', array_slice($missing, 0, 12))) . (count($missing) > 12 ? '…' : '') . '</p>';
    }
    echo '<p>Saisir la clé de configuration pour créer les objets absents.</p>';
    echo '<form method="post"><input type="password" name="key" autocomplete="off" style="width:100%;box-sizing:border-box;margin-bottom:.6rem">';
    echo '<button type="submit" style="width:100%">Installer les objets manquants</button></form>';
    echo '<p class="muted">Aucune table existante n est supprimée ni modifiée en profondeur.</p>';
}
echo '</div>';
View::footer();
