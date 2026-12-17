<?php
declare(strict_types=1);

/**
 * Lecture du journal du cron (tmp/cron.log) sans charger le fichier entier.
 * La lecture part de la fin, par blocs, et s arrete des que le nombre de lignes
 * demande est atteint : un journal de plusieurs centaines de Mo reste consultable.
 */
final class Journal
{
    private const TAILLE_BLOC = 65536;
    private const OCTETS_MAX = 8388608; // plafond de lecture par affichage

    public function __construct(private array $config) {}

    public function chemin(): string
    {
        return rtrim((string) $this->config['paths']['tmp'], '/') . '/cron.log';
    }

    public function present(): bool
    {
        return is_file($this->chemin());
    }

    public function taille(): int
    {
        return $this->present() ? (int) filesize($this->chemin()) : 0;
    }

    public function modifie(): ?int
    {
        return $this->present() ? (int) filemtime($this->chemin()) : null;
    }

    /**
     * Dernieres lignes du journal, de la plus ancienne a la plus recente.
     *
     * @return array{lignes: string[], examinees: int, tronque: bool}
     */
    public function dernieres(int $lignes, string $filtre = ''): array
    {
        $lignes = max(1, min(20000, $lignes));
        $resultat = ['lignes' => [], 'examinees' => 0, 'tronque' => false];
        $chemin = $this->chemin();
        if (!is_file($chemin)) {
            return $resultat;
        }
        $fh = fopen($chemin, 'rb');
        if ($fh === false) {
            return $resultat;
        }
        fseek($fh, 0, SEEK_END);
        $position = (int) ftell($fh);
        $reste = '';
        $gardees = array(); // de la plus recente a la plus ancienne
        $examinees = 0;
        $parcourus = 0;
        $complet = false;
        $filtre = trim($filtre);

        while ($position > 0) {
            $lecture = min(self::TAILLE_BLOC, $position);
            $position -= $lecture;
            fseek($fh, $position);
            $morceau = (string) fread($fh, $lecture);
            $parcourus += $lecture;
            $morceau .= $reste;
            $parties = explode("\n", $morceau);
            // La premiere tranche peut etre une ligne coupee : on la garde pour le bloc suivant.
            $reste = (string) array_shift($parties);
            for ($i = count($parties) - 1; $i >= 0; $i--) {
                $ligne = rtrim($parties[$i], "\r");
                if (trim($ligne) === '') {
                    continue;
                }
                $examinees++;
                if ($filtre === '' || stripos($ligne, $filtre) !== false) {
                    $gardees[] = $ligne;
                }
                if (count($gardees) >= $lignes) {
                    $complet = true;
                    break 2;
                }
            }
            if ($parcourus >= self::OCTETS_MAX) {
                $resultat['tronque'] = true;
                break;
            }
        }

        // Debut du fichier atteint : la tranche restante est la premiere ligne.
        if (!$complet && $position === 0 && trim($reste) !== '') {
            $ligne = rtrim($reste, "\r");
            $examinees++;
            if ($filtre === '' || stripos($ligne, $filtre) !== false) {
                $gardees[] = $ligne;
            }
        }

        fclose($fh);
        $resultat['lignes'] = array_reverse($gardees);
        $resultat['examinees'] = $examinees;
        return $resultat;
    }
}
