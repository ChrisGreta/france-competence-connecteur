<?php
declare(strict_types=1);

/**
 * Vérifie la présence des tables et applique les scripts manquants.
 * Idempotent : les scripts n'utilisent que CREATE TABLE IF NOT EXISTS.
 */
final class Installer
{
    public function __construct(private array $config) {}

    /** @return string[] tables attendues, lues dans les scripts */
    public function requiredTables(): array
    {
        $tables = [];
        foreach ($this->schemaFiles() as $file) {
            $sql = (string) file_get_contents($file);
            if (preg_match_all('/CREATE TABLE IF NOT EXISTS\s+([a-z0-9_]+)/i', $sql, $m)) {
                foreach ($m[1] as $name) {
                    $tables[$name] = true;
                }
            }
        }
        return array_keys($tables);
    }

    /** @return string[] */
    public function existingTables(): array
    {
        try {
            $pdo = Db::connect($this->config['db'], true);
        } catch (Throwable) {
            return [];
        }
        $stmt = $pdo->prepare('SELECT table_name AS t FROM information_schema.tables WHERE table_schema = ?');
        $stmt->execute([$this->config['db']['name']]);
        return array_map(static fn (array $r): string => (string) $r['t'], $stmt->fetchAll());
    }

    /** @return string[] */
    public function missing(): array
    {
        $existing = array_flip($this->existingTables());
        return array_values(array_filter($this->requiredTables(), static fn (string $t): bool => !isset($existing[$t])));
    }

    public function ensureDatabaseExists(): void
    {
        $name = (string) $this->config['db']['name'];
        if (!preg_match('/^[A-Za-z0-9_]+$/', $name)) {
            throw new RuntimeException('Nom de base invalide : ' . $name);
        }
        $root = Db::connect($this->config['db'], false);
        $root->exec('CREATE DATABASE IF NOT EXISTS ' . $name . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    }

    /** @return array{missing_before: string[], applied: string[], missing_after: string[]} */
    public function install(bool $force = false): array
    {
        $avant = $this->missing();
        $this->ensureDatabaseExists();
        $pdo = Db::connect($this->config['db'], true);
        $appliques = [];
        // Les scripts sont idempotents : on les rejoue a chaque appel pour que les
        // colonnes ajoutees par un correctif existent, meme si les tables sont deja la.
        foreach ($this->schemaFiles() as $fichier) {
            foreach ($this->statements($fichier) as $sql) {
                try {
                    $this->executer($pdo, $sql);
                } catch (PDOException $e) {
                    // objet deja present (table, colonne, index, contrainte) : script rejouable
                    $code = (int) ($e->errorInfo[1] ?? 0);
                    if (in_array($code, [1050, 1060, 1061, 1068, 1091], true)) {
                        continue;
                    }
                    throw $e;
                }
            }
            $appliques[] = basename($fichier);
        }
        return ['missing_before' => $avant, 'applied' => $appliques, 'missing_after' => $this->missing()];
    }

    /**
     * Une instruction qui renvoie des lignes (SELECT de controle en fin de script)
     * laisse sinon un curseur ouvert : la requete suivante echoue en 2014
     * (Cannot execute queries while other unbuffered queries are active).
     */
    private function executer(PDO $pdo, string $sql): void
    {
        if (preg_match('/^\s*(SELECT|SHOW|DESCRIBE|EXPLAIN|WITH|VALUES|TABLE|CALL)\b/i', $sql) === 1) {
            $stmt = $pdo->query($sql);
            if ($stmt !== false) {
                $stmt->fetchAll();
                $stmt->closeCursor();
            }
            return;
        }
        $pdo->exec($sql);
    }

    /** @return string[] */
    private function schemaFiles(): array
    {
        $dir = (string) $this->config['paths']['schema'];
        $files = glob($dir . '/*.sql') ?: [];
        sort($files);
        return $files;
    }

    /** @return string[] */
    private function statements(string $file): array
    {
        $sql = (string) file_get_contents($file);
        $sql = (string) preg_replace('/^\s*--.*$/m', '', $sql);
        $sql = (string) preg_replace('/^\s*(CREATE DATABASE|USE)\b.*$/mi', '', $sql);
        $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $out[] = $part;
            }
        }
        return $out;
    }
}
