<?php
declare(strict_types=1);

final class Http
{
    public function __construct(private string $userAgent, private int $timeout = 90) {}

    public function get(string $url): string
    {
        $body = @file_get_contents($url, false, $this->context());
        if ($body === false) {
            throw new RuntimeException('Telechargement impossible : ' . $url);
        }
        return $body;
    }

    public function json(string $url): array
    {
        $data = json_decode($this->get($url), true);
        if (!is_array($data)) {
            throw new RuntimeException('Reponse JSON invalide : ' . $url);
        }
        return $data;
    }

    /**
     * Telechargement en flux : le fichier n est jamais charge entierement en memoire.
     */
    public function toFile(string $url, string $path): string
    {
        $input = @fopen($url, 'rb', false, $this->context());
        if ($input === false) {
            throw new RuntimeException('Telechargement impossible : ' . $url);
        }
        $output = fopen($path, 'wb');
        if ($output === false) {
            fclose($input);
            throw new RuntimeException('Ecriture impossible : ' . $path);
        }
        $hash = hash_init('sha256');
        while (!feof($input)) {
            $chunk = fread($input, 1048576);
            if ($chunk === false || $chunk === '') {
                break;
            }
            hash_update($hash, $chunk);
            fwrite($output, $chunk);
        }
        fclose($input);
        fclose($output);
        return hash_final($hash);
    }

    private function context()
    {
        return stream_context_create([
            'http' => [
                'header' => 'User-Agent: ' . $this->userAgent . "\r\n",
                'timeout' => $this->timeout,
                'follow_location' => 1,
                'max_redirects' => 5,
            ],
        ]);
    }
}
