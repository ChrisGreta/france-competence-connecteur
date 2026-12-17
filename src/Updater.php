<?php
declare(strict_types=1);

/**
 * Mise a jour du projet par archive zip telechargee par URL.
 * L empreinte SHA-256 est obligatoire : elle lie l archive a la version annoncee.
 * Le contenu est inspecte (version, journal, README, fichiers modifies) avant
 * toute ecriture ; config.php et tmp/ ne sont jamais remplaces.
 */
final class Updater
{
    private const DOSSIER_ARCHIVE = 'rncp-tampon';
    private const TAILLE_MAX = 52428800; // 50 Mo

    public function __construct(private array $config, private string $racine) {}

    public function dossierTravail(): string
    {
        $dir = rtrim((string) $this->config['paths']['tmp'], '/') . '/updates';
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new RuntimeException('Dossier de mise a jour impossible : ' . $dir);
        }
        return $dir;
    }

    /**
     * @return array{path: string, sha256: string, taille: int}
     */
    public function telecharger(string $url, string $empreinte): array
    {
        $url = $this->normaliserUrl((string) $url);
        $empreinte = strtolower(trim($empreinte));
        if (!preg_match('#^https://#i', $url)) {
            throw new RuntimeException('URL attendue en https.');
        }
        if (!preg_match('/^[0-9a-f]{64}$/', $empreinte)) {
            throw new RuntimeException('Empreinte SHA-256 attendue : 64 caracteres hexadecimaux.');
        }
        $cheminUrl = (string) parse_url($url, PHP_URL_PATH);
        $nom = preg_replace('/[^a-z0-9._-]+/i', '-', basename($cheminUrl !== '' ? $cheminUrl : 'archive.zip')) ?: 'archive.zip';
        if (!str_ends_with(strtolower($nom), '.zip')) {
            $nom .= '.zip';
        }
        $chemin = $this->dossierTravail() . '/' . $nom;
        $http = new Http(
            (string) ($this->config['http']['user_agent'] ?? 'rncp-tampon'),
            (int) ($this->config['http']['timeout'] ?? 90)
        );
        $sha = $http->toFile($url, $chemin);
        $entete = (string) @file_get_contents($chemin, false, null, 0, 4);
        if ($entete !== "PK\x03\x04") {
            @unlink($chemin);
            throw new RuntimeException('Le lien ne renvoie pas une archive zip : page de partage ou page d erreur. Coller le lien direct du fichier.');
        }
        if (!hash_equals($empreinte, $sha)) {
            @unlink($chemin);
            throw new RuntimeException('Empreinte differente : attendu ' . $empreinte . ', obtenu ' . $sha . '.');
        }
        $taille = (int) filesize($chemin);
        if ($taille > self::TAILLE_MAX) {
            @unlink($chemin);
            throw new RuntimeException('Archive trop volumineuse : 50 Mo maximum.');
        }
        return ['path' => $chemin, 'sha256' => $sha, 'taille' => $taille];
    }

    /** Archive fournie par televersement : ni URL, ni empreinte a saisir. */
    public function deposer(array $fichier): array
    {
        $erreur = (int) ($fichier['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($erreur !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Televersement refuse (code ' . $erreur . ').');
        }
        $tmp = (string) ($fichier['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            throw new RuntimeException('Fichier recu invalide.');
        }
        $taille = (int) ($fichier['size'] ?? 0);
        if ($taille <= 0 || $taille > self::TAILLE_MAX) {
            throw new RuntimeException('Archive vide ou trop volumineuse : 50 Mo maximum.');
        }
        $entete = (string) @file_get_contents($tmp, false, null, 0, 4);
        if ($entete !== "PK\x03\x04") {
            throw new RuntimeException('Le fichier n est pas une archive zip.');
        }
        $nom = preg_replace('/[^a-z0-9._-]+/i', '-', basename((string) ($fichier['name'] ?? 'archive.zip'))) ?: 'archive.zip';
        if (!str_ends_with(strtolower($nom), '.zip')) {
            $nom .= '.zip';
        }
        $chemin = $this->dossierTravail() . '/' . $nom;
        if (!move_uploaded_file($tmp, $chemin)) {
            throw new RuntimeException('Ecriture impossible dans ' . $this->dossierTravail() . '.');
        }
        return ['path' => $chemin, 'sha256' => (string) hash_file('sha256', $chemin), 'taille' => (int) filesize($chemin)];
    }

    public function versionInstallee(): string
    {
        $fichier = $this->racine . '/version.txt';
        return is_file($fichier) ? trim((string) file_get_contents($fichier)) : 'inconnue';
    }

    /**
     * @return array{version: string, readme: string, journal: string, total: int, ajoutes: string[], modifies: string[], identiques: int}
     */
    public function analyser(string $chemin): array
    {
        $zip = $this->ouvrir($chemin);
        $fichiers = $this->inventaire($zip);
        $lire = static function (string $nom) use ($zip): string {
            $contenu = $zip->getFromName(self::DOSSIER_ARCHIVE . '/' . $nom);
            return is_string($contenu) ? $contenu : '';
        };
        $version = trim($lire('version.txt'));
        $readme = $lire('README.md');
        $journal = $lire('CHANGELOG.md');

        $ajoutes = [];
        $modifies = [];
        $identiques = 0;
        foreach ($fichiers as $relatif => $taille) {
            if ($relatif === 'config.php' || str_starts_with($relatif, 'tmp/')) {
                continue;
            }
            $local = $this->racine . '/' . $relatif;
            $contenu = $zip->getFromName(self::DOSSIER_ARCHIVE . '/' . $relatif);
            if (!is_file($local)) {
                $ajoutes[] = $relatif;
            } elseif (!is_string($contenu) || sha1_file($local) !== sha1($contenu)) {
                $modifies[] = $relatif;
            } else {
                $identiques++;
            }
        }
        $zip->close();
        sort($ajoutes);
        sort($modifies);
        return [
            'version' => $version,
            'readme' => $readme,
            'journal' => $journal,
            'total' => count($fichiers),
            'ajoutes' => $ajoutes,
            'modifies' => $modifies,
            'identiques' => $identiques,
        ];
    }

    /**
     * @return array{ecrits: int, sauvegarde: string}
     */
    public function appliquer(string $chemin): array
    {
        $travail = $this->dossierTravail();
        $staging = $travail . '/staging-' . date('YmdHis');
        if (!mkdir($staging, 0775, true) && !is_dir($staging)) {
            throw new RuntimeException('Dossier de travail impossible.');
        }
        $zip = $this->ouvrir($chemin);
        if (!$zip->extractTo($staging)) {
            $zip->close();
            throw new RuntimeException('Extraction impossible.');
        }
        $zip->close();

        $source = $staging . '/' . self::DOSSIER_ARCHIVE;
        if (!is_dir($source)) {
            $source = $staging;
        }
        $sauvegarde = $travail . '/sauvegarde-' . date('Ymd-His');
        $ecrits = 0;
        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterateur as $element) {
            $cheminSource = $element->getPathname();
            $relatif = str_replace('\\', '/', substr($cheminSource, strlen($source) + 1));
            if ($relatif === '' || $relatif === 'config.php' || str_starts_with($relatif, 'tmp/')) {
                continue;
            }
            $destination = $this->racine . '/' . $relatif;
            if ($element->isDir()) {
                if (!is_dir($destination) && !mkdir($destination, 0775, true) && !is_dir($destination)) {
                    throw new RuntimeException('Dossier impossible : ' . $destination);
                }
                continue;
            }
            $dossierCible = dirname($destination);
            if (!is_dir($dossierCible) && !mkdir($dossierCible, 0775, true) && !is_dir($dossierCible)) {
                throw new RuntimeException('Dossier impossible : ' . $dossierCible);
            }
            if (is_file($destination)) {
                $copie = $sauvegarde . '/' . $relatif;
                if (!is_dir(dirname($copie))) {
                    @mkdir(dirname($copie), 0775, true);
                }
                @copy($destination, $copie);
            }
            if (!@copy($cheminSource, $destination)) {
                throw new RuntimeException('Ecriture impossible : ' . $destination);
            }
            $ecrits++;
        }
        $this->nettoyer($staging);
        return ['ecrits' => $ecrits, 'sauvegarde' => $sauvegarde];
    }

    /** Date de derniere ecriture de version.txt, ou null si le fichier manque. */
    public function dateVersion(): ?int
    {
        $fichier = $this->racine . '/version.txt';
        if (!is_file($fichier)) {
            return null;
        }
        $date = filemtime($fichier);
        return $date === false ? null : $date;
    }

    /** Debut du CHANGELOG.md installe, borne en taille et coupe sur une ligne entiere. */
    public function journalInstalle(int $max = 8000): string
    {
        $fichier = $this->racine . '/CHANGELOG.md';
        if (!is_file($fichier)) {
            return '';
        }
        $contenu = (string) @file_get_contents($fichier, false, null, 0, max(1000, $max));
        $derniere = strrpos($contenu, "\n");
        if ($derniere !== false && strlen($contenu) >= $max) {
            $contenu = substr($contenu, 0, $derniere);
        }
        return trim($contenu);
    }

    private function nettoyer(string $dossier): void
    {
        if (!is_dir($dossier)) {
            return;
        }
        $iterateur = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dossier, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterateur as $element) {
            $element->isDir() ? @rmdir($element->getPathname()) : @unlink($element->getPathname());
        }
        @rmdir($dossier);
    }

    /** Lien de partage : la cible reelle est dans le parametre file du fragment. */
    private function normaliserUrl(string $url): string
    {
        $url = trim($url);
        $parties = parse_url($url);
        if (!is_array($parties) || empty($parties['host'])) {
            return $url;
        }
        $blocs = [];
        if (!empty($parties['fragment'])) {
            $blocs[] = (string) $parties['fragment'];
        }
        if (!empty($parties['query'])) {
            $blocs[] = (string) $parties['query'];
        }
        foreach ($blocs as $bloc) {
            parse_str($bloc, $parametres);
            if (!isset($parametres['file']) || !is_string($parametres['file'])) {
                continue;
            }
            $cible = $parametres['file'];
            if (str_starts_with($cible, '/')) {
                $port = isset($parties['port']) ? ':' . $parties['port'] : '';
                return ($parties['scheme'] ?? 'https') . '://' . $parties['host'] . $port . $cible;
            }
            if (preg_match('#^https://#i', $cible)) {
                return $cible;
            }
        }
        return $url;
    }

    private function ouvrir(string $chemin): ZipArchive
    {
        if (!is_file($chemin)) {
            throw new RuntimeException('Archive absente.');
        }
        $zip = new ZipArchive();
        if ($zip->open($chemin) !== true) {
            throw new RuntimeException('Archive illisible.');
        }
        return $zip;
    }

    /**
     * @return array<string, int>
     */
    private function inventaire(ZipArchive $zip): array
    {
        $fichiers = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nom = (string) $zip->getNameIndex($i);
            if ($nom === '' || str_ends_with($nom, '/')) {
                continue;
            }
            if (str_contains($nom, '..')) {
                throw new RuntimeException('Chemin suspect dans l archive : ' . $nom);
            }
            $relatif = $nom;
            if (str_starts_with($nom, self::DOSSIER_ARCHIVE . '/')) {
                $relatif = substr($nom, strlen(self::DOSSIER_ARCHIVE) + 1);
            }
            $fichiers[$relatif] = (int) ($zip->statIndex($i)['size'] ?? 0);
        }
        if (!isset($fichiers['public/index.php'])) {
            throw new RuntimeException('Archive inattendue : public/index.php absent.');
        }
        return $fichiers;
    }
}
