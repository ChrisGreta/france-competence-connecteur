<?php
declare(strict_types=1);

/**
 * Parse le texte du REAC (sortie de pdftotext -layout).
 * Une fiche compétence = description, contexte, critères, savoir-faire, savoirs.
 */
final class ReacParser
{
    public function parse(string $text): array
    {
        $lines = $this->clean($text);
        $starts = [];
        foreach ($lines as $i => $line) {
            if (preg_match('/^FICHE COMPÉTENCE PROFESSIONNELLE N° (\d+)$/u', $line, $m)) {
                $starts[] = ['index' => $i, 'numero' => (int) $m[1]];
            }
        }
        $transversal = null;
        foreach ($lines as $i => $line) {
            if (preg_match('/^FICHE DES COMPÉTENCES TRANSVERSALES/u', $line)) {
                $transversal = $i;
                break;
            }
        }

        $competences = [];
        foreach ($starts as $k => $start) {
            $end = $starts[$k + 1]['index'] ?? ($transversal ?? count($lines));
            $block = array_slice($lines, $start['index'], $end - $start['index']);
            $competences[] = $this->parseBlock($start['numero'], $block);
        }
        return $competences;
    }

    private function parseBlock(int $numero, array $block): array
    {
        $marks = $this->marks($block);
        $titre = '';
        for ($i = 1; $i < count($block); $i++) {
            if ($block[$i] !== '') {
                $titre = $block[$i];
                break;
            }
        }
        $description = $this->slice($block, $marks['desc'] ?? 0, $marks['ctx'] ?? count($block));
        $contexte = $this->slice($block, $marks['ctx'] ?? 0, $marks['crit'] ?? count($block));
        $criteres = $this->slice($block, $marks['crit'] ?? 0, $marks['sf'] ?? count($block));
        $items = $this->slice($block, $marks['sf'] ?? 0, count($block));

        $savoirs = [];
        $savoirFaire = [];
        foreach ($items as $item) {
            if (preg_match('/^\(\*\)/', $item)) {
                continue;
            }
            if (preg_match('/^(Connaissance|Premier niveau de connaissance)\b/iu', $item)) {
                $savoirs[] = $item;
            } else {
                $savoirFaire[] = $item;
            }
        }

        return [
            'numero' => $numero,
            'libelle' => $titre,
            'description' => implode(' ', $description),
            'contexte' => implode(' ', $contexte),
            'criteres' => $criteres,
            'savoir_faire' => $savoirFaire,
            'savoirs' => $savoirs,
        ];
    }

    private function marks(array $block): array
    {
        $marks = [];
        foreach ($block as $i => $line) {
            if (!isset($marks['desc']) && preg_match('/^Description de la compétence/u', $line)) {
                $marks['desc'] = $i;
            } elseif (!isset($marks['ctx']) && preg_match('/^Contexte\(s\) professionnel/u', $line)) {
                $marks['ctx'] = $i;
            } elseif (!isset($marks['crit']) && preg_match('/^Critères de performance/u', $line)) {
                $marks['crit'] = $i;
            } elseif (!isset($marks['sf']) && preg_match('/^Savoir-faire techniques/u', $line)) {
                $marks['sf'] = $i;
            }
        }
        return $marks;
    }

    private function slice(array $block, int $from, int $to): array
    {
        if ($to <= $from) {
            return [];
        }
        $out = [];
        for ($i = $from + 1; $i < $to; $i++) {
            if (($block[$i] ?? '') !== '') {
                $out[] = $block[$i];
            }
        }
        return $out;
    }

    /** @return string[] */
    private function clean(string $text): array
    {
        $text = str_replace(["\f", "\xC2\xA0"], ['', ' '], $text);
        $raw = preg_split('/\r\n|\r|\n/', $text) ?: [];

        $lines = [];
        foreach ($raw as $line) {
            $line = rtrim($line);
            $trimmed = trim($line);
            if ($trimmed === '') {
                $lines[] = '';
                continue;
            }
            if ($this->isFurniture($trimmed)) {
                continue;
            }
            $last = count($lines) - 1;
            $previous = $last >= 0 ? $lines[$last] : '';
            if ($previous !== '' && preg_match('/^[a-zà-öø-ÿ]/u', $trimmed)) {
                $lines[$last] = rtrim($previous) . ' ' . $trimmed;
            } else {
                $lines[] = $trimmed;
            }
        }
        $out = [];
        foreach ($lines as $line) {
            if ($line === '' && ($out === [] || end($out) === '')) {
                continue;
            }
            $out[] = $line;
        }
        while ($out !== [] && end($out) === '') {
            array_pop($out);
        }
        return $out;
    }

    private function isFurniture(string $line): bool
    {
        if (preg_match('/^SIGLE\b/', $line)) {
            return true;
        }
        if (preg_match('/^AD\s+REAC\s+TP-/', $line)) {
            return true;
        }
        if (preg_match('/TP-\d{5}\s+\d{2}\s+\d{2}\/\d{2}\/\d{4}\s+\d{2}\/\d{2}\/\d{4}\s+\d+\/\d+/', $line)) {
            return true;
        }
        return (bool) preg_match('/^\d+\/\d+$/', $line);
    }
}
