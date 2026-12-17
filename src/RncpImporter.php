<?php
declare(strict_types=1);

/**
 * Import incrémental de l'export RNCP.
 * Repère : (numero_fiche) et row_hash. Une fiche absente est marquée, jamais supprimée.
 */
final class RncpImporter
{
    private array $warnings = [];
    private array $fiches = [];
    private int $skipped = 0;

    public function __construct(private PDO $pdo, private array $config) {}

    public function importZip(string $zipPath, string $sourceUrl, ?string $sourceDate): array
    {
        $sha = hash_file('sha256', $zipPath) ?: '';
        $runId = $this->startRun('rncp_csv', $sourceUrl, $sourceDate, $sha);
        $counts = ['certification' => 0, 'bloc' => 0, 'competence' => 0, 'nomenclature' => 0];

        try {
            $dir = $this->extract($zipPath);
            $files = glob($dir . '/*.csv') ?: [];
            if ($files === []) {
                throw new RuntimeException('Aucun fichier CSV dans l archive.');
            }
            // Ordre impose : les fiches d abord, les tables filles ensuite (contraintes de cle etrangere).
            usort($files, function (string $a, string $b): int {
                $ordre = $this->priorite(basename($a)) <=> $this->priorite(basename($b));
                return $ordre !== 0 ? $ordre : strcmp($a, $b);
            });
            foreach ($files as $file) {
                $name = $this->slug(basename($file));
                if (str_contains($name, 'ccn')) {
                    $counts['nomenclature'] += $this->importCcn($file);
                } elseif (str_contains($name, 'ancienne')) {
                    $counts['nomenclature'] += $this->importCorrespondances($file);
                } elseif (str_contains($name, 'standard') || str_contains($name, 'certification')) {
                    $counts['certification'] += $this->importCertifications($file, $runId);
                } elseif (str_contains($name, 'bloc')) {
                    $counts['bloc'] += $this->importBlocs($file);
                } elseif (str_contains($name, 'competence')) {
                    $counts['competence'] += $this->importCompetences($file);
                } else {
                    $counts['nomenclature'] += $this->importNomenclature($file, $name);
                }
            }
            if ($this->skipped > 0) {
                $this->warnings[] = $this->skipped . ' ligne(s) ignoree(s) : fiche absente du fichier Standard.';
            }
            $this->markMissing($runId);
            $this->finishRun($runId, 'ok', $counts, $this->warnings === [] ? null : implode(' | ', $this->warnings));
            return ['run_id' => $runId] + $counts;
        } catch (Throwable $e) {
            $this->finishRun($runId, 'erreur', $counts, $e->getMessage());
            throw $e;
        }
    }

    private function importCertifications(string $file, int $runId): int
    {
        $sql = 'INSERT INTO rncp_certification '
            . '(numero_fiche, id_fiche, intitule, intitule_norm, intitule_court, type_intitule, niveau_code, niveau_libelle, '
            . 'type_enregistrement, validation_partielle, actif, date_decision, date_effet, date_fin_enregistrement, '
            . 'date_dernier_jo, row_hash, first_seen_run_id, last_seen_run_id, first_seen_at, last_seen_at, disparue) '
            . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),NOW(),0) '
            . 'ON DUPLICATE KEY UPDATE id_fiche=VALUES(id_fiche), intitule=VALUES(intitule), intitule_norm=VALUES(intitule_norm), '
            . 'intitule_court=VALUES(intitule_court), type_intitule=VALUES(type_intitule), niveau_code=VALUES(niveau_code), niveau_libelle=VALUES(niveau_libelle), '
            . 'type_enregistrement=VALUES(type_enregistrement), validation_partielle=VALUES(validation_partielle), '
            . 'actif=VALUES(actif), date_decision=VALUES(date_decision), date_effet=VALUES(date_effet), '
            . 'date_fin_enregistrement=VALUES(date_fin_enregistrement), date_dernier_jo=VALUES(date_dernier_jo), '
            . 'row_hash=VALUES(row_hash), last_seen_run_id=VALUES(last_seen_run_id), last_seen_at=NOW(), disparue=0';

        $stmt = $this->pdo->prepare($sql);
        $hashStmt = $this->pdo->prepare('SELECT row_hash FROM rncp_certification WHERE numero_fiche = ?');
        $change = $this->pdo->prepare('INSERT INTO audit_change (import_run_id, source, entite, entite_id, numero_fiche, action, champ, ancienne_valeur, nouvelle_valeur, detecte_le) VALUES (?,?,?,?,?,?,?,?,?,NOW())');

        $count = 0;
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $numero = $this->pick($row, ['Numero_Fiche', 'NumeroFiche', 'numero_fiche']);
            if ($numero === '') {
                continue;
            }
            $values = [
                'numero_fiche' => $numero,
                'id_fiche' => $this->intOrNull($this->pick($row, ['Id_Fiche', 'ID_Fiche'])),
                'intitule' => $this->pick($row, ['Intitule', 'Intitulé', 'Libelle']),
                'intitule_court' => $this->pick($row, ['Abrege_Libelle', 'Abrege']),
                'type_intitule' => $this->pick($row, ['Abrege_Intitule']),
                'niveau_code' => $this->pick($row, ['Nomenclature_Europe_Niveau', 'Niveau']),
                'niveau_libelle' => $this->pick($row, ['Nomenclature_Europe_Intitule', 'Niveau_Libelle']),
                'type_enregistrement' => $this->pick($row, ['Type_Enregistrement']),
                'validation_partielle' => $this->pick($row, ['Validation_Partielle']),
                'actif' => $this->actif($this->pick($row, ['Actif', 'Etat', 'Statut'])),
                'date_decision' => $this->date($this->pick($row, ['Date_Decision'])),
                'date_effet' => $this->date($this->pick($row, ['Date_Effet'])),
                'date_fin' => $this->date($this->pick($row, ['Date_Fin_Enregistrement', 'Date_Fin'])),
                'date_jo' => $this->date($this->pick($row, ['Date_dernier_jo', 'Date_Dernier_JO'])),
            ];
            if ($values['intitule'] === '') {
                $this->warnings[] = 'Fiche sans intitulé : ' . $numero;
                continue;
            }
            $hash = hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE) ?: '');
            $hashStmt->execute([$numero]);
            $previous = $hashStmt->fetchColumn();

            $stmt->execute([
                $values['numero_fiche'], $values['id_fiche'], $values['intitule'],
                $this->normalize($values['intitule']), $values['intitule_court'], $values['type_intitule'],
                $values['niveau_code'], $values['niveau_libelle'], $values['type_enregistrement'],
                $values['validation_partielle'], $values['actif'], $values['date_decision'],
                $values['date_effet'], $values['date_fin'], $values['date_jo'], $hash, $runId, $runId,
            ]);

            if ($previous === false) {
                $change->execute([$runId, 'rncp', 'rncp_certification', $numero, $numero, 'ajout', null, null, $values['intitule']]);
            } elseif ($previous !== $hash) {
                $change->execute([$runId, 'rncp', 'rncp_certification', $numero, $numero, 'modification', 'row_hash', (string) $previous, $hash]);
            }
            $count++;
        }
        $this->pdo->commit();
        return $count;
    }

    private function importBlocs(string $file): int
    {
        $sql = 'INSERT INTO rncp_bloc (numero_fiche, code, ordre, libelle) VALUES (?,?,?,?) '
            . 'ON DUPLICATE KEY UPDATE libelle=VALUES(libelle), ordre=VALUES(ordre)';
        $stmt = $this->pdo->prepare($sql);
        $orders = [];
        $count = 0;
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $numero = $this->pick($row, ['Numero_Fiche']);
            $code = $this->pick($row, ['Bloc_Competences_Code', 'Code_Bloc', 'Bloc_Code']);
            $libelle = $this->pick($row, ['Bloc_Competences_Libelle', 'Libelle', 'Intitule']);
            if ($numero === '' || $code === '') {
                continue;
            }
            if (!$this->ficheExiste($numero)) {
                $this->skipped++;
                continue;
            }
            $orders[$numero] = ($orders[$numero] ?? 0) + 1;
            $stmt->execute([$numero, $code, $orders[$numero], $libelle]);
            $count++;
        }
        $this->pdo->commit();
        return $count;
    }

    /**
     * Les compétences ne figurent pas toujours dans l export CSV.
     * Si un fichier les contient, on l importe ; sinon on prévient et on laisse le REAC les apporter.
     */
    private function importCompetences(string $file): int
    {
        $headers = CsvReader::headers($file);
        $libelleKey = null;
        foreach ($headers as $h) {
            $slug = $this->slug($h);
            if (str_contains($slug, 'competence') && (str_contains($slug, 'libelle') || str_contains($slug, 'intitule'))) {
                $libelleKey = $h;
                break;
            }
        }
        if ($libelleKey === null) {
            $this->warnings[] = 'Fichier de compétences présent mais aucune colonne de libellé : ' . basename($file);
            return 0;
        }
        $sql = 'INSERT INTO rncp_competence (numero_fiche, bloc_id, ordre, libelle) '
            . 'SELECT ?, b.id, ?, ? FROM rncp_bloc b WHERE b.numero_fiche = ? AND b.code = ? '
            . 'ON DUPLICATE KEY UPDATE libelle=VALUES(libelle)';
        $stmt = $this->pdo->prepare($sql);
        $count = 0;
        $orders = [];
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $numero = $this->pick($row, ['Numero_Fiche']);
            $bloc = $this->pick($row, ['Bloc_Competences_Code', 'Code_Bloc']);
            $libelle = (string) ($row[$libelleKey] ?? '');
            if ($numero === '' || $bloc === '' || $libelle === '') {
                continue;
            }
            if (!$this->ficheExiste($numero)) {
                $this->skipped++;
                continue;
            }
            $key = $numero . '|' . $bloc;
            $orders[$key] = ($orders[$key] ?? 0) + 1;
            $stmt->execute([$numero, $orders[$key], $libelle, $numero, $bloc]);
            $count += $stmt->rowCount() > 0 ? 1 : 0;
        }
        $this->pdo->commit();
        if ($count === 0) {
            $this->warnings[] = 'Aucune compétence insérée : les blocs doivent être importés avant.';
        }
        return $count;
    }

    private function importNomenclature(string $file, string $name): int
    {
        if (str_contains($name, 'certificateur') || str_contains($name, 'partenaire')) {
            return $this->importCertificateurs($file);
        }
        if (str_contains($name, 'ancienne')) {
            return $this->importCorrespondances($file);
        }
        $table = null;
        if (str_contains($name, 'rome')) {
            $table = 'rncp_rome';
        } elseif (str_contains($name, 'nsf')) {
            $table = 'rncp_nsf';
        } elseif (str_contains($name, 'formacode')) {
            $table = 'rncp_formacode';
        } elseif (str_contains($name, 'voix') || str_contains($name, 'voie')) {
            $table = 'rncp_voie_acces';
        }
        if ($table === null) {
            $this->warnings[] = 'Fichier non reconnu, ignoré : ' . basename($file);
            return 0;
        }
        $count = 0;
        $this->pdo->beginTransaction();
        if ($table === 'rncp_voie_acces') {
            $stmt = $this->pdo->prepare('INSERT IGNORE INTO rncp_voie_acces (numero_fiche, libelle) VALUES (?,?)');
            foreach (CsvReader::rows($file) as $row) {
                $numero = $this->pick($row, ['Numero_Fiche']);
                $libelle = $this->valeur($row, ['libelle', 'intitule', 'voie', 'jury', 'acces']);
                if ($numero !== '' && !$this->ficheExiste($numero)) {
                    $this->skipped++;
                    continue;
                }
                if ($numero !== '' && $libelle !== '') {
                    $stmt->execute([$numero, $libelle]);
                    $count++;
                }
            }
        } else {
            $labelColumn = $table === 'rncp_nsf' ? 'intitule' : 'libelle';
            $stmt = $this->pdo->prepare('INSERT INTO ' . $table . ' (numero_fiche, code, ' . $labelColumn . ') VALUES (?,?,?) '
                . 'ON DUPLICATE KEY UPDATE ' . $labelColumn . '=VALUES(' . $labelColumn . ')');
            foreach (CsvReader::rows($file) as $row) {
                $numero = $this->pick($row, ['Numero_Fiche']);
                $code = $this->valeur($row, ['code']);
                $libelle = $this->valeur($row, ['libelle', 'intitule']);
                if ($numero !== '' && !$this->ficheExiste($numero)) {
                    $this->skipped++;
                    continue;
                }
                if ($numero !== '' && $code !== '') {
                    $stmt->execute([$numero, $code, $libelle]);
                    $count++;
                }
            }
        }
        $this->pdo->commit();
        return $count;
    }

    /**
     * Conventions collectives : jusqu a trois par fiche, colonnes Ccn_1_*, Ccn_2_*, Ccn_3_*.
     * Meme table que l import XML (rncp_idcc), pour une seule source de verite.
     */
    private function importCcn(string $file): int
    {
        try {
            $stmt = $this->pdo->prepare('INSERT INTO rncp_idcc (numero_fiche, code, libelle) VALUES (?,?,?) ON DUPLICATE KEY UPDATE libelle = VALUES(libelle)');
        } catch (Throwable $e) {
            $this->warnings[] = 'Table rncp_idcc absente : lancer install.php pour appliquer le schema 004, puis relancer le CSV (fichier CCN ignore pour ce passage).';
            return 0;
        }
        $count = 0;
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $numero = $this->pick($row, ['Numero_Fiche']);
            if ($numero === '' || !$this->ficheExiste($numero)) {
                continue;
            }
            foreach ([1, 2, 3] as $index) {
                $code = trim((string) ($row['Ccn_' . $index . '_Numero'] ?? ''));
                $libelle = trim((string) ($row['Ccn_' . $index . '_Libelle'] ?? ''));
                if ($code === '') {
                    continue;
                }
                $stmt->execute([$numero, $code, $libelle === '' ? null : $libelle]);
                $count++;
            }
        }
        $this->pdo->commit();
        return $count;
    }

    private function importCertificateurs(string $file): int
    {
        $count = 0;
        $insertCert = $this->pdo->prepare('INSERT INTO rncp_certificateur (siret, nom) VALUES (?,?) ON DUPLICATE KEY UPDATE nom=VALUES(nom)');
        $link = $this->pdo->prepare('INSERT IGNORE INTO rncp_certification_certificateur (numero_fiche, siret) VALUES (?,?)');
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $siret = $this->valeur($row, ['siret']);
            $nom = $this->valeur($row, ['nom', 'raisonsociale']);
            $numero = $this->pick($row, ['Numero_Fiche']);
            if ($siret === '') {
                continue;
            }
            $insertCert->execute([$siret, $nom]);
            if ($numero !== '' && $this->ficheExiste($numero)) {
                $link->execute([$numero, $siret]);
            }
            $count++;
        }
        $this->pdo->commit();
        return $count;
    }

    private function importCorrespondances(string $file): int
    {
        $count = 0;
        $stmt = $this->pdo->prepare('INSERT INTO rncp_correspondance (numero_fiche, ancienne_certif, nouvelle_certif) VALUES (?,?,?) ON DUPLICATE KEY UPDATE nouvelle_certif=VALUES(nouvelle_certif)');
        $this->pdo->beginTransaction();
        foreach (CsvReader::rows($file) as $row) {
            $numero = $this->pick($row, ['Numero_Fiche']);
            $ancienne = $this->pick($row, ['Ancienne_Certification', 'Ancienne', 'Numero_Fiche_Ancienne']);
            $nouvelle = $this->pick($row, ['Nouvelle_Certification', 'Nouvelle', 'Numero_Fiche_Nouvelle']);
            if ($numero === '' && $ancienne === '') {
                continue;
            }
            $stmt->execute([$numero, $ancienne === '' ? '' : $ancienne, $nouvelle === '' ? '' : $nouvelle]);
            $count++;
        }
        $this->pdo->commit();
        return $count;
    }

    private function priorite(string $nom): int
    {
        $slug = $this->slug($nom);
        if (str_contains($slug, 'ancienne')) {
            return 6;
        }
        if (str_contains($slug, 'standard') || str_contains($slug, 'certification')) {
            return 1;
        }
        if (str_contains($slug, 'bloc')) {
            return 2;
        }
        if (str_contains($slug, 'competence')) {
            return 3;
        }
        if (str_contains($slug, 'certificateur') || str_contains($slug, 'partenaire')) {
            return 5;
        }
        return 4;
    }

    private function ficheExiste(string $numero): bool
    {
        if ($this->fiches === []) {
            foreach ($this->pdo->query('SELECT numero_fiche FROM rncp_certification') as $row) {
                $this->fiches[(string) $row['numero_fiche']] = true;
            }
        }
        return isset($this->fiches[$numero]);
    }

    private function markMissing(int $runId): void
    {
        $stmt = $this->pdo->prepare('SELECT numero_fiche FROM rncp_certification WHERE last_seen_run_id <> ? AND disparue = 0');
        $stmt->execute([$runId]);
        $missing = $stmt->fetchAll(PDO::FETCH_COLUMN);
        if ($missing === []) {
            return;
        }
        $update = $this->pdo->prepare('UPDATE rncp_certification SET disparue = 1 WHERE numero_fiche = ?');
        $change = $this->pdo->prepare('INSERT INTO audit_change (import_run_id, source, entite, entite_id, numero_fiche, action, detecte_le) VALUES (?,?,?,?,?,?,NOW())');
        foreach ($missing as $numero) {
            $update->execute([$numero]);
            $change->execute([$runId, 'rncp', 'rncp_certification', $numero, $numero, 'disparition']);
        }
    }

    private function startRun(string $kind, ?string $url, ?string $date, string $sha): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO audit_import (source_kind, source_url, source_date, file_sha256, started_at, status) VALUES (?,?,?,?,NOW(),?)');
        $stmt->execute([$kind, $url, $date, $sha, 'running']);
        return (int) $this->pdo->lastInsertId();
    }

    private function finishRun(int $runId, string $status, array $counts, ?string $message): void
    {
        $total = array_sum($counts);
        $stmt = $this->pdo->prepare('UPDATE audit_import SET finished_at = NOW(), status = ?, rows_read = ?, rows_written = ?, message = ? WHERE id = ?');
        $stmt->execute([$status, $total, $total, $message, $runId]);
    }

    private function extract(string $zipPath): string
    {
        $dir = rtrim((string) $this->config['paths']['tmp'], '/') . '/export-' . date('YmdHis');
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Dossier temporaire impossible : ' . $dir);
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Archive illisible : ' . $zipPath);
        }
        $zip->extractTo($dir);
        $zip->close();
        return $dir;
    }

    private function pick(array $row, array $keys): string
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && trim((string) $row[$key]) !== '') {
                return trim((string) $row[$key]);
            }
        }
        return '';
    }

    /**
     * Retrouve une colonne par mot-cle, quel que soit son intitule exact :
     * "Codes_Rome_Code", "Nsf_Code", "Formacode_Code" contiennent tous "code".
     */
    private function valeur(array $row, array $motifs): string
    {
        $colonnes = [];
        foreach (array_keys($row) as $colonne) {
            $slug = $this->slug((string) $colonne);
            if ($slug === '' || str_contains($slug, 'numero')) {
                continue;
            }
            $colonnes[$slug] = (string) $colonne;
        }
        // priorite au suffixe exact : "codesromecode" finit par "code",
        // "codesromelibelle" finit par "libelle", sans ambiguite
        foreach ($motifs as $motif) {
            foreach ($colonnes as $slug => $colonne) {
                if (str_ends_with($slug, $motif)) {
                    return trim((string) $row[$colonne]);
                }
            }
        }
        foreach ($motifs as $motif) {
            foreach ($colonnes as $slug => $colonne) {
                if (str_contains($slug, $motif)) {
                    return trim((string) $row[$colonne]);
                }
            }
        }
        return '';
    }

    private function slug(string $value): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;
        return strtolower((string) preg_replace('/[^a-z0-9]+/i', '', $value));
    }

    private function normalize(string $value): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;
        return mb_strtolower(trim($value), 'UTF-8');
    }

    private function actif(string $value): ?string
    {
        $v = mb_strtoupper(trim($value), 'UTF-8');
        if (str_contains($v, 'ACTIVE') && !str_contains($v, 'INACTIVE')) {
            return 'ACTIVE';
        }
        if (str_contains($v, 'INACTIVE') || str_contains($v, 'NON')) {
            return 'INACTIVE';
        }
        return null;
    }

    private function date(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        foreach (['d/m/Y', 'Y-m-d', 'd-m-Y'] as $format) {
            $d = DateTimeImmutable::createFromFormat($format, $value);
            if ($d instanceof DateTimeImmutable) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    private function intOrNull(string $value): ?int
    {
        return $value === '' ? null : (int) $value;
    }

    /**
     * Reconstruit rncp_competence a partir du texte LISTE_COMPETENCES des blocs.
     * Necessaire car l export CSV ne contient aucune competence : un reimport du
     * socle vide la table, seul l XML remplit le texte des blocs.
     */
    public function reconstruireCompetences(?string $numeroFiche = null): array
    {
        $sql = 'SELECT id, numero_fiche, code, liste_competences FROM rncp_bloc';
        $params = [];
        if ($numeroFiche !== null && $numeroFiche !== '') {
            $sql .= ' WHERE numero_fiche = ?';
            $params[] = $numeroFiche;
        }
        $sql .= ' ORDER BY numero_fiche, code';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $blocs = $stmt->fetchAll();

        $insert = $this->pdo->prepare('INSERT INTO rncp_competence (numero_fiche, bloc_id, ordre, libelle) VALUES (?,?,?,?) '
            . 'ON DUPLICATE KEY UPDATE libelle = VALUES(libelle), disparue = 0');
        $masque = $this->pdo->prepare('UPDATE rncp_competence SET disparue = 1 WHERE numero_fiche = ? AND bloc_id = ? AND ordre > ?');
        $blocsTraites = 0;
        $ecrites = 0;
        $this->pdo->beginTransaction();
        try {
            foreach ($blocs as $bloc) {
                $lignes = View::liste(isset($bloc['liste_competences']) ? (string) $bloc['liste_competences'] : '');
                if ($lignes === []) {
                    continue;
                }
                $blocsTraites++;
                $ordre = 0;
                foreach ($lignes as $libelle) {
                    $ordre++;
                    $insert->execute([(string) $bloc['numero_fiche'], (int) $bloc['id'], $ordre, mb_substr($libelle, 0, 1000)]);
                    $ecrites++;
                }
                $masque->execute([(string) $bloc['numero_fiche'], (int) $bloc['id'], $ordre]);
            }
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
        return ['blocs' => $blocsTraites, 'competences' => $ecrites];
    }
}
