<?php
declare(strict_types=1);

/**
 * Check-lists des compétences du programme de collège.
 * Elles sont propres à un niveau : la 5e, la 4e et la 3e ont les leurs.
 */
final class Checklist
{
    public const TYPES = [
        'critere' => 'Critère de réussite',
        'savoir_faire' => 'Savoir-faire',
        'savoir' => 'Savoir',
    ];

    /** @return array<string, list<array{id:int,libelle:string}>> */
    public static function lister(PDO $pdo, int $competenceId, string $niveau): array
    {
        $resultat = ['critere' => [], 'savoir_faire' => [], 'savoir' => []];
        try {
            $req = $pdo->prepare('SELECT id, type, libelle, origine FROM ref_checklist
                                   WHERE competence_id = ? AND niveau_code = ?
                                   ORDER BY type, ordre, id');
            $req->execute([$competenceId, $niveau]);
            foreach ($req->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
                $type = (string) $ligne['type'];
                if (isset($resultat[$type])) {
                    $resultat[$type][] = ['id' => (int) $ligne['id'], 'libelle' => (string) $ligne['libelle'], 'origine' => (string) ($ligne['origine'] ?? 'saisie')];
                }
            }
        } catch (Throwable $e) {
            return $resultat;
        }
        return $resultat;
    }

    public static function total(array $listes): int
    {
        return count($listes['critere'] ?? []) + count($listes['savoir_faire'] ?? []) + count($listes['savoir'] ?? []);
    }

    public static function ajouter(PDO $pdo, int $competenceId, string $niveau, string $type, string $libelle): bool
    {
        $libelle = trim($libelle);
        if ($libelle === '' || !isset(self::TYPES[$type])) {
            throw new RuntimeException('Élément incomplet.');
        }
        $ordre = $pdo->prepare('SELECT COALESCE(MAX(ordre), 0) + 10 FROM ref_checklist
                                 WHERE competence_id = ? AND niveau_code = ? AND type = ?');
        $ordre->execute([$competenceId, $niveau, $type]);
        $suivant = (int) $ordre->fetchColumn();
        $req = $pdo->prepare("INSERT INTO ref_checklist (competence_id, niveau_code, type, libelle, ordre, origine)
                              VALUES (?, ?, ?, ?, ?, 'saisie')
                              ON DUPLICATE KEY UPDATE ordre = ordre");
        $req->execute([$competenceId, $niveau, $type, mb_substr($libelle, 0, 500), $suivant]);
        return $req->rowCount() > 0;
    }

    public static function supprimer(PDO $pdo, int $id): void
    {
        $pdo->prepare('DELETE FROM ref_checklist WHERE id = ?')->execute([$id]);
    }
}
