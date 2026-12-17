<?php
declare(strict_types=1);

/**
 * Recherche de referentiels REAC classiques sur le web.
 * L AFPA est privilegiee, puis les sites institutionnels.
 */
final class ReacSearch
{
    private const HOTES_PRIORITAIRES = ['afpa.fr', 'travail-emploi.gouv.fr', 'francecompetences.fr'];

    public function __construct(private Http $http, private array $config)
    {
    }

    /**
     * @return array<int, array{url: string, titre: string, domaine: string, prioritaire: bool}>
     */
    public static function afpaUrl(string $intitule): string
    {
        $base = 'https://www.banque.di.afpa.fr/EspaceEmployeursCandidatsActeurs/recherche-detaillee/tous';
        $intitule = trim($intitule);
        return $intitule === '' ? $base : $base . '/' . rawurlencode($intitule);
    }

    public function rechercher(string $intitule, string $numero = ''): array
    {
        $intitule = trim($intitule);
        $variantes = [];
        if ($intitule !== '') {
            $variantes[] = '"RÉFÉRENTIEL EMPLOI ACTIVITÉS COMPÉTENCES" "' . $intitule . '" filetype:pdf';
            $variantes[] = 'RÉFÉRENTIEL EMPLOI ACTIVITÉS COMPÉTENCES ' . $intitule . ' pdf';
            $variantes[] = 'REAC ' . $intitule . ' pdf';
        } else {
            $variantes[] = '"RÉFÉRENTIEL EMPLOI ACTIVITÉS COMPÉTENCES" filetype:pdf';
            $variantes[] = 'REAC titre professionnel pdf';
        }
        $bruts = [];
        foreach ($variantes as $requete) {
            $bruts = $this->google($requete);
            if (count($bruts) < 3) {
                $bruts = array_merge($bruts, $this->duckduckgo($requete));
            }
            if (count($bruts) >= 3) {
                break;
            }
        }
        $vus = [];
        $candidats = [];
        foreach ($bruts as $brut) {
            $url = trim((string) ($brut['url'] ?? ''));
            if ($url === '' || !preg_match('~\.pdf(\?|$)~i', $url)) {
                continue;
            }
            if (isset($vus[$url])) {
                continue;
            }
            $vus[$url] = true;
            $hote = strtolower((string) parse_url($url, PHP_URL_HOST));
            $prioritaire = false;
            foreach (self::HOTES_PRIORITAIRES as $suffixe) {
                if ($hote === $suffixe || str_ends_with($hote, '.' . $suffixe)) {
                    $prioritaire = true;
                    break;
                }
            }
            $candidats[] = [
                'url' => $url,
                'titre' => trim((string) ($brut['titre'] ?? $url)),
                'domaine' => $hote,
                'prioritaire' => $prioritaire,
            ];
        }
        usort($candidats, static function (array $a, array $b): int {
            return [$b['prioritaire'], $a['domaine']] <=> [$a['prioritaire'], $b['domaine']];
        });
        return array_slice($candidats, 0, 8);
    }

    /**
     * Telecharge un candidat et verifie qu il s agit bien d un PDF.
     */
    public function telecharger(string $url, string $repertoire): string
    {
        if (!preg_match('~^https?://~i', $url)) {
            throw new RuntimeException('Adresse invalide.');
        }
        $contenu = $this->http->get($url);
        if (strncmp($contenu, '%PDF', 4) !== 0) {
            throw new RuntimeException('La source ne renvoie pas un PDF.');
        }
        if (!is_dir($repertoire) && !mkdir($repertoire, 0775, true) && !is_dir($repertoire)) {
            throw new RuntimeException('Dossier temporaire inaccessible.');
        }
        $chemin = rtrim($repertoire, '/') . '/reac.pdf';
        if (file_put_contents($chemin, $contenu) === false) {
            throw new RuntimeException('Ecriture du PDF impossible.');
        }
        return $chemin;
    }

    /**
     * @return array<int, array{url: string, titre: string}>
     */
    private function google(string $requete): array
    {
        $cle = (string) ($this->config['search']['google_key'] ?? '');
        $moteur = (string) ($this->config['search']['google_cx'] ?? '');
        if ($cle === '' || $moteur === '') {
            return [];
        }
        $url = 'https://www.googleapis.com/customsearch/v1?key=' . rawurlencode($cle)
            . '&cx=' . rawurlencode($moteur)
            . '&num=10&q=' . rawurlencode($requete);
        try {
            $json = json_decode($this->http->get($url), true);
        } catch (Throwable $e) {
            return [];
        }
        $resultats = [];
        foreach ((array) ($json['items'] ?? []) as $item) {
            $resultats[] = [
                'url' => (string) ($item['link'] ?? ''),
                'titre' => (string) ($item['title'] ?? ''),
            ];
        }
        return $resultats;
    }

    /**
     * @return array<int, array{url: string, titre: string}>
     */
    private function duckduckgo(string $requete): array
    {
        $url = 'https://html.duckduckgo.com/html/?q=' . rawurlencode($requete);
        try {
            $html = $this->http->get($url);
        } catch (Throwable $e) {
            return [];
        }
        $resultats = [];
        if (str_contains($html, 'anomaly-modal') || str_contains($html, 'challenge-form')) {
            return [];
        }
        if (preg_match_all('~<a[^>]+class="result__a"[^>]+href="([^"]+)"[^>]*>(.*?)</a>~is', $html, $trouves, PREG_SET_ORDER)) {
            foreach ($trouves as $ligne) {
                $lien = html_entity_decode($ligne[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
                if (str_contains($lien, 'uddg=')) {
                    parse_str((string) parse_url($lien, PHP_URL_QUERY), $parametres);
                    $lien = (string) ($parametres['uddg'] ?? $lien);
                }
                $resultats[] = [
                    'url' => $lien,
                    'titre' => trim(strip_tags(html_entity_decode($ligne[2], ENT_QUOTES | ENT_HTML5, 'UTF-8'))),
                ];
            }
        }
        return $resultats;
    }
}
