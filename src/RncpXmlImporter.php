<?php
declare(strict_types=1);

/**
 * Complement XML de l export RNCP : champs absents du CSV.
 * L XML ne cree jamais de fiche : il complete celles deja chargees par le CSV.
 * Lecture en flux (XMLReader), une fiche a la fois.
 */
final class RncpXmlImporter
{
    /** Version du moteur XML, rappelee dans les messages d erreur. */
    public const VERSION = '7.62';

    public function __construct(private PDO $pdo, private array $config) {}

    /** Complement complet, en une passe. */
    public function importZip(string $zipPath, string $sourceUrl, ?string $sourceDate): array
    {
        return $this->importChunk($zipPath, $sourceUrl, $sourceDate, 0, 0);
    }

    /**
     * Complement par tranches. $debut ignore les N premieres fiches deja traitees,
     * $limite borne le travail d une execution (cron). Le couple rend l import
     * reprenable sans relire les fiches deja ecrites en base.
     */
    public function importChunk(string $zipPath, string $sourceUrl, ?string $sourceDate, int $debut = 0, int $limite = 0): array
    {
        $fichiers = $this->extraire($zipPath, $sourceDate);
        if ($fichiers === []) {
            throw new RuntimeException('Aucun fichier XML dans l archive.');
        }
        $this->verifierColonnes();
        $runId = $this->startRun($sourceUrl, $sourceDate, hash_file('sha256', $zipPath) ?: '');
        $counts = ['fiches' => 0, 'blocs' => 0, 'ignorees' => 0, 'inchangees' => 0];
        try {
            $resultat = $this->importFile($fichiers[0], false, $debut, $limite);
            $counts['fiches'] = $resultat['fiches'];
            $counts['blocs'] = $resultat['blocs'];
            $counts['ignorees'] = $resultat['ignorees'];
            $counts['inchangees'] = $resultat['inchangees'];
            $this->finishRun($runId, 'ok', $counts, null);
            return ['run_id' => $runId] + $counts + [
                'position' => $resultat['position'],
                'termine' => $resultat['termine'],
                'total' => $resultat['total'],
            ];
        } catch (Throwable $e) {
            $this->finishRun($runId, 'erreur', $counts, $e->getMessage());
            throw $e;
        }
    }

    /** Les colonnes d empreinte viennent du schema 006 : message clair si install.php n a pas tourne. */
    private function verifierColonnes(): void
    {
        foreach (['rncp_certification', 'rncp_bloc'] as $table) {
            $stmt = $this->pdo->prepare('SHOW COLUMNS FROM ' . $table . " LIKE 'xml_hash'");
            $stmt->execute();
            if ($stmt->fetch() === false) {
                throw new RuntimeException('Colonne xml_hash absente de ' . $table . ' : ouvrez install.php une fois (schema 006).');
            }
        }
    }

    /**
     * Decompresse une seule fois : le dossier tmp/xml-<date> est reutilise par les
     * executions suivantes, ce qui evite de reextraire 72 Mo a chaque passage cron.
     *
     * @return string[]
     */
    private function extraire(string $zipPath, ?string $sourceDate): array
    {
        $dir = rtrim((string) $this->config['paths']['tmp'], '/') . '/xml-' . ($sourceDate !== null && $sourceDate !== '' ? $sourceDate : date('Ymd'));
        $existants = [];
        if (is_dir($dir)) {
            $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
            foreach ($iterateur as $fichier) {
                if (strtolower($fichier->getExtension()) === 'xml' && $fichier->getSize() > 1048576) {
                    $existants[] = $fichier->getPathname();
                }
            }
            if ($existants !== []) {
                sort($existants);
                return $existants;
            }
        }
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Dossier impossible : ' . $dir);
        }
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new RuntimeException('Archive illisible : ' . $zipPath);
        }
        $zip->extractTo($dir);
        $zip->close();

        $fichiers = [];
        $iterateur = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($iterateur as $fichier) {
            if (strtolower($fichier->getExtension()) === 'xml') {
                $fichiers[] = $fichier->getPathname();
            }
        }
        sort($fichiers);
        return $fichiers;
    }

    public function importFile(string $xmlPath, bool $avecRun = true, int $debut = 0, int $limite = 0): array
    {
        if (!is_file($xmlPath)) {
            throw new RuntimeException('Fichier XML introuvable : ' . $xmlPath);
        }
        $runId = $avecRun ? $this->startRun('manuel', null, hash_file('sha256', $xmlPath) ?: '') : null;
        $counts = ['fiches' => 0, 'blocs' => 0, 'ignorees' => 0, 'inchangees' => 0, 'position' => $debut, 'termine' => true, 'total' => 0];
        $traitees = 0;
        $rang = 0;
        $interrompu = false;
        try {
            $reader = new XMLReader();
            if (!$reader->open($xmlPath, null, LIBXML_NONET | LIBXML_COMPACT)) {
                throw new RuntimeException('Ouverture XML impossible.');
            }
            while ($reader->read()) {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'FICHE') {
                    continue;
                }
                $rang++;
                // Deja traite lors d une execution precedente : on saute le sous-arbre sans le lire.
                if ($rang <= $debut) {
                    $reader->next();
                    continue;
                }
                if ($limite > 0 && $traitees >= $limite) {
                    $interrompu = true;
                    break;
                }
                $xmlFiche = $reader->readOuterXML();
                if (is_string($xmlFiche) && $xmlFiche !== '') {
                    $fiche = $this->lire($xmlFiche);
                    if ($fiche !== null && $fiche['numero_fiche'] !== '') {
                        $etatEcriture = $this->enregistrer($fiche);
                        if ($etatEcriture === 'ecrite') {
                            $counts['fiches']++;
                            $counts['blocs'] += $fiche['blocs'];
                        } elseif ($etatEcriture === 'inchangee') {
                            $counts['inchangees']++;
                        } else {
                            $counts['ignorees']++;
                        }
                    }
                }
                $reader->next();
                $traitees++;
                if ($traitees % 200 === 0) {
                    gc_collect_cycles();
                }
            }
            $reader->close();
            $counts['position'] = $debut + $traitees;
            $total = $this->totalFiches($xmlPath);
            $counts['total'] = $total > 0 ? $total : $rang;
            $counts['termine'] = !$interrompu && $counts['position'] >= $counts['total'];
            if ($runId !== null) {
                $this->finishRun($runId, 'ok', ['fiches' => $counts['fiches'], 'blocs' => $counts['blocs'], 'ignorees' => $counts['ignorees']], null);
            }
            return $counts;
        } catch (Throwable $e) {
            if ($runId !== null) {
                $this->finishRun($runId, 'erreur', ['fiches' => $counts['fiches'], 'blocs' => $counts['blocs'], 'ignorees' => $counts['ignorees']], $e->getMessage() . ' [moteur XML ' . self::VERSION . ']');
            }
            throw new RuntimeException($e->getMessage() . ' [moteur XML ' . self::VERSION . ']', 0, $e);
        }
    }

    /** Complete une fiche a partir de son fragment XML, sans XMLReader::expand(). */
    private function lire(string $xml): ?array
    {
        $document = new DOMDocument();
        $erreurs = libxml_use_internal_errors(true);
        $charge = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($erreurs);
        if (!$charge || !$document->documentElement instanceof DOMElement) {
            return null;
        }
        $fiche = $document->documentElement;
        $xpath = new DOMXPath($document);
        $texte = function (string $chemin) use ($xpath, $fiche): ?string {
            $noeuds = $xpath->query($chemin, $fiche);
            if ($noeuds === false || $noeuds->length === 0) {
                return null;
            }
            $valeur = trim((string) $noeuds->item(0)->textContent);
            return $valeur === '' ? null : $valeur;
        };

        $data = [
            'numero_fiche' => (string) $texte('./NUMERO_FICHE'),
            'id_fiche' => $texte('./ID_FICHE'),
            'etat_fiche' => $texte('./ETAT_FICHE'),
            'objectifs' => $texte('./OBJECTIFS_CONTEXTE'),
            'activites' => $texte('./ACTIVITES_VISEES'),
            'capacites' => $texte('./CAPACITES_ATTESTEES'),
            'secteurs' => $texte('./SECTEURS_ACTIVITE'),
            'emplois' => $texte('./TYPE_EMPLOI_ACCESSIBLES'),
            'reglementations' => $texte('./REGLEMENTATIONS_ACTIVITES'),
            'niveau_maitrise' => $texte('./NIVEAU_MAITRISE_COMPETENCES'),
            'duree_enregistrement' => $texte('./DUREE_ENREGISTREMENT'),
            'duree_validite' => $texte('./DUREE_VALIDITE'),
            'renouvellement' => $texte('./MODALITES_RENOUVELLEMENT'),
            'validation_perimetre' => $texte('./VALIDATION_PARTIELLE_PERIMETRE'),
            'prerequis_entree' => $texte('./PREREQUIS_ENTREE_FORMATION'),
            'prerequis_validation' => $texte('./PREREQUIS_VALIDATION_CERTIFICATION'),
            'date_publication' => $texte('./DATE_DE_PUBLICATION'),
            'date_limite' => $texte('./DATE_LIMITE_DELIVRANCE'),
            'lien' => $texte('./LIEN_URL_DESCRIPTION'),
            'blocs' => 0,
            'idcc' => [],
            'partenaires' => [],
            'blocs_detail' => [],
        ];

        foreach ($xpath->query('./CODES_IDCC/IDCC', $fiche) ?: [] as $idcc) {
            $code = trim((string) $xpath->evaluate('string(./CODE)', $idcc));
            $libelle = trim((string) $xpath->evaluate('string(./LIBELLE)', $idcc));
            if ($code !== '') {
                $data['idcc'][] = ['code' => $code, 'libelle' => $libelle];
            }
        }
        foreach ($xpath->query('./PARTENAIRES/PARTENAIRE', $fiche) ?: [] as $partenaire) {
            $nom = trim((string) $xpath->evaluate('string(./NOM)', $partenaire));
            if ($nom === '') {
                $nom = trim((string) $partenaire->textContent);
            }
            if ($nom !== '') {
                $data['partenaires'][] = ['nom' => mb_substr($nom, 0, 500), 'siret' => trim((string) $xpath->evaluate('string(./SIRET)', $partenaire))];
            }
        }
        foreach ($xpath->query('./BLOCS_COMPETENCES/BLOC_COMPETENCES', $fiche) ?: [] as $bloc) {
            $code = trim((string) $xpath->evaluate('string(./CODE)', $bloc));
            if ($code === '') {
                continue;
            }
            $data['blocs_detail'][] = [
                'code' => $code,
                'libelle' => trim((string) $xpath->evaluate('string(./LIBELLE)', $bloc)),
                'activites' => trim((string) $xpath->evaluate('string(./ACTIVITES_VISEES)', $bloc)),
                'competences' => trim((string) $xpath->evaluate('string(./LISTE_COMPETENCES)', $bloc)),
                'modalites' => trim((string) $xpath->evaluate('string(./MODALITES_EVALUATION)', $bloc)),
                'prerequis_entree' => trim((string) $xpath->evaluate('string(./PREREQUIS_ENTREE_FORMATION_BLOC)', $bloc)),
                'prerequis_validation' => trim((string) $xpath->evaluate('string(./PREREQUIS_VALIDATION_BLOC)', $bloc)),
            ];
        }
        $data['blocs'] = count($data['blocs_detail']);
        return $data;
    }

    /**
     * Ecrit la fiche si son empreinte XML a change.
     * Retourne 'ecrite' (mise a jour faite), 'inchangee' (rien a faire) ou
     * 'absente' (fiche hors socle CSV : l XML ne cree jamais de fiche).
     */
    private function enregistrer(array $fiche): string
    {
        $empreinte = $this->empreinte($fiche);
        $sel = $this->pdo->prepare('SELECT xml_hash FROM rncp_certification WHERE numero_fiche = ?');
        $sel->execute([$fiche['numero_fiche']]);
        $existant = $sel->fetchColumn();
        if ($existant === false) {
            return 'absente';
        }
        if (is_string($existant) && $existant !== '' && hash_equals($existant, $empreinte)) {
            return 'inchangee';
        }

        $up = $this->pdo->prepare('UPDATE rncp_certification SET etat_fiche = ?, objectifs_contexte = ?, activites_visees = ?, '
            . 'capacites_attestees = ?, secteurs_activite = ?, type_emploi_accessibles = ?, reglementations_activites = ?, '
            . 'niveau_maitrise = ?, duree_enregistrement_mois = ?, duree_validite_mois = ?, modalites_renouvellement = ?, '
            . 'validation_partielle_perimetre = ?, prerequis_entree = ?, prerequis_validation = ?, date_publication = ?, '
            . 'date_limite_delivrance = ?, lien_url_description = ?, xml_hash = ? WHERE numero_fiche = ?');
        $up->execute([
            $fiche['etat_fiche'], $fiche['objectifs'], $fiche['activites'], $fiche['capacites'], $fiche['secteurs'],
            $fiche['emplois'], $fiche['reglementations'], $fiche['niveau_maitrise'],
            $this->entier($fiche['duree_enregistrement']), $this->entier($fiche['duree_validite']),
            $fiche['renouvellement'], $fiche['validation_perimetre'], $fiche['prerequis_entree'],
            $fiche['prerequis_validation'], $this->date($fiche['date_publication']), $this->date($fiche['date_limite']),
            $fiche['lien'], $empreinte, $fiche['numero_fiche'],
        ]);

        $bloc = $this->pdo->prepare('UPDATE rncp_bloc SET activites_visees = ?, liste_competences = ?, '
            . 'prerequis_entree = ?, prerequis_validation = ?, xml_hash = ? WHERE numero_fiche = ? AND code = ?');
        foreach ($fiche['blocs_detail'] as $detail) {
            $bloc->execute([
                $detail['activites'], $detail['competences'], $detail['prerequis_entree'], $detail['prerequis_validation'],
                hash('sha256', json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: ''),
                $fiche['numero_fiche'], $detail['code'],
            ]);
        }

        $this->pdo->prepare('DELETE FROM rncp_idcc WHERE numero_fiche = ?')->execute([$fiche['numero_fiche']]);
        $idcc = $this->pdo->prepare('INSERT IGNORE INTO rncp_idcc (numero_fiche, code, libelle) VALUES (?,?,?)');
        foreach ($fiche['idcc'] as $ligne) {
            $idcc->execute([$fiche['numero_fiche'], $ligne['code'], $ligne['libelle']]);
        }

        $this->pdo->prepare('DELETE FROM rncp_partenaire WHERE numero_fiche = ?')->execute([$fiche['numero_fiche']]);
        $part = $this->pdo->prepare('INSERT IGNORE INTO rncp_partenaire (numero_fiche, nom, siret) VALUES (?,?,?)');
        foreach ($fiche['partenaires'] as $ligne) {
            $part->execute([$fiche['numero_fiche'], $ligne['nom'], $ligne['siret'] === '' ? null : $ligne['siret']]);
        }
        return 'ecrite';
    }

    /**
     * Empreinte stable de tout ce que l XML ecrit pour une fiche : champs de la
     * fiche, blocs, IDCC et partenaires. L ordre est neutralise par tri, sinon un
     * simple changement d ordre dans le flux declencherait une reecriture.
     */
    private function empreinte(array $fiche): string
    {
        $canonique = [
            'etat_fiche' => $fiche['etat_fiche'],
            'objectifs' => $fiche['objectifs'],
            'activites' => $fiche['activites'],
            'capacites' => $fiche['capacites'],
            'secteurs' => $fiche['secteurs'],
            'emplois' => $fiche['emplois'],
            'reglementations' => $fiche['reglementations'],
            'niveau_maitrise' => $fiche['niveau_maitrise'],
            'duree_enregistrement' => $fiche['duree_enregistrement'],
            'duree_validite' => $fiche['duree_validite'],
            'renouvellement' => $fiche['renouvellement'],
            'validation_perimetre' => $fiche['validation_perimetre'],
            'prerequis_entree' => $fiche['prerequis_entree'],
            'prerequis_validation' => $fiche['prerequis_validation'],
            'date_publication' => $fiche['date_publication'],
            'date_limite' => $fiche['date_limite'],
            'lien' => $fiche['lien'],
        ];
        $blocs = $fiche['blocs_detail'];
        usort($blocs, static fn (array $a, array $b): int => strcmp((string) $a['code'], (string) $b['code']));
        $idcc = $fiche['idcc'];
        usort($idcc, static fn (array $a, array $b): int => strcmp((string) $a['code'], (string) $b['code']));
        $partenaires = $fiche['partenaires'];
        usort($partenaires, static fn (array $a, array $b): int => strcmp($a['nom'] . '|' . $a['siret'], $b['nom'] . '|' . $b['siret']));
        $charge = json_encode(
            ['fiche' => $canonique, 'blocs' => $blocs, 'idcc' => $idcc, 'partenaires' => $partenaires],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );
        return hash('sha256', is_string($charge) ? $charge : serialize($canonique));
    }

    /**
     * Nombre de fiches de l archive, compte une fois puis memorise a cote du
     * fichier : c est le vrai total affiche dans le journal et dans les mails.
     */
    private function totalFiches(string $xmlPath): int
    {
        $cache = $xmlPath . '.total';
        if (is_file($cache)) {
            $lu = (int) trim((string) file_get_contents($cache));
            if ($lu > 0) {
                return $lu;
            }
        }
        $poignee = @fopen($xmlPath, 'rb');
        if ($poignee === false) {
            return 0;
        }
        $total = 0;
        $reste = '';
        while (!feof($poignee)) {
            $bloc = fread($poignee, 4194304);
            if ($bloc === false || $bloc === '') {
                break;
            }
            $tampon = $reste . $bloc;
            $total += substr_count($tampon, '<FICHE');
            $reste = substr($tampon, -6);
        }
        fclose($poignee);
        if ($total > 0) {
            @file_put_contents($cache, (string) $total);
        }
        return $total;
    }

    private function entier(?string $valeur): ?int
    {
        return $valeur === null || $valeur === '' ? null : (int) $valeur;
    }

    private function date(?string $valeur): ?string
    {
        if ($valeur === null || $valeur === '') {
            return null;
        }
        $d = DateTimeImmutable::createFromFormat('Y-m-d', substr($valeur, 0, 10));
        return $d instanceof DateTimeImmutable ? $d->format('Y-m-d') : null;
    }

    private function startRun(string $sourceUrl, ?string $sourceDate, string $sha): int
    {
        $stmt = $this->pdo->prepare('INSERT INTO audit_import (source_kind, source_url, source_date, file_sha256, started_at, status) VALUES (?,?,?,?,NOW(),?)');
        $stmt->execute(['rncp_xml', $sourceUrl === '' ? null : $sourceUrl, $sourceDate, $sha, 'running']);
        return (int) $this->pdo->lastInsertId();
    }

    private function finishRun(int $runId, string $status, array $counts, ?string $message): void
    {
        $stmt = $this->pdo->prepare('UPDATE audit_import SET finished_at = NOW(), status = ?, rows_read = ?, rows_written = ?, message = ? WHERE id = ?');
        $stmt->execute([$status, $counts['fiches'] + $counts['ignorees'], $counts['fiches'], $message, $runId]);
    }
}
