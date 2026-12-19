<?php
declare(strict_types=1);

/** Horaires officiels par niveau, pour les certifications issues d un programme. */
final class Horaire
{
    /** @return array{heures_hebdo:float,semaines:int,heures_annuelles:float,matiere:string,reference:?string}|null */
    public static function pour(PDO $pdo, string $niveauCode, ?string $matiere = null): ?array
    {
        $sql = 'SELECT matiere, heures_hebdo, semaines, heures_annuelles, reference
                  FROM ref_horaire WHERE niveau_code = ?';
        $params = [$niveauCode];
        if ($matiere !== null && $matiere !== '') {
            $sql .= ' AND matiere = ?';
            $params[] = $matiere;
        }
        $sql .= ' ORDER BY heures_hebdo DESC LIMIT 1';
        try {
            $req = $pdo->prepare($sql);
            $req->execute($params);
            $ligne = $req->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            return null;
        }
        if (!is_array($ligne)) {
            return null;
        }
        return [
            'matiere' => (string) $ligne['matiere'],
            'heures_hebdo' => (float) $ligne['heures_hebdo'],
            'semaines' => (int) $ligne['semaines'],
            'heures_annuelles' => (float) $ligne['heures_annuelles'],
            'reference' => $ligne['reference'] !== null ? (string) $ligne['reference'] : null,
        ];
    }

    public static function libelle(array $horaire): string
    {
        $hebdo = rtrim(rtrim(number_format($horaire['heures_hebdo'], 2, ',', ''), '0'), ',');
        return $hebdo . ' h par semaine sur ' . $horaire['semaines'] . ' semaines, soit '
            . rtrim(rtrim(number_format($horaire['heures_annuelles'], 1, ',', ''), '0'), ',') . ' h par an';
    }
}
