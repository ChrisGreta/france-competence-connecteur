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

    /** Connaissances du programme, reprises mot pour mot du BO n° 9 du 29/02/2024. */
    public const CONNAISSANCES = [
        'T1' => [
            ['L’évolution des OST', 10, 'Les éléments qui participent à l’évolution des besoins (invention, innovation, développement durable)'],
            ['L’évolution des OST', 20, 'La fonction technique, le principe technique'],
            ['L’évolution des OST', 30, 'La famille et la lignée d’OST'],
            ['L’évolution des OST', 40, 'Les contraintes sociétales'],
            ['L’évolution des OST', 50, 'Les grands types d’apprentissage des intelligences artificielles et leurs usages possibles (géolocalisation, identification, calcul, traduction, etc.)'],
            ['L’évolution des OST', 60, 'Les incidences sociétales, notamment l’étude du biais et de l’effet de l’usage d’une intelligence artificielle (IA)'],
            ['Usages et impacts sociétaux du numérique', 10, 'Système d’information et stockage des données : o fichiers informatiques (fichier texte, fichier image, fichier de type tableur ou CSV) et dossiers, arborescence ; o extension et format de fichiers, droits d’écriture et de lecture sur les fichiers ; o unité de quantité d’information : bit, octet et leurs multiples ; o ordre de grandeur de la taille d’un fichier image, d’un fichier son, d’une vidéo'],
            ['Usages et impacts sociétaux du numérique', 20, 'Cybersécurité : protection des données personnelles, traces numériques (témoins de connexion, géolocalisation), identification, authentification, respect de la propriété intellectuelle'],
            ['Usages et impacts sociétaux du numérique', 30, 'Cyberviolence : usurpation d’identité, usage détourné'],
            ['Usages et impacts sociétaux du numérique', 40, 'Informations et données : mener une recherche ou une veille d’information'],
            ['Usages et impacts sociétaux du numérique', 50, 'Environnement numérique : évoluer dans un environnement numérique'],
            ['Usages et impacts sociétaux du numérique', 60, 'Communication et collaboration : s’insérer dans un environnement numérique'],
            ['Usages et impacts sociétaux du numérique', 70, 'Communication et collaboration : interagir'],
            ['Usages et impacts sociétaux du numérique', 80, 'Protection et sécurité : protéger les données personnelles et la vie privée'],
            ['Usages et impacts sociétaux du numérique', 90, 'Protection et sécurité : protéger la santé, le bien-être et l’environnement'],
            ['L’OST dans son environnement', 10, 'Les interacteurs extérieurs : usagers, données, autres objets, éléments de l’environnement ; les modes de représentation : croquis, schéma, graphique, algorithme, modélisation'],
            ['L’OST dans son environnement', 20, 'Les contraintes : prise en compte des exigences issues des normes ou d’un cahier des charges, labels et certifications ; l’ergonomie liée à l’usage'],
            ['L’OST dans son environnement', 30, 'Création de contenus : développer des documents textuels'],
            ['L’OST dans son environnement', 40, 'Création de contenus : développer des documents multimédias'],
            ['Le choix d’un OST dans un contexte de développement durable', 10, 'Les composantes d’une notice et d’une documentation technique et leur organisation'],
            ['Le choix d’un OST dans un contexte de développement durable', 20, 'L’indice énergétique et l’indice de réparabilité'],
            ['Le choix d’un OST dans un contexte de développement durable', 30, 'Les impacts environnementaux (indicateurs : air, eau, sol et santé)'],
            ['Le choix d’un OST dans un contexte de développement durable', 40, 'Les piliers du développement durable et les différentes étapes du cycle de vie d’un OST'],
            ['Le choix d’un OST dans un contexte de développement durable', 50, 'Les critères de choix : la qualité, l’efficacité énergétique, la durabilité, la recyclabilité'],
            ['La performance des OST', 10, 'Les critères de performance d’un OST (grandeurs mesurables : vitesse, autonomie énergétique, etc.)'],
            ['La performance des OST', 20, 'Information et données : mener une recherche et une veille d’informations'],
            ['Mathématiques', 1870, 'Grandeurs et mesures : calculer avec des grandeurs mesurables ; exprimer les résultats dans les unités adaptées.'],
            ['Sciences de la vie et de la Terre', 950, 'la planète Terre, l’environnement et l’activité humaine : identifier les principales incidences de l’activité humaine, les bénéfices et les risques, à la surface de la Terre'],
            ['Sciences de la vie et de la Terre', 960, 'la planète Terre, l’environnement et l’activité humaine : envisager ou justifier des comportements responsables face à l’environnement et à la préservation des ressources limitées de la planète'],
            ['Physique-chimie', 930, 'L’énergie, ses transferts et ses conversions : identifier les sources, les transferts, les types de conversions et les formes d’énergie'],
        ],
        'T2' => [
            ['Fonctions, solutions, constituants de la chaine d’énergie', 10, 'Les différentes formes d’énergie : électrique, cinétique, potentielle, thermique, lumineuse'],
            ['Fonctions, solutions, constituants de la chaine d’énergie', 20, 'Les conversions d’énergie des constituants suivants : moteur électrique, lampe, radiateur, génératrice, vérin'],
            ['Fonctions, solutions, constituants de la chaine d’énergie', 30, 'Les fonctions des constituants suivants : batterie, relais/interrupteur'],
            ['Fonctions, solutions, constituants de la chaine d’énergie', 40, 'Les mécanismes de transmission et de transformation de mouvements (engrenages, courroies, chaînes)'],
            ['Matériaux et procédés', 10, 'Les caractéristiques et les propriétés des principaux matériaux'],
            ['Matériaux et procédés', 20, 'Les caractéristiques des procédés de mise en forme disponibles dans le laboratoire'],
            ['Matériaux et procédés', 30, 'Les étapes du cycle de vie d’un OST : extraction, traitement, fabrication, assemblage, utilisation, fin de vie, transport ; l’incidence environnementale'],
            ['Fonctions, solutions, constituants de la chaîne d’information', 10, 'Les fonctions des constituants suivants : capteurs (température, présence, distance, etc.), microcontrôleur, composants d’une interface entre l’humain et la machine (IHM) : boutons, afficheurs, etc'],
            ['Structuration et traitement des données', 10, 'Vocabulaire des données : objet / descripteur / collection (liste) / type (mot/chaîne de caractères, nombre et booléen) / données structurées'],
            ['Structuration et traitement des données', 20, 'Représentation des données : o le bit : élément minimum d’information, représentation par les symboles 0 et 1 ; o représentation des booléens, des mots (code ASCII étendu), des nombres entiers naturels'],
            ['Structuration et traitement des données', 30, 'Traitement des données : mise en forme et traitement de données (calculs, filtre, tri) dans un logiciel (tableur)'],
            ['La circulation de l’information dans un réseau informatique', 10, 'Un réseau local, le réseau mondial (Internet)'],
            ['La circulation de l’information dans un réseau informatique', 20, 'Le rôle d’un terminal, d’une carte réseau, des liaisons (filaires ou non filaires), d’un commutateur, d’un routeur, d’un serveur'],
            ['La circulation de l’information dans un réseau informatique', 30, 'Le rôle et la structure d’une adresse IP, le rôle des tables de routage'],
            ['La circulation de l’information dans un réseau informatique', 40, 'Le débit et les ordres de grandeur associés'],
            ['La circulation de l’information dans un réseau informatique', 50, 'Information et données : mener une recherche ou une veille d’information'],
            ['La circulation de l’information dans un réseau informatique', 60, 'Communication et collaboration : partager et publier'],
            ['La circulation de l’information dans un réseau informatique', 70, 'Communication et collaboration : collaborer'],
            ['La circulation de l’information dans un réseau informatique', 80, 'Environnement numérique : évoluer dans un environnement numérique'],
            ['Le dépannage et la réparation', 10, 'La fiabilité, la durabilité, l’indice de réparabilité'],
            ['Le dépannage et la réparation', 20, 'Les règles usuelles de sécurité et de mise en œuvre des moyens de réalisation au sein d’un atelier de fabrication collaboratif ; o les équipements de protection individuelle ; o l’outillage manuel ; o l’appareillage de prototypage, de réalisation, de fabrication'],
            ['Le dépannage et la réparation', 30, 'La technologie et les caractéristiques des composants à remplacer : capteurs, actionneurs, composants, microcontrôleurs, générateurs'],
            ['Le dépannage et la réparation', 40, 'Les procédés d’obtention de pièce (ajout et enlèvement de matière), de mise en forme (pliage, thermoformage) et d’assemblage (fixe et démontable)'],
            ['Le dépannage et la réparation', 50, 'Les moyens de production : découpe au laser, centre d’usinage, fabrication additive (imprimante 3D)'],
            ['Le dépannage et la réparation', 60, 'Les moyens de prototypage électronique : plaque d’essai, fils, composants électroniques, générateurs'],
            ['Le dépannage et la réparation', 70, 'Les modes de sollicitation des matériaux (flexion, torsion)'],
            ['Le dépannage et la réparation', 80, 'Les conductibilités électrique et thermique ; la disponibilité, la valorisation, le recyclage des matériaux'],
            ['Le dépannage et la réparation', 90, 'Information et données : mener une recherche ou une veille d’information'],
            ['La programmation d’une nouvelle fonctionnalité', 10, 'Algorithmique et programmation : o instruction d’affectation, variable (type mot, nombre et booléen) ; o opérateurs arithmétiques et logiques (ET, OU, NON) ; o instruction conditionnelle ; o instructions itératives ; o structure de données « listes » afin de stocker des données issues du programme pour les parcourir et les traiter ; o séquences (bloc) d’instructions ; o événement ; o déclenchement d’une séquence d’instructions par un événement ; o entrées ou sorties d’un programme (données issues par exemple de capteurs IHM et sorties pouvant être en'],
            ['La programmation d’une nouvelle fonctionnalité', 20, 'Programmation graphique par blocs'],
            ['La programmation d’une nouvelle fonctionnalité', 30, 'Création de contenus : programmer'],
            ['Mathématiques', 1870, 'organisation et gestion des données, fonctions : interpréter, représenter et traiter des données.'],
            ['Mathématiques', 1880, 'algorithmique et programmation : écrire, mettre au point, exécuter un programme.'],
            ['Sciences de la vie et de la Terre', 950, 'La planète Terre, l’environnement et l’activité humaine : identifier les principaux effets de l’activité humaine, bénéfices et risques, à la surface de la Terre'],
            ['Physique-chimie', 930, 'l’énergie, ses transferts et ses conversions : identifier les sources, les transferts, les types de conversions et les formes d’énergie'],
            ['Physique-chimie', 940, 'mouvements et interactions : caractériser un mouvement ; des signaux pour observer et communiquer : caractériser différents types de signaux'],
            ['Physique-chimie', 950, 'mouvements et interactions : caractériser un mouvement'],
        ],
        'T3' => [
            ['La gestion de projet technique', 10, 'Le diagramme de planification des tâches : notion de tâches, durée et contraintes entre tâches'],
            ['La gestion de projet technique', 20, 'Les étapes d’un projet, le rôle d’une revue de projet'],
            ['La gestion de projet technique', 30, 'L’écoconception. Connaissances des deux autres thèmes à remobiliser'],
            ['La gestion de projet technique', 40, 'Les différentes étapes du cycle de vie d’un OST'],
            ['La gestion de projet technique', 50, 'Les contraintes sociétales'],
            ['La gestion de projet technique', 60, 'L’incidence environnementale'],
            ['La gestion de projet technique', 70, 'Les piliers du développement durable. Le prototypage de solutions'],
            ['La modélisation et la fabrication', 10, 'Les instruments de mesure. Connaissances des deux autres thèmes à remobiliser'],
            ['La modélisation et la fabrication', 20, 'Les règles usuelles de sécurité et de mise en œuvre des moyens de réalisation au sein d’un atelier de fabrication collaboratif'],
            ['La modélisation et la fabrication', 30, 'Les moyens de production : découpe au laser, centre d’usinage, fabrication additive (imprimante 3D). Les objets communicants'],
            ['La programmation des OST', 10, 'La modularité : sous-programme, fonction'],
            ['La programmation des OST', 20, 'La structuration d’un programme (organisation, modularité, commentaires)'],
            ['La programmation des OST', 30, 'Informations et données : gérer et traiter des données'],
            ['La programmation des OST', 40, 'Communication et collaboration : partager et publier'],
            ['La programmation des OST', 50, 'Communication et collaboration : collaborer'],
            ['La programmation des OST', 60, 'Création de contenus : développer des documents visuels et sonores'],
            ['La programmation des OST', 70, 'Création de contenus : programmer'],
            ['La programmation des OST', 80, 'Environnement numérique : résoudre des problèmes techniques'],
            ['Mathématiques', 1870, 'organisation et gestion de données, fonctions : interpréter, représenter et traiter des données ;'],
            ['Mathématiques', 1880, 'algorithmique et programmation : écrire, mettre au point et exécuter un programme simple.'],
            ['Physique-chimie', 930, 'l’énergie, ses transferts et ses conversions : réaliser des circuits électriques simples et exploiter les lois de l’électricité'],
            ['Physique-chimie', 940, 'mouvements et interactions : modéliser une action exercée sur un objet par une force caractérisée par une direction, un sens et une valeur'],
        ],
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

        // Connaissances officielles, rattachées au thème dont elles relèvent.
        $conn = 0;
        try {
            $supprConn = $pdo->prepare("DELETE FROM ref_connaissance WHERE bloc_id = ? AND origine = 'bo'");
            foreach ($blocs as $idBloc) {
                $supprConn->execute([(int) $idBloc]);
            }
            $existeConn = $pdo->prepare('SELECT id FROM ref_connaissance WHERE bloc_id = ? AND CONVERT(libelle USING utf8mb4) = ? LIMIT 1');
            $creerConn = $pdo->prepare("INSERT INTO ref_connaissance (bloc_id, groupe, libelle, ordre, origine) VALUES (?, ?, ?, ?, 'bo')");
            foreach (self::CONNAISSANCES as $codeTheme => $items) {
                $blocId = $blocs[$codeTheme] ?? 0;
                if ($blocId === 0) {
                    continue;
                }
                foreach ($items as $item) {
                    [$groupe, $rangConn, $libelleConn] = $item;
                    $existeConn->execute([$blocId, $libelleConn]);
                    if ($existeConn->fetchColumn() !== false) {
                        continue;
                    }
                    $creerConn->execute([$blocId, $groupe, $libelleConn, $rangConn]);
                    $conn++;
                }
            }
        } catch (Throwable $e) {
            // table absente : le découpage reste valable
        }

        // Le programme est désormais découpé : le document quitte l état « extrait ».
        $pdo->prepare("UPDATE doc_document SET statut = 'parse' WHERE code = 'EN-TECH-C4'")->execute();

        return ['fiche' => $fiche, 'themes' => $themes, 'competences' => $competences, 'connaissances' => $conn];
    }
}
