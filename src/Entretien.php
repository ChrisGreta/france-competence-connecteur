<?php
declare(strict_types=1);

/**
 * Entretien du stockage : archives d'import, journaux, tables d'audit.
 * Regles par defaut : 3 archives par famille, 30 jours de journaux.
 */
final class Entretien
{
    public const ARCHIVES_GARDEES = 3;
    public const JOURS_JOURNAUX = 30;

    /** @var string[] */
    private array $actions = [];

    public function __construct(private array $config) {}

    /**
     * Applique les trois purges et renvoie le journal des operations.
     *
     * @return string[]
     */
    public static function auto(array $config): array
    {
        $entretien = new self($config);
        foreach (['archives', 'journaux', 'base'] as $etape) {
            try {
                $entretien->$etape();
            } catch (Throwable $e) {
                $entretien->actions[] = $etape . ' : echec - ' . $e->getMessage();
            }
        }
        return $entretien->actions;
    }

    /** @return string[] */
    public function journal(): array
    {
        return $this->actions;
    }

    private function dossier(): string
    {
        return rtrim((string) ($this->config['paths']['tmp'] ?? ''), '/');
    }

    private function gardees(): int
    {
        return max(1, (int) ($this->config['entretien']['archives'] ?? self::ARCHIVES_GARDEES));
    }

    private function jours(): int
    {
        return max(1, (int) ($this->config['entretien']['jours'] ?? self::JOURS_JOURNAUX));
    }

    /** Ne conserve que les N archives les plus recentes de chaque famille. */
    public function archives(): int
    {
        $dossier = $this->dossier();
        $motifs = [
            $dossier . '/export-fiches-csv-*.zip',
            $dossier . '/export-fiches-rncp-*.zip',
        ];
        $supprimees = 0;
        foreach ($motifs as $motif) {
            $fichiers = glob($motif) ?: [];
            usort($fichiers, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));
            foreach (array_slice($fichiers, $this->gardees()) as $fichier) {
                if (@unlink($fichier)) {
                    $supprimees++;
                }
            }
        }
        $limite = time() - $this->jours() * 86400;
        foreach (glob($dossier . '/xml-*', GLOB_ONLYDIR) ?: [] as $repertoire) {
            if ((int) filemtime($repertoire) < $limite) {
                $this->vider($repertoire);
                @rmdir($repertoire);
            }
        }
        $this->actions[] = 'Archives : ' . $supprimees . ' supprimee(s), '
            . $this->gardees() . ' conservee(s) par famille.';
        return $supprimees;
    }

    /** Fait tourner cron.log et supprime les journaux de plus de N jours. */
    public function journaux(): int
    {
        $dossier = $this->dossier();
        $limite = time() - $this->jours() * 86400;
        $courant = $dossier . '/cron.log';
        if (is_file($courant) && (int) filemtime($courant) < $limite) {
            $cible = $dossier . '/cron-' . date('Ymd-His', (int) filemtime($courant)) . '.log';
            @rename($courant, $cible);
        }
        $supprimes = 0;
        foreach (glob($dossier . '/cron-*.log') ?: [] as $archive) {
            if ((int) filemtime($archive) < $limite && @unlink($archive)) {
                $supprimes++;
            }
        }
        foreach (glob($dossier . '/*.log') ?: [] as $journal) {
            if (basename($journal) !== 'cron.log' && (int) filemtime($journal) < $limite && @unlink($journal)) {
                $supprimes++;
            }
        }
        $this->actions[] = 'Journaux : ' . $supprimes . ' fichier(s) de plus de '
            . $this->jours() . ' jours supprime(s).';
        return $supprimes;
    }

    /** Purge l historique d import et de modifications au-dela de N jours. */
    public function base(): int
    {
        $pdo = Db::pdo($this->config['db']);
        $limite = date('Y-m-d H:i:s', time() - $this->jours() * 86400);
        $total = 0;
        $cibles = [['audit_change', 'detecte_le'], ['audit_import', 'started_at']];
        foreach ($cibles as [$table, $colonne]) {
            $existe = $pdo->query("SHOW TABLES LIKE '" . $table . "'")->fetchAll();
            if ($existe === []) {
                continue;
            }
            for ($tour = 0; $tour < 200; $tour++) {
                $requete = $pdo->prepare(
                    'DELETE FROM ' . $table . ' WHERE ' . $colonne . ' < ? ORDER BY id LIMIT 2000'
                );
                $requete->execute([$limite]);
                $nombre = $requete->rowCount();
                $total += $nombre;
                if ($nombre < 2000) {
                    break;
                }
            }
        }
        $this->actions[] = 'Base : ' . $total . ' ligne(s) d audit de plus de '
            . $this->jours() . ' jours supprimee(s).';
        return $total;
    }

    private function vider(string $repertoire): void
    {
        foreach (glob($repertoire . '/*') ?: [] as $entree) {
            if (is_dir($entree)) {
                $this->vider($entree);
                @rmdir($entree);
            } else {
                @unlink($entree);
            }
        }
    }
}
