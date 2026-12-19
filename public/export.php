<?php
declare(strict_types=1);

/**
 * Export JSON d une fiche : ce que la base contient réellement pour un niveau,
 * tel quel, sans mise en forme ni interprétation. Sert au diagnostic.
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
    exit('config.php absent');
}
$config = require $configFile;

$auth = new Auth($config);
$auth->start();

header('Content-Type: application/json; charset=utf-8');

if (!$auth->check()) {
    http_response_code(403);
    echo json_encode(['erreur' => 'session absente : se connecter d abord a l interface'], JSON_UNESCAPED_UNICODE);
    exit;
}

$numero = strtoupper(trim((string) ($_GET['n'] ?? '')));
if ($numero === '') {
    http_response_code(400);
    echo json_encode(['erreur' => 'parametre n manquant'], JSON_UNESCAPED_UNICODE);
    exit;
}

$pdo = Db::pdo($config['db']);

$lire = static function (string $sql, array $params) use ($pdo): array {
    try {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) {
        return ['_erreur' => $e->getMessage()];
    }
};

$out = [
    'genere_le' => date('c'),
    'numero_fiche' => $numero,
    'certification' => $lire('SELECT * FROM rncp_certification WHERE numero_fiche = ?', [$numero]),
    'blocs' => $lire('SELECT * FROM rncp_bloc WHERE numero_fiche = ? ORDER BY ordre, code', [$numero]),
    'competences' => $lire('SELECT * FROM rncp_competence WHERE numero_fiche = ? ORDER BY bloc_id, ordre', [$numero]),
    'connaissances' => $lire('SELECT * FROM ref_connaissance WHERE bloc_id IN (SELECT id FROM rncp_bloc WHERE numero_fiche = ?) ORDER BY bloc_id, ordre, id', [$numero]),
    'checklist' => $lire('SELECT * FROM ref_checklist WHERE competence_id IN (SELECT id FROM rncp_competence WHERE numero_fiche = ?) ORDER BY competence_id, type, ordre, id', [$numero]),
    'documents' => $lire("SELECT id, code, titre, reference, statut, date_publication FROM doc_document WHERE code LIKE 'EN-TECH%' ORDER BY id", [$numero]),
    'compteurs' => [],
];

if (!isset($out['blocs']['_erreur'])) {
    $out['compteurs']['blocs'] = count($out['blocs']);
}
if (!isset($out['competences']['_erreur'])) {
    $out['compteurs']['competences'] = count($out['competences']);
    $parBloc = [];
    foreach ($out['competences'] as $c) {
        $cle = (string) ($c['bloc_id'] ?? '?');
        $parBloc[$cle] = ($parBloc[$cle] ?? 0) + 1;
    }
    $out['compteurs']['competences_par_bloc'] = $parBloc;
}
$out['compteurs']['checklist'] = isset($out['checklist']['_erreur']) ? null : count($out['checklist']);
$out['compteurs']['connaissances'] = isset($out['connaissances']['_erreur']) ? null : count($out['connaissances']);

echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), "\n";
