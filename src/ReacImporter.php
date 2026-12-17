<?php
declare(strict_types=1);

/**
 * Importe un REAC : soit un PDF (si pdftotext est disponible), soit directement
 * le texte extrait par pdftotext -layout. Le second chemin ne demande aucune
 * dependance binaire et donne exactement le meme resultat au parseur.
 */
final class ReacImporter
{
    public function __construct(private PDO $pdo, private array $config, private ReacParser $parser) {}

    public static function pdftotextDisponible(): bool
    {
        static $disponible = null;
        if ($disponible !== null) {
            return $disponible;
        }
        $sortie = [];
        $code = 1;
        @exec('command -v pdftotext 2>/dev/null', $sortie, $code);
        $disponible = $code === 0 && $sortie !== [];
        return $disponible;
    }

    public static function ghostscriptDisponible(): bool
    {
        static $dispo = null;
        if ($dispo !== null) {
            return $dispo;
        }
        $sortie = [];
        $code = 1;
        @exec('command -v gs 2>/dev/null', $sortie, $code);
        $dispo = $code === 0 && $sortie !== [];
        return $dispo;
    }

    /** Un PDF reste toujours acceptable : extracteur PHP de repli. */
    public static function conversionDisponible(): bool
    {
        return true;
    }

    /** Emplacement canonique : tmp/CODE_RNCP/reac.pdf ou reac.txt */
    public function cheminReac(string $numeroFiche, string $extension = 'pdf'): string
    {
        return rtrim((string) $this->config['paths']['tmp'], '/') . '/' . $numeroFiche . '/reac.' . $extension;
    }

    /**
     * Copie le fichier a son emplacement canonique. Une version differente deja
     * presente est deplacee dans archive/ avant remplacement.
     */
    public function stocker(string $source, string $numeroFiche, string $extension = 'pdf'): string
    {
        $cible = $this->cheminReac($numeroFiche, $extension);
        $dossier = dirname($cible);
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException('Dossier impossible : ' . $dossier);
        }
        if (is_file($cible) && hash_file('sha256', $cible) !== hash_file('sha256', $source)) {
            $archive = $dossier . '/archive';
            if (!is_dir($archive)) {
                mkdir($archive, 0775, true);
            }
            rename($cible, $archive . '/reac-' . date('Ymd-His', (int) filemtime($cible)) . '.' . $extension);
        }
        if (realpath($source) !== realpath($cible)) {
            if (!copy($source, $cible)) {
                throw new RuntimeException('Copie impossible vers ' . $cible);
            }
        }
        return $cible;
    }

    public function importPdf(string $pdfPath, string $numeroFiche, string $sourceKind, ?string $sourceUrl): array
    {
        if (!is_file($pdfPath)) {
            throw new RuntimeException('PDF introuvable : ' . $pdfPath);
        }
        $chemin = $this->stocker($pdfPath, $numeroFiche, 'pdf');
        return $this->inserer($this->texte($chemin), $numeroFiche, $sourceKind, $sourceUrl, $numeroFiche . '/reac.pdf', $chemin);
    }

    public function importText(string $txtPath, string $numeroFiche, string $sourceKind, ?string $sourceUrl): array
    {
        if (!is_file($txtPath)) {
            throw new RuntimeException('Fichier texte introuvable : ' . $txtPath);
        }
        $chemin = $this->stocker($txtPath, $numeroFiche, 'txt');
        $texte = (string) file_get_contents($chemin);
        if (trim($texte) === '') {
            throw new RuntimeException('Le fichier texte est vide.');
        }
        return $this->inserer($texte, $numeroFiche, $sourceKind, $sourceUrl, $numeroFiche . '/reac.txt', $chemin);
    }

    /** Rapproche les competences du REAC de celles du RNCP, sans valider. */
    public function link(string $numeroFiche): int
    {
        $stmt = $this->pdo->prepare('SELECT c.id, c.ordre, c.libelle, b.ordre AS bloc_ordre '
            . 'FROM rncp_competence c JOIN rncp_bloc b ON b.id = c.bloc_id '
            . 'WHERE c.numero_fiche = ? AND c.disparue = 0 ORDER BY b.ordre, c.ordre');
        $stmt->execute([$numeroFiche]);
        $rncp = $stmt->fetchAll();

        $doc = $this->pdo->prepare('SELECT id FROM reac_document WHERE numero_fiche = ? ORDER BY id DESC LIMIT 1');
        $doc->execute([$numeroFiche]);
        $docId = $doc->fetchColumn();
        if ($docId === false) {
            return 0;
        }
        $comp = $this->pdo->prepare('SELECT id, numero, libelle FROM reac_competence WHERE reac_document_id = ? ORDER BY numero');
        $comp->execute([$docId]);
        $reac = $comp->fetchAll();

        $insert = $this->pdo->prepare('INSERT INTO reac_lien (reac_competence_id, competence_id, methode, score, valide, cree_le) '
            . 'VALUES (?,?,?,?,0,NOW()) ON DUPLICATE KEY UPDATE methode=VALUES(methode), score=VALUES(score)');
        $count = 0;
        foreach ($reac as $index => $item) {
            $candidate = $rncp[$index] ?? null;
            if ($candidate === null) {
                continue;
            }
            $sameLabel = $this->normalize((string) $candidate['libelle']) === $this->normalize((string) $item['libelle']);
            $insert->execute([$item['id'], $candidate['id'], $sameLabel ? 'libelle' : 'ordre', $sameLabel ? 1.0 : 0.6]);
            $count++;
        }
        return $count;
    }

    private function inserer(string $texte, string $numeroFiche, string $sourceKind, ?string $sourceUrl, string $fichier, string $chemin): array
    {
        $sha = hash_file('sha256', $chemin) ?: '';
        $exists = $this->pdo->prepare('SELECT id FROM reac_document WHERE numero_fiche = ? AND file_sha256 = ?');
        $exists->execute([$numeroFiche, $sha]);
        $documentId = $exists->fetchColumn();
        if ($documentId !== false) {
            return ['document_id' => (int) $documentId, 'already' => true, 'competences' => 0, 'fichier' => $chemin];
        }

        $parsed = $this->parser->parse($texte);
        if ($parsed === []) {
            throw new RuntimeException('Aucune fiche competence reconnue dans le texte. Verifier qu il provient bien '
                . 'de pdftotext -layout sur le REAC complet.');
        }

        $runId = $this->startRun($sourceUrl, $sha);
        try {
            $this->pdo->beginTransaction();
            $docId = $this->insertDocument($numeroFiche, $fichier, $sha, $sourceKind, $sourceUrl, $runId);
            $items = 0;
            foreach ($parsed as $competence) {
                $items += $this->insertCompetence($docId, $competence);
            }
            $this->pdo->commit();
            $this->link($numeroFiche);
            $this->finishRun($runId, 'ok', count($parsed), $items);
            return ['document_id' => $docId, 'already' => false, 'competences' => count($parsed), 'items' => $items, 'fichier' => $chemin];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            $this->finishRun($runId, 'erreur', 0, 0, $e->getMessage());
            throw $e;
        }
    }

    private function insertDocument(string $numeroFiche, string $fichier, string $sha, string $sourceKind, ?string $sourceUrl, int $runId): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO reac_document (numero_fiche, source_kind, source_url, fichier, file_sha256, nb_pages, parser_version, import_run_id, statut, created_at) VALUES (?,?,?,?,?,?,?,?,?,NOW())');
        $stmt->execute([$numeroFiche, $sourceKind, $sourceUrl, $fichier, $sha, null, '4.3', $runId, 'parse']);
        return (int) $this->pdo->lastInsertId();
    }

    private function insertCompetence(int $docId, array $competence): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO reac_competence (reac_document_id, numero, libelle, description, contexte) VALUES (?,?,?,?,?)');
        $stmt->execute([$docId, $competence['numero'], $competence['libelle'], $competence['description'], $competence['contexte']]);
        $competenceId = (int) $this->pdo->lastInsertId();

        $crit = $this->pdo->prepare('INSERT INTO reac_critere (reac_competence_id, ordre, libelle) VALUES (?,?,?)');
        foreach ($competence['criteres'] as $i => $libelle) {
            $crit->execute([$competenceId, $i + 1, $libelle]);
        }

        $sf = $this->pdo->prepare('INSERT INTO reac_savoir_faire (reac_competence_id, ordre, libelle, libelle_norm, occurrence_cle) VALUES (?,?,?,?,?)');
        foreach ($competence['savoir_faire'] as $i => $libelle) {
            $norm = $this->normalize($libelle);
            $sf->execute([$competenceId, $i + 1, $libelle, $norm, sha1($norm)]);
        }

        $sav = $this->pdo->prepare('INSERT INTO reac_savoir (reac_competence_id, ordre, libelle, libelle_norm, occurrence_cle) VALUES (?,?,?,?,?)');
        foreach ($competence['savoirs'] as $i => $libelle) {
            $norm = $this->normalize($libelle);
            $sav->execute([$competenceId, $i + 1, $libelle, $norm, sha1($norm)]);
        }

        return count($competence['criteres']) + count($competence['savoir_faire']) + count($competence['savoirs']);
    }

    private function texte(string $pdfPath): string
    {
        $erreurs = [];
        $binaire = (string) ($this->config['reac']['pdftotext'] ?? 'pdftotext');
        if (self::pdftotextDisponible()) {
            try {
                $texte = $this->parPdftotext($binaire, $pdfPath);
                if (self::texteUtilisable($texte)) {
                    return $texte;
                }
                $erreurs[] = 'pdftotext : texte vide';
            } catch (Throwable $e) {
                $erreurs[] = 'pdftotext : ' . $e->getMessage();
            }
        }
        if (self::ghostscriptDisponible()) {
            try {
                $texte = $this->parGhostscript($pdfPath);
                if (self::texteUtilisable($texte)) {
                    return $texte;
                }
                $erreurs[] = 'ghostscript : texte vide';
            } catch (Throwable $e) {
                $erreurs[] = 'ghostscript : ' . $e->getMessage();
            }
        }
        try {
            $texte = PdfText::extraire($pdfPath);
            if (self::texteUtilisable($texte)) {
                return $texte;
            }
            $erreurs[] = 'extracteur PHP : texte inexploitable';
        } catch (Throwable $e) {
            $erreurs[] = 'extracteur PHP : ' . $e->getMessage();
        }
        throw new RuntimeException('Conversion du PDF impossible (' . implode(' ; ', $erreurs) . '). Deposer le texte (.txt) a la place.');
    }

    private function parPdftotext(string $binaire, string $pdfPath): string
    {
        $cible = (string) tempnam(sys_get_temp_dir(), 'reac') . '.txt';
        $commande = escapeshellcmd($binaire) . ' -layout ' . escapeshellarg($pdfPath) . ' ' . escapeshellarg($cible) . ' 2>&1';
        $sortie = [];
        $code = 1;
        @exec($commande, $sortie, $code);
        $texte = is_file($cible) ? (string) file_get_contents($cible) : '';
        @unlink($cible);
        if ($code !== 0 || trim($texte) === '') {
            throw new RuntimeException(trim(implode(' ', $sortie)) !== '' ? trim(implode(' ', $sortie)) : 'echec sans message');
        }
        return $texte;
    }

    private function parGhostscript(string $pdfPath): string
    {
        $cible = (string) tempnam(sys_get_temp_dir(), 'reac') . '.txt';
        $commande = 'gs -q -dNOPAUSE -dBATCH -sDEVICE=txtwrite -sOutputFile=' . escapeshellarg($cible) . ' ' . escapeshellarg($pdfPath) . ' 2>&1';
        $sortie = [];
        $code = 1;
        @exec($commande, $sortie, $code);
        $texte = is_file($cible) ? (string) file_get_contents($cible) : '';
        @unlink($cible);
        if ($code !== 0 || trim($texte) === '') {
            throw new RuntimeException(trim(implode(' ', $sortie)) !== '' ? trim(implode(' ', $sortie)) : 'echec sans message');
        }
        return $texte;
    }

    private static function texteUtilisable(string $texte): bool
    {
        return strlen(trim($texte)) > 500 && preg_match('/COMPETENCE|ACTIVITE|REFERENTIEL/iu', $texte) === 1;
    }

    private function startRun(?string $url, string $sha): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO audit_import (source_kind, source_url, file_sha256, started_at, status) VALUES (?,?,?,NOW(),?)');
        $stmt->execute(['reac_pdf', $url, $sha, 'running']);
        return (int) $this->pdo->lastInsertId();
    }

    private function finishRun(int $runId, string $status, int $competences, int $items, ?string $message = null): void
    {
        $stmt = $this->pdo->prepare('UPDATE audit_import SET finished_at = NOW(), status = ?, rows_read = ?, rows_written = ?, message = ? WHERE id = ?');
        $stmt->execute([$status, $competences, $items, $message, $runId]);
    }

    private function normalize(string $value): string
    {
        $value = iconv('UTF-8', 'ASCII//TRANSLIT', $value) ?: $value;
        return mb_strtolower((string) preg_replace('/[^a-z0-9 ]/i', ' ', $value), 'UTF-8');
    }
}
