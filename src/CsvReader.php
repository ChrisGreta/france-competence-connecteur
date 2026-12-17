<?php
declare(strict_types=1);

final class CsvReader
{
    /**
     * Lit un CSV séparé par des points-virgules, entêtes en première ligne.
     * @return Generator<array<string,string>>
     */
    public static function rows(string $path): Generator
    {
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Fichier illisible : ' . $path);
        }
        $headers = [];
        $first = true;
        while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
            if ($row === [null] || $row === []) {
                continue;
            }
            if ($first) {
                $row[0] = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]);
                $headers = array_map(static fn ($h): string => trim((string) $h), $row);
                $first = false;
                continue;
            }
            if (count($row) === 1 && trim((string) $row[0]) === '') {
                continue;
            }
            $data = [];
            foreach ($headers as $i => $name) {
                if ($name === '') {
                    continue;
                }
                $data[$name] = trim((string) ($row[$i] ?? ''));
            }
            yield $data;
        }
        fclose($handle);
    }

    public static function headers(string $path): array
    {
        foreach (self::rows($path) as $row) {
            return array_keys($row);
        }
        return [];
    }
}
