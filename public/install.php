<?php
declare(strict_types=1);

/**
 * Installateur. Deux modes :
 *  - accès direct : la clé de config.php est demandée ;
 *  - administrateur déjà connecté au backoffice : l installation part sans clé,
 *    la session et le jeton anti-CSRF faisant foi.
 */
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

$auth = new Auth($config);
$auth->start();
$connecte = $auth->check();

// Les liens du menu sont relatifs (?p=...) : ouverts depuis install.php, ils y
// resteraient. On les renvoie vers le backoffice pour ne pas y être enfermé.
if (isset($_GET['p'])) {
    header('Location: index.php?p=' . urlencode((string) $_GET['p']));
    exit;
}
if (isset($_GET['logout'])) {
    header('Location: index.php?logout=1');
    exit;
}


$key = (string) ($config['security']['secret_key'] ?? '');
$configured = $auth->configured();

$error = null;
$result = null;
$missingBefore = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $autorise = false;
    $viaCle = false;

    if ($connecte) {
        if ($auth->checkCsrf(isset($_POST['csrf']) ? (string) $_POST['csrf'] : null)) {
            $autorise = true;
        } else {
            $error = 'Jeton de session invalide : rechargez la page.';
        }
    } elseif (!$configured) {
        $error = 'Aucune clé exploitable dans config.php.';
    } elseif (hash_equals($key, (string) ($_POST['key'] ?? ''))) {
        $autorise = true;
        $viaCle = true;
    } else {
        $error = 'Clé refusée.';
        usleep(500000);
    }

    if ($autorise) {
        try {
            $installer = new Installer($config);
            $missingBefore = $installer->missing();
            $result = $installer->install(isset($_POST['force']));
        } catch (Throwable $e) {
            $error = $e->getMessage();
        }
        if ($viaCle && $result !== null) {
            // Une clé juste vaut connexion : la suite se fait sans la ressaisir.
            $auth->login($key);
            $connecte = true;
        }
    }
}

View::header('Installation', $connecte);
echo '<div class="login" style="max-width:640px">';
echo '<h1>Installation de la base</h1>';

if ($connecte) {
    echo '<div class="msg">Vous êtes connecté : l installation se lance sans clé.</div>';
} elseif ($configured) {
    echo '<p class="muted">Accès direct : la clé de configuration est demandée. '
        . 'Connectez-vous au backoffice pour installer sans la saisir.</p>';
}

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
    if (!$configured && !$connecte) {
        echo '<div class="err">Renseigner security.secret_key dans config.php.</div>';
    }
    if ($error !== null) {
        echo '<div class="err">' . View::e($error) . '</div>';
    }
    try {
        $installer = new Installer($config);
        $missing = $installer->missing();
        echo '<p class="muted">Tables attendues : ' . count($installer->requiredTables())
            . ' · présentes : ' . count($installer->existingTables())
            . ' · manquantes : ' . count($missing) . '</p>';
        if ($missing !== []) {
            echo '<p class="muted">Manquantes : ' . View::e(implode(', ', array_slice($missing, 0, 12))) . (count($missing) > 12 ? '…' : '') . '</p>';
        }
    } catch (Throwable $e) {
        echo '<div class="err">Lecture du schéma impossible : ' . View::e($e->getMessage()) . '</div>';
    }

    echo '<form method="post">';
    if ($connecte) {
        echo $auth->csrfTokenField();
        echo '<button type="submit" style="width:100%;white-space:nowrap">Installer les objets manquants</button>';
    } else {
        echo '<p>Saisir la clé de configuration pour créer les objets absents.</p>';
        echo '<input type="password" name="key" autocomplete="off" style="width:100%;box-sizing:border-box;margin-bottom:.6rem">';
        echo '<button type="submit" style="width:100%;white-space:nowrap">Installer les objets manquants</button>';
    }
    echo '</form>';
    echo '<p class="muted">Aucune table existante n est supprimée ni modifiée en profondeur.</p>';
}
echo '</div>';
View::footer();
