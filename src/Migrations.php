<?php
declare(strict_types=1);

/**
 * Migrations de schema : chaque fichier schema/NNN_nom.sql est applique une
 * seule fois, dans l ordre de son numero, et son passage est journalise dans
 * schema_migration. Le numero de version fait donc office de curseur.
 */
final class Migrations
{
    public function __construct(private PDO $pdo, private string $dossier) {}

    private function journal(): void
    {
        $this->pdo->exec("CREATE TABLE IF NOT EXISTS schema_migration ("
            . "version INT NOT NULL PRIMARY KEY,"
            . "fichier VARCHAR(190) NOT NULL,"
            . "sha256 CHAR(64) NOT NULL,"
            . "applique_le DATETIME NOT NULL,"
            . "duree_ms INT NOT NULL DEFAULT 0,"
            . "statut VARCHAR(20) NOT NULL DEFAULT 'ok',"
            . "message TEXT NULL"
            . ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        try {
            $this->pdo->exec('ALTER TABLE schema_migration ADD COLUMN IF NOT EXISTS message TEXT NULL');
        } catch (Throwable $e) {
            // colonne deja presente ou version de MySQL sans IF NOT EXISTS
        }
    }

    /** @return array<int, string> version => date d application */
    public function appliquees(): array
    {
        $this->journal();
        $lignes = $this->pdo->query('SELECT version, applique_le FROM schema_migration ORDER BY version')->fetchAll();
        $out = [];
        foreach ($lignes as $ligne) {
            $out[(int) $ligne['version']] = (string) $ligne['applique_le'];
        }
        return $out;
    }

    /** @return array<int, array{version:int, fichier:string, chemin:string, sha:string}> */
    public function fichiers(): array
    {
        $out = [];
        foreach (glob(rtrim($this->dossier, '/') . '/*.sql') ?: [] as $chemin) {
            $nom = basename($chemin);
            if (!preg_match('/^(\d{3})_/', $nom, $trouve)) {
                continue;
            }
            $version = (int) $trouve[1];
            $out[$version] = [
                'version' => $version,
                'fichier' => $nom,
                'chemin' => $chemin,
                'sha' => (string) hash_file('sha256', $chemin),
            ];
        }
        ksort($out);
        return $out;
    }

    /** @return array<int, array{version:int, fichier:string, chemin:string, sha:string}> */
    public function enAttente(): array
    {
        $faites = $this->appliquees();
        $out = [];
        foreach ($this->fichiers() as $version => $fichier) {
            if (!isset($faites[$version])) {
                $out[$version] = $fichier;
            }
        }
        return $out;
    }

    public function etat(): array
    {
        $faites = $this->appliquees();
        $fichiers = $this->fichiers();
        return [
            'derniere' => $faites === [] ? 0 : (int) max(array_keys($faites)),
            'faites' => $faites,
            'fichiers' => $fichiers,
            'en_attente' => $this->enAttente(),
        ];
    }

    public static string $derniereErreur = '';

    public function appliquer(): array
    {
        $this->journal();
        $stmtVerrou = $this->pdo->query("SELECT GET_LOCK('rncp_migration', 5)");
        $verrou = (int) $stmtVerrou->fetchColumn();
        $stmtVerrou->closeCursor();
        if ($verrou !== 1) {
            return ['appliquees' => [], 'ignore' => true, 'message' => 'migration deja en cours'];
        }
        $rapport = ['appliquees' => [], 'ignore' => false, 'message' => ''];
        try {
            foreach ($this->enAttente() as $migration) {
                $debut = microtime(true);
                foreach ($this->instructions($migration['chemin']) as $sql) {
                    try {
                        $this->executer($sql);
                    } catch (PDOException $e) {
                        $code = (int) ($e->errorInfo[1] ?? 0);
                        if (in_array($code, [1005, 1050, 1060, 1061, 1062, 1068, 1091, 1215, 1826], true)) {
                            continue;
                        }
                        self::$derniereErreur = $migration['fichier'] . ' : ' . $e->getMessage();
                        $trace = $this->pdo->prepare('INSERT INTO schema_migration (version, fichier, sha256, applique_le, duree_ms, statut, message) '
                            . 'VALUES (?,?,?,NOW(),?,?,?) ON DUPLICATE KEY UPDATE applique_le=NOW(), statut=VALUES(statut), message=VALUES(message)');
                        $trace->execute([
                            $migration['version'],
                            $migration['fichier'],
                            $migration['sha'],
                            (int) round((microtime(true) - $debut) * 1000),
                            'echec',
                            substr($e->getMessage(), 0, 1000),
                        ]);
                        throw $e;
                    }
                }
                $stmt = $this->pdo->prepare('INSERT INTO schema_migration (version, fichier, sha256, applique_le, duree_ms, statut) '
                    . 'VALUES (?,?,?,NOW(),?,?) ON DUPLICATE KEY UPDATE fichier=VALUES(fichier), sha256=VALUES(sha256), '
                    . 'applique_le=NOW(), duree_ms=VALUES(duree_ms), statut=VALUES(statut)');
                $stmt->execute([
                    $migration['version'],
                    $migration['fichier'],
                    $migration['sha'],
                    (int) round((microtime(true) - $debut) * 1000),
                    'ok',
                ]);
                $rapport['appliquees'][] = $migration['fichier'];
            }
        } finally {
            $stmtLibere = $this->pdo->query("SELECT RELEASE_LOCK('rncp_migration')");
            $stmtLibere->fetchColumn();
            $stmtLibere->closeCursor();
        }
        return $rapport;
    }

    /** Applique en silence ce qui est en attente : jamais bloquant pour une page. */
    public static function auto(array $config): array
    {
        try {
            $dossier = (string) ($config['paths']['schema'] ?? dirname(__DIR__) . '/schema');
            $migrations = new self(Db::pdo($config['db']), $dossier);
            if ($migrations->enAttente() === []) {
                return ['appliquees' => [], 'ignore' => true, 'message' => 'a jour'];
            }
            return $migrations->appliquer();
        } catch (Throwable $e) {
            self::$derniereErreur = $e->getMessage();
            return ['appliquees' => [], 'ignore' => true, 'message' => $e->getMessage()];
        }
    }

    /** Instruction a lignes : on vide le curseur avant la suivante (erreur 2014). */
    private function executer(string $sql): void
    {
        if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN|WITH|VALUES|TABLE|CALL)\b/i', $sql) === 1) {
            $stmt = $this->pdo->query($sql);
            if ($stmt !== false) {
                $stmt->fetchAll();
                $stmt->closeCursor();
            }
            return;
        }
        $this->pdo->exec($sql);
    }

    /** @return string[] */
    private function instructions(string $fichier): array
    {
        $sql = (string) file_get_contents($fichier);
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $sql = (string) preg_replace('/^\s*(CREATE DATABASE|USE)\b.*$/mi', '', $sql);
        $morceaux = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $out = [];
        foreach ($morceaux as $morceau) {
            $morceau = trim($morceau);
            if ($morceau !== '') {
                $out[] = $morceau;
            }
        }
        return $out;
    }
    /** Retire une version du journal pour la rejouer au prochain passage. */
    public function reinitialiser(int $version): bool
    {
        $this->journal();
        $stmt = $this->pdo->prepare('DELETE FROM schema_migration WHERE version = ?');
        $stmt->execute([$version]);
        return $stmt->rowCount() > 0;
    }

    /** @return array<int, array{version:int, fichier:string, statut:string, message:?string, applique_le:string}> */
    public function journalLignes(): array
    {
        $this->journal();
        return $this->pdo->query('SELECT version, fichier, statut, message, applique_le FROM schema_migration ORDER BY version')->fetchAll();
    }
}
