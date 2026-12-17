<?php
declare(strict_types=1);

/**
 * Origine des données RNCP : l'export complet publié sur data.gouv.fr.
 * Aucune API par fiche n'existe ; on récupère donc l'archive du jour.
 */
final class RncpSource
{
    private const DATASET = 'https://www.data.gouv.fr/api/1/datasets/repertoire-national-des-certifications-professionnelles-et-repertoire-specifique/';

    public function __construct(private Http $http) {}

    /**
     * @param string $format csv ou xml
     * @return array{title:string,date:string,url:string,filesize:int|null,version:string}
     */
    public function latestExport(string $format = 'csv'): array
    {
        $dataset = $this->http->json(self::DATASET);
        $best = null;
        foreach ((array) ($dataset['resources'] ?? []) as $resource) {
            $title = trim((string) ($resource['title'] ?? ''));
            $date = null;
            $version = '';
            if ($format === 'xml') {
                if (!preg_match('/^export-fiches-rncp-v(\d+)-(\d+)-(\d{4}-\d{2}-\d{2})\.zip$/i', $title, $m)) {
                    continue;
                }
                $version = $m[1] . '.' . $m[2];
                $date = $m[3];
            } else {
                if (!preg_match('/^export-fiches-csv-(\d{4}-\d{2}-\d{2})\.zip$/i', $title, $m)) {
                    continue;
                }
                $date = $m[1];
            }
            $candidate = [
                'title' => $title,
                'date' => $date,
                'url' => (string) ($resource['url'] ?? ''),
                'filesize' => isset($resource['filesize']) ? (int) $resource['filesize'] : null,
                'version' => $version,
            ];
            if ($best === null
                || $candidate['date'] > $best['date']
                || ($candidate['date'] === $best['date'] && version_compare($candidate['version'], $best['version'], '>'))) {
                $best = $candidate;
            }
        }
        if ($best === null || $best['url'] === '') {
            throw new RuntimeException('Aucun export CSV trouvé sur le jeu de données.');
        }
        return $best;
    }

    public function download(array $export, string $directory): array
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException('Dossier temporaire impossible : ' . $directory);
        }
        $path = $directory . '/' . $export['title'];
        $hash = $this->http->toFile($export['url'], $path);
        return ['path' => $path, 'sha256' => $hash, 'date' => $export['date'], 'url' => $export['url']];
    }
}
