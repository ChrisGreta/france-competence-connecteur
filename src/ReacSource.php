<?php
declare(strict_types=1);

/**
 * Récupération du REAC.
 * Voie automatique : la route d export de France Compétences, qui exige deux identifiants
 * (fiche et activité) lus dans la page de la fiche.
 * Voie manuelle : un PDF fourni par l utilisateur, toujours prioritaire.
 */
final class ReacSource
{
    private const FICHE = 'https://www.francecompetences.fr/recherche/rncp/';

    public function __construct(private Http $http, private array $config) {}

    /** @return array{fiche_id:int,activite_id:int,url:string} */
    public function resolveExportUrl(string $numeroFiche): array
    {
        $slug = (string) preg_replace('/[^0-9]/', '', $numeroFiche);
        $pages = [
            self::FICHE . $slug . '/',
            'https://www.francecompetences.fr/recherche/RNCP/' . $slug,
        ];
        $derniere = '';
        foreach ($pages as $page) {
            try {
                $html = $this->http->get($page);
            } catch (Throwable $e) {
                $derniere = $page . ' : ' . $e->getMessage();
                continue;
            }
            if (preg_match('#wp-json/api/v1/activity/export/(\d+)/(\d+)#', $html, $m)) {
                return [
                    'fiche_id' => (int) $m[1],
                    'activite_id' => (int) $m[2],
                    'url' => 'https://www.francecompetences.fr/wp-json/api/v1/activity/export/' . $m[1] . '/' . $m[2],
                ];
            }
            $derniere = $page . ' : aucun lien d export dans la page';
        }
        throw new RuntimeException('Lien d export introuvable (' . $derniere . '). Deposer le PDF a la main.');
    }

    public function download(string $numeroFiche, string $directory): array
    {
        $target = $this->resolveExportUrl($numeroFiche);
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Dossier impossible : ' . $directory);
        }
        $dossier = rtrim($directory, '/') . '/' . $numeroFiche;
        if (!is_dir($dossier) && !mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException('Dossier impossible : ' . $dossier);
        }
        $path = $dossier . '/telecharge-' . date('YmdHis') . '.pdf';
        $hash = $this->http->toFile($target['url'], $path);
        usleep(((int) ($this->config['reac']['delay_ms'] ?? 800)) * 1000);
        return ['path' => $path, 'sha256' => $hash, 'url' => $target['url']];
    }
}
