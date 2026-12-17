<?php
declare(strict_types=1);

/**
 * Extraction du texte d un PDF en PHP pur, sans binaire externe.
 * Couvre les PDF des REAC : flux FlateDecode, polices simples et Type0 avec
 * table ToUnicode, mise en page reconstruite par ordonnee puis abscisse.
 * Le resultat n est pas un rendu fidele au caractere pres, mais suffisant pour
 * le parseur de REAC qui travaille ligne a ligne.
 */
final class PdfText
{
    /** Texte du PDF, une ligne par ligne visuelle. */
    public static function extraire(string $chemin): string
    {
        $brut = (string) @file_get_contents($chemin);
        if (strlen($brut) < 100 || strpos($brut, '%PDF') !== 0) {
            throw new RuntimeException('Fichier PDF illisible ou vide.');
        }

        $objets = [];
        $flux = [];
        self::lireObjets($brut, $objets, $flux);
        $objets += self::objetsCompresses($objets, $flux);

        $cmaps = [];
        foreach ($objets as $dict) {
            if (preg_match('#/ToUnicode\s+(\d+)\s+\d+\s+R#', $dict, $m)) {
                $ref = (int) $m[1];
                if (isset($flux[$ref]) && !isset($cmaps[$ref])) {
                    $cmaps[$ref] = self::parseCmap($flux[$ref]);
                }
            }
        }

        $polices = self::polices($objets, $cmaps);
        $pages = self::pagesContenu($objets, $flux);

        $morceaux = [];
        foreach ($pages as $contenu) {
            $texte = self::texteFlux($contenu, $polices);
            if (trim($texte) !== '') {
                $morceaux[] = $texte;
            }
        }
        $sortie = implode("\n", $morceaux);
        if (strlen(trim($sortie)) < 200) {
            throw new RuntimeException('Aucun texte extrait du PDF : document image ou police non decodee.');
        }
        return $sortie;
    }

    /** @param array<int, string> $objets @param array<int, string> $flux */
    private static function lireObjets(string $brut, array &$objets, array &$flux): void
    {
        if (!preg_match_all('/(?<![0-9])(\d+)\s+\d+\s+obj\b(.*?)endobj/s', $brut, $trouves, PREG_SET_ORDER)) {
            throw new RuntimeException('Structure PDF non reconnue.');
        }
        foreach ($trouves as $trouve) {
            $id = (int) $trouve[1];
            $corps = $trouve[2];
            $position = strpos($corps, 'stream');
            if ($position === false) {
                $objets[$id] = $corps;
                continue;
            }
            $dict = substr($corps, 0, $position);
            $donnees = substr($corps, $position + 6);
            $donnees = ltrim($donnees, "\r\n");
            $fin = strrpos($donnees, 'endstream');
            if ($fin !== false) {
                $donnees = substr($donnees, 0, $fin);
            }
            $objets[$id] = $dict;
            $decode = self::decoderFlux($donnees, $dict);
            if ($decode !== null) {
                $flux[$id] = $decode;
            }
        }
    }

    private static function decoderFlux(string $donnees, string $dict): ?string
    {
        if (stripos($dict, 'ASCII85Decode') !== false) {
            $donnees = self::ascii85($donnees);
        }
        if (stripos($dict, 'ASCIIHexDecode') !== false) {
            $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', $donnees);
            if (strlen($hex) % 2 === 1) {
                $hex .= '0';
            }
            $binaire = @hex2bin($hex);
            return $binaire === false ? null : $binaire;
        }
        if (stripos($dict, 'FlateDecode') !== false) {
            $gonfle = @gzuncompress($donnees);
            if ($gonfle === false) {
                $gonfle = @gzinflate($donnees);
            }
            return $gonfle === false ? null : $gonfle;
        }
        return stripos($dict, '/Filter') === false ? $donnees : null;
    }

    private static function ascii85(string $donnees): string
    {
        $donnees = (string) preg_replace('/\s+/', '', $donnees);
        $donnees = (string) preg_replace('/^<~|~>$/', '', $donnees);
        $sortie = '';
        $groupe = [];
        $longueur = strlen($donnees);
        for ($i = 0; $i < $longueur; $i++) {
            $c = $donnees[$i];
            if ($c === 'z' && $groupe === []) {
                $sortie .= "\0\0\0\0";
                continue;
            }
            $groupe[] = ord($c) - 33;
            if (count($groupe) === 5) {
                $valeur = 0;
                foreach ($groupe as $v) {
                    $valeur = $valeur * 85 + $v;
                }
                $sortie .= chr(($valeur >> 24) & 255) . chr(($valeur >> 16) & 255) . chr(($valeur >> 8) & 255) . chr($valeur & 255);
                $groupe = [];
            }
        }
        $reste = count($groupe);
        if ($reste > 0) {
            while (count($groupe) < 5) {
                $groupe[] = 84;
            }
            $valeur = 0;
            foreach ($groupe as $v) {
                $valeur = $valeur * 85 + $v;
            }
            $octets = chr(($valeur >> 24) & 255) . chr(($valeur >> 16) & 255) . chr(($valeur >> 8) & 255) . chr($valeur & 255);
            $sortie .= substr($octets, 0, $reste - 1);
        }
        return $sortie;
    }

    /**
     * Objets rangees dans les flux /ObjStm des PDF recents.
     *
     * @param array<int, string> $objets @param array<int, string> $flux
     * @return array<int, string>
     */
    private static function objetsCompresses(array $objets, array $flux): array
    {
        $trouves = [];
        foreach ($flux as $id => $donnees) {
            $dict = $objets[$id] ?? '';
            if (stripos($dict, '/ObjStm') === false) {
                continue;
            }
            if (!preg_match('#/N\s+(\d+)#', $dict, $mn) || !preg_match('#/First\s+(\d+)#', $dict, $mf)) {
                continue;
            }
            $premier = (int) $mf[1];
            if ($premier <= 0 || $premier > strlen($donnees)) {
                continue;
            }
            $entete = substr($donnees, 0, $premier);
            $paires = [];
            if (preg_match_all('/(\d+)\s+(\d+)/', $entete, $mp, PREG_SET_ORDER)) {
                foreach ($mp as $paire) {
                    $paires[] = [(int) $paire[1], (int) $paire[2]];
                }
            }
            $total = count($paires);
            for ($i = 0; $i < $total; $i++) {
                $debut = $premier + $paires[$i][1];
                $fin = $i + 1 < $total ? $premier + $paires[$i + 1][1] : strlen($donnees);
                if ($debut >= strlen($donnees)) {
                    continue;
                }
                $trouves[$paires[$i][0]] = substr($donnees, $debut, max(0, $fin - $debut));
            }
        }
        return $trouves;
    }

    /**
     * @param array<int, string> $objets @param array<int, array<int, string>> $cmaps
     * @return array<string, array{cmap: array<int, string>, deux: bool}>
     */
    private static function polices(array $objets, array $cmaps): array
    {
        $polices = [];
        foreach ($objets as $dict) {
            if (stripos($dict, '/Font') === false) {
                continue;
            }
            if (!preg_match('/\/Font\s*<<(.*?)>>/s', $dict, $m)) {
                continue;
            }
            if (!preg_match_all('#/([A-Za-z0-9_.+-]+)\s+(\d+)\s+\d+\s+R#', $m[1], $trouves, PREG_SET_ORDER)) {
                continue;
            }
            foreach ($trouves as $trouve) {
                $nom = $trouve[1];
                if (isset($polices[$nom])) {
                    continue;
                }
                $ref = (int) $trouve[2];
                $dictPolice = $objets[$ref] ?? '';
                $cmap = [];
                if (preg_match('#/ToUnicode\s+(\d+)\s+\d+\s+R#', $dictPolice, $mu)) {
                    $cmap = $cmaps[(int) $mu[1]] ?? [];
                }
                $polices[$nom] = ['cmap' => $cmap, 'deux' => stripos($dictPolice, '/Type0') !== false];
            }
        }
        return $polices;
    }

    /**
     * @param array<int, string> $objets @param array<int, string> $flux
     * @return string[]
     */
    private static function pagesContenu(array $objets, array $flux): array
    {
        $pages = [];
        foreach ($objets as $id => $dict) {
            if (!preg_match('#/Type\s*/Page\b#', $dict)) {
                continue;
            }
            $contenu = '';
            if (preg_match('#/Contents\s+(\d+)\s+\d+\s+R#', $dict, $m)) {
                $contenu = $flux[(int) $m[1]] ?? '';
            } elseif (preg_match('#/Contents\s*\[(.*?)\]#s', $dict, $m)) {
                if (preg_match_all('/(\d+)\s+\d+\s+R/', $m[1], $refs)) {
                    foreach ($refs[1] as $ref) {
                        $contenu .= $flux[(int) $ref] ?? '';
                    }
                }
            }
            if ($contenu !== '') {
                $pages[$id] = $contenu;
            }
        }
        ksort($pages);
        return array_values($pages);
    }

    /** @param array<string, array{cmap: array<int, string>, deux: bool}> $polices */
    private static function texteFlux(string $contenu, array $polices): string
    {
        $elements = [];
        $x = 0.0;
        $y = 0.0;
        $police = null;
        $operandes = [];
        $tableau = null;

        foreach (self::jetons($contenu) as $jeton) {
            $type = $jeton[0];
            if ($type === 'nombre' || $type === 'chaine' || $type === 'nom') {
                if ($tableau !== null) {
                    $tableau[] = $jeton;
                } else {
                    $operandes[] = $jeton;
                }
                continue;
            }
            if ($type === 'debut') {
                $tableau = [];
                continue;
            }
            if ($type === 'fin') {
                $operandes[] = ['tableau', $tableau ?? []];
                $tableau = null;
                continue;
            }

            $op = (string) $jeton[1];
            if ($op === 'Tf') {
                foreach ($operandes as $operande) {
                    if ($operande[0] === 'nom') {
                        $police = (string) $operande[1];
                    }
                }
            } elseif ($op === 'Tm') {
                $nombres = self::nombres($operandes);
                if (count($nombres) >= 6) {
                    $x = $nombres[4];
                    $y = $nombres[5];
                }
            } elseif ($op === 'Td' || $op === 'TD') {
                $nombres = self::nombres($operandes);
                if (count($nombres) >= 2) {
                    $x += $nombres[0];
                    $y += $nombres[1];
                }
            } elseif ($op === 'T*') {
                $y -= 12.0;
            } elseif ($op === 'Tj' || $op === "'" || $op === '"') {
                foreach ($operandes as $operande) {
                    if ($operande[0] === 'chaine') {
                        $elements[] = ['x' => $x, 'y' => $y, 't' => self::decoder((string) $operande[1], $polices[$police] ?? null)];
                    }
                }
            } elseif ($op === 'TJ') {
                foreach ($operandes as $operande) {
                    if ($operande[0] !== 'tableau') {
                        continue;
                    }
                    foreach ($operande[1] as $element) {
                        if ($element[0] === 'chaine') {
                            $elements[] = ['x' => $x, 'y' => $y, 't' => self::decoder((string) $element[1], $polices[$police] ?? null)];
                        }
                    }
                }
            }
            $operandes = [];
            $tableau = null;
        }

        return self::assembler($elements);
    }

    /** @param array<int, array{0: string, 1: mixed}> $jetons */
    private static function nombres(array $jetons): array
    {
        $nombres = [];
        foreach ($jetons as $jeton) {
            if ($jeton[0] === 'nombre') {
                $nombres[] = (float) $jeton[1];
            }
        }
        return $nombres;
    }

    /** @param array<int, array{x: float, y: float, t: string}> $elements */
    private static function assembler(array $elements): string
    {
        usort($elements, static function (array $a, array $b): int {
            $ordre = $b['y'] <=> $a['y'];
            return $ordre !== 0 ? $ordre : ($a['x'] <=> $b['x']);
        });

        $lignes = [];
        $courant = '';
        $courantY = null;
        foreach ($elements as $element) {
            $texte = str_replace(["\r", "\n"], ' ', $element['t']);
            if (trim($texte) === '') {
                continue;
            }
            if ($courantY === null || abs($courantY - $element['y']) > 2.5) {
                if (trim($courant) !== '') {
                    $lignes[] = trim($courant);
                }
                $courant = $texte;
                $courantY = $element['y'];
                continue;
            }
            $courant .= ' ' . $texte;
        }
        if (trim($courant) !== '') {
            $lignes[] = trim($courant);
        }

        $propre = [];
        foreach ($lignes as $ligne) {
            $ligne = (string) preg_replace('/[ \t]+/u', ' ', $ligne);
            if (trim($ligne) !== '') {
                $propre[] = trim($ligne);
            }
        }
        return implode("\n", $propre);
    }

    /** @return array<int, array{0: string, 1: mixed}> */
    private static function jetons(string $contenu): array
    {
        $jetons = [];
        $i = 0;
        $longueur = strlen($contenu);

        while ($i < $longueur) {
            $c = $contenu[$i];

            if ($c === '%') {
                while ($i < $longueur && $contenu[$i] !== "\n") {
                    $i++;
                }
                continue;
            }
            if (strpos(" \t\r\n\f\0", $c) !== false) {
                $i++;
                continue;
            }
            if ($c === '(') {
                $texte = '';
                $profondeur = 1;
                $i++;
                while ($i < $longueur && $profondeur > 0) {
                    $d = $contenu[$i];
                    if ($d === '\\') {
                        [$texte, $i] = self::echappe($contenu, $i, $texte);
                        continue;
                    }
                    if ($d === '(') {
                        $profondeur++;
                    } elseif ($d === ')') {
                        $profondeur--;
                        if ($profondeur === 0) {
                            $i++;
                            break;
                        }
                    }
                    $texte .= $d;
                    $i++;
                }
                $jetons[] = ['chaine', $texte];
                continue;
            }
            if ($c === '<' && $i + 1 < $longueur && $contenu[$i + 1] === '<') {
                $i += 2;
                while ($i + 1 < $longueur && !($contenu[$i] === '>' && $contenu[$i + 1] === '>')) {
                    $i++;
                }
                $i += 2;
                continue;
            }
            if ($c === '<') {
                $hex = '';
                $i++;
                while ($i < $longueur && $contenu[$i] !== '>') {
                    $hex .= $contenu[$i];
                    $i++;
                }
                $i++;
                $hex = (string) preg_replace('/[^0-9A-Fa-f]/', '', $hex);
                if (strlen($hex) % 2 === 1) {
                    $hex .= '0';
                }
                $binaire = @hex2bin($hex);
                $jetons[] = ['chaine', $binaire === false ? '' : $binaire];
                continue;
            }
            if ($c === '[') {
                $jetons[] = ['debut', '['];
                $i++;
                continue;
            }
            if ($c === ']') {
                $jetons[] = ['fin', ']'];
                $i++;
                continue;
            }
            if ($c === '/') {
                $nom = '';
                $i++;
                while ($i < $longueur && strpos(" \t\r\n\f\0/[]<>()%{}", $contenu[$i]) === false) {
                    $nom .= $contenu[$i];
                    $i++;
                }
                $jetons[] = ['nom', $nom];
                continue;
            }
            if (preg_match('/^[-+]?[0-9]*\.?[0-9]+/', substr($contenu, $i, 32), $m)) {
                $jetons[] = ['nombre', (float) $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            if (preg_match('/^[A-Za-z\'"*]+[0-9]*/', substr($contenu, $i, 32), $m)) {
                $jetons[] = ['op', $m[0]];
                $i += strlen($m[0]);
                continue;
            }
            $i++;
        }

        return $jetons;
    }

    /** @return array{0: string, 1: int} */
    private static function echappe(string $contenu, int $i, string $texte): array
    {
        $i++;
        $longueur = strlen($contenu);
        if ($i >= $longueur) {
            return [$texte, $i];
        }
        $c = $contenu[$i];
        $simples = ['n' => "\n", 'r' => "\r", 't' => "\t", 'b' => "\x08", 'f' => "\x0C", '(' => '(', ')' => ')', '\\' => '\\'];
        if (isset($simples[$c])) {
            return [$texte . $simples[$c], $i + 1];
        }
        if (strpos('01234567', $c) !== false) {
            $octal = '';
            while ($i < $longueur && strlen($octal) < 3 && strpos('01234567', $contenu[$i]) !== false) {
                $octal .= $contenu[$i];
                $i++;
            }
            return [$texte . chr(octdec($octal) & 255), $i];
        }
        if ($c === "\n") {
            return [$texte, $i + 1];
        }
        if ($c === "\r") {
            return [$texte, $i + ($i + 1 < $longueur && $contenu[$i + 1] === "\n" ? 2 : 1)];
        }
        return [$texte . $c, $i + 1];
    }

    /** @param array{cmap: array<int, string>, deux: bool}|null $police */
    private static function decoder(string $octets, ?array $police): string
    {
        if ($octets === '') {
            return '';
        }
        $cmap = $police['cmap'] ?? [];
        if ($cmap === []) {
            return self::latin1($octets);
        }
        $deux = (bool) ($police['deux'] ?? false) || max(array_keys($cmap)) > 255;
        $sortie = '';
        $longueur = strlen($octets);
        if ($deux) {
            for ($i = 0; $i + 1 < $longueur; $i += 2) {
                $code = (ord($octets[$i]) << 8) | ord($octets[$i + 1]);
                if (isset($cmap[$code])) {
                    $sortie .= $cmap[$code];
                }
            }
            return $sortie;
        }
        for ($i = 0; $i < $longueur; $i++) {
            $code = ord($octets[$i]);
            if (isset($cmap[$code])) {
                $sortie .= $cmap[$code];
            }
        }
        return $sortie;
    }

    private static function latin1(string $octets): string
    {
        $propre = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $octets);
        return (string) mb_convert_encoding($propre, 'UTF-8', 'ISO-8859-1');
    }

    /** @return array<int, string> */
    private static function parseCmap(string $donnees): array
    {
        $map = [];
        if (preg_match_all('/beginbfchar(.*?)endbfchar/s', $donnees, $blocs)) {
            foreach ($blocs[1] as $bloc) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $bloc, $paires, PREG_SET_ORDER)) {
                    foreach ($paires as $paire) {
                        $map[hexdec($paire[1])] = self::utf16($paire[2]);
                    }
                }
            }
        }
        if (preg_match_all('/beginbfrange(.*?)endbfrange/s', $donnees, $blocs)) {
            foreach ($blocs[1] as $bloc) {
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>/', $bloc, $plages, PREG_SET_ORDER)) {
                    foreach ($plages as $plage) {
                        $debut = (int) hexdec($plage[1]);
                        $fin = (int) hexdec($plage[2]);
                        $base = self::utf16($plage[3]);
                        for ($code = $debut; $code <= $fin && $code - $debut < 512; $code++) {
                            $map[$code] = self::decaler($base, $code - $debut);
                        }
                    }
                }
                if (preg_match_all('/<([0-9A-Fa-f]+)>\s*<([0-9A-Fa-f]+)>\s*\[(.*?)\]/s', $bloc, $listes, PREG_SET_ORDER)) {
                    foreach ($listes as $liste) {
                        $debut = (int) hexdec($liste[1]);
                        if (preg_match_all('/<([0-9A-Fa-f]+)>/', $liste[3], $cibles)) {
                            $rang = 0;
                            foreach ($cibles[1] as $cible) {
                                $map[$debut + $rang] = self::utf16($cible);
                                $rang++;
                            }
                        }
                    }
                }
            }
        }
        return $map;
    }

    private static function utf16(string $hex): string
    {
        if (strlen($hex) % 2 === 1) {
            $hex = '0' . $hex;
        }
        $binaire = @hex2bin($hex);
        if ($binaire === false || $binaire === '') {
            return '';
        }
        return (string) mb_convert_encoding($binaire, 'UTF-8', 'UTF-16BE');
    }

    private static function decaler(string $base, int $decalage): string
    {
        if ($base === '' || $decalage === 0) {
            return $base;
        }
        $caracteres = preg_split('//u', $base, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($caracteres === []) {
            return $base;
        }
        $dernier = array_pop($caracteres);
        $code = mb_ord($dernier, 'UTF-8');
        if ($code === false) {
            return $base;
        }
        $nouveau = mb_chr($code + $decalage, 'UTF-8');
        return implode('', $caracteres) . ($nouveau === false ? $dernier : $nouveau);
    }
}
