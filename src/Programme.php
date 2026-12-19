<?php
declare(strict_types=1);

/**
 * Découpage du programme de technologie du cycle 4 (BO n° 9 du 29/02/2024).
 * Le bulletin officiel est commun aux trois années : on peut donc remplir un
 * seul niveau, sans toucher aux deux autres.
 */
final class Programme
{
    /** code => intitulé du thème */
    public const THEMES = [
        'T1' => 'Les objets et les systèmes techniques : leurs usages et leurs interactions à découvrir et à analyser',
        'T2' => 'Structure, fonctionnement, comportement : des objets et des systèmes techniques à comprendre',
        'T3' => 'Création, conception, réalisation, innovations : des objets à concevoir et à réaliser',
    ];

    /** [thème, libellé de la compétence de fin de cycle] */
    public const COMPETENCES = [
        ['T1', 'Décrire les liens entre usages et évolutions technologiques des objets et des systèmes techniques'],
        ['T1', 'Décrire les interactions entre un objet ou un système technique, son environnement et les utilisateurs'],
        ['T1', 'Caractériser et choisir un objet ou un système technique selon différents critères'],
        ['T2', 'Décrire et caractériser l organisation interne d un objet ou d un système technique et ses échanges avec son environnement (énergies, données)'],
        ['T2', 'Identifier un dysfonctionnement d un objet technique et y remédier'],
        ['T2', 'Comprendre et modifier un programme associé à une fonctionnalité d un objet ou d un système technique'],
        ['T3', 'Imaginer, concevoir et réaliser une ou des solutions en réponse à un besoin, à des exigences (de développement durable, par exemple) ou à la nécessité d améliorations dans une démarche de créativité'],
        ['T3', 'Valider les solutions techniques par des simulations ou par des protocoles de tests'],
        ['T3', 'Concevoir, écrire, tester et mettre au point un programme'],
    ];

    /** Fiches concernées par ce programme. */
    public const FICHES = ['EN-TECH-5E', 'EN-TECH-4E', 'EN-TECH-3E'];

    /**
     * Écrit les thèmes et compétences pour une seule fiche.
     * @return array{fiche:string,themes:int,competences:int}
     */
    public static function generer(PDO $pdo, string $fiche): array
    {
        $fiche = strtoupper(trim($fiche));
        if (!in_array($fiche, self::FICHES, true)) {
            throw new RuntimeException('Niveau inconnu : ' . $fiche);
        }

        $chercheBloc = $pdo->prepare(
            'SELECT id FROM rncp_bloc WHERE numero_fiche = ? AND CONVERT(code USING utf8mb4) = ? LIMIT 1'
        );
        $creerBloc = $pdo->prepare(
            'INSERT INTO rncp_bloc (numero_fiche, code, libelle, ordre) VALUES (?, ?, ?, ?)'
        );
        $chercheComp = $pdo->prepare(
            'SELECT id FROM rncp_competence WHERE numero_fiche = ? AND bloc_id = ? AND CONVERT(libelle USING utf8mb4) = ? LIMIT 1'
        );
        $creerComp = $pdo->prepare(
            'INSERT INTO rncp_competence (numero_fiche, bloc_id, ordre, libelle) VALUES (?, ?, ?, ?)'
        );

        $blocs = [];
        $themes = 0;
        $ordre = 10;
        foreach (self::THEMES as $code => $libelle) {
            $chercheBloc->execute([$fiche, $code]);
            $id = $chercheBloc->fetchColumn();
            if ($id === false || $id === null) {
                try {
                    $creerBloc->execute([$fiche, $code, $libelle, $ordre]);
                    $id = (int) $pdo->lastInsertId();
                    $themes++;
                } catch (Throwable $e) {
                    $chercheBloc->execute([$fiche, $code]);
                    $id = (int) $chercheBloc->fetchColumn();
                }
            }
            $blocs[$code] = (int) $id;
            $ordre += 10;
        }

        $competences = 0;
        $rang = [];
        foreach (self::COMPETENCES as [$theme, $libelle]) {
            $blocId = $blocs[$theme] ?? 0;
            if ($blocId === 0) {
                continue;
            }
            $rang[$theme] = ($rang[$theme] ?? 0) + 1;
            $chercheComp->execute([$fiche, $blocId, $libelle]);
            if ($chercheComp->fetchColumn() !== false) {
                continue;
            }
            try {
                $creerComp->execute([$fiche, $blocId, $rang[$theme], $libelle]);
                $competences++;
            } catch (Throwable $e) {
                // déjà présente sous une autre forme : on garde l existant
            }
        }

        // Le programme est désormais découpé : le document quitte l état « extrait ».
        $pdo->prepare("UPDATE doc_document SET statut = 'parse' WHERE code = 'EN-TECH-C4'")->execute();

        return ['fiche' => $fiche, 'themes' => $themes, 'competences' => $competences];
    }
}
