<?php
declare(strict_types=1);

final class View
{
    public static function e($value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
    }

    /** Decoupe un champ texte du RNCP en lignes utiles, sans puces ni numerotation. */
    public static function liste(?string $texte): array
    {
        $lignes = [];
        foreach (preg_split('/\r\n|\r|\n/', (string) $texte) ?: [] as $ligne) {
            $ligne = trim($ligne);
            $ligne = (string) preg_replace('/^[-–—•*·]+\s*/u', '', $ligne);
            $ligne = (string) preg_replace('/^\d{1,2}[.)\-]\s*/u', '', $ligne);
            $ligne = trim($ligne);
            if ($ligne === '') {
                continue;
            }
            // Competences collees dans un meme paragraphe : on coupe devant un verbe a
            // l infinitif (er, ir, re) qui commence par une majuscule.
            $morceaux = preg_split('/\s+(?=[A-ZÉÈÀÂÎÔÛÇ][a-zéèêàâîïôûùç-]+(?:er|ir|re)\b)/u', $ligne) ?: [$ligne];
            foreach ($morceaux as $morceau) {
                $morceau = trim($morceau, " \t,;.");
                if (mb_strlen($morceau) > 8 && !in_array($morceau, $lignes, true)) {
                    $lignes[] = $morceau;
                }
            }
        }
        return $lignes;
    }

    public static function header(string $title, bool $authenticated = true, string $page = ''): void
    {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: no-referrer');
        header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' data:");
        echo '<!doctype html><html lang="fr"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<title>' . self::e($title) . ' — Base tampon RNCP</title>';
        echo '<style>'
            . 'body{font-family:system-ui,-apple-system,sans-serif;margin:0;background:#f6f8fb;color:#1b2430}'
            . 'header{background:#14304a;color:#fff;padding:.9rem 1.5rem;display:flex;gap:1.2rem;align-items:center;flex-wrap:wrap}'
            . 'header a{color:#cfe0f0;text-decoration:none;font-size:14px}header a:hover,header a.on{color:#fff}'
            . 'header .brand{font-weight:600;font-size:16px;color:#fff;margin-right:.5rem}'
            . 'main{max-width:1180px;margin:1.5rem auto;padding:0 1.2rem}'
            . 'h1{font-size:20px;margin:.2rem 0 1rem}h2{font-size:16px;margin:1.6rem 0 .6rem}'
            . 'table{border-collapse:collapse;width:100%;background:#fff;font-size:14px;box-shadow:0 1px 2px rgba(20,48,74,.08)}'
            . 'th,td{border-bottom:1px solid #e3e9f0;padding:.5rem .6rem;text-align:left;vertical-align:top}'
            . 'th{background:#eef3f8;font-weight:600}tr:hover td{background:#fafcfe}'
            . 'form.filters{display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem}'
            . 'input,select,button{font-size:14px;padding:.4rem .55rem;border:1px solid #c7d3e0;border-radius:4px;background:#fff}'
            . 'button{background:#14304a;color:#fff;border-color:#14304a;cursor:pointer}'
            . 'button.ghost{background:#fff;color:#14304a}button.danger{background:#8a2a2a;border-color:#8a2a2a}'
            . 'button.small{padding:.15rem .45rem;font-size:12px}'
            . '.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:.8rem;margin-bottom:1.2rem}'
            . '.card{background:#fff;border:1px solid #e3e9f0;border-radius:6px;padding:.8rem}'
            . '.card .n{font-size:24px;font-weight:600;color:#14304a}.card .l{font-size:12px;color:#5b6b7c;text-transform:uppercase;letter-spacing:.03em}'
            . '.tag{display:inline-block;padding:.08rem .4rem;border-radius:3px;background:#eef2f7;font-size:12px}'
            . '.tag.ok{background:#e3f3e6;color:#20602c}.tag.warn{background:#fdf0dc;color:#7a5211}.tag.ko{background:#f7e3e3;color:#7a2222}'
            . '.msg{background:#e3f3e6;border-left:3px solid #2f7a3f;padding:.6rem .8rem;margin-bottom:1rem;font-size:14px}'
            . '.err{background:#f7e3e3;border-left:3px solid #8a2a2a;padding:.6rem .8rem;margin-bottom:1rem;font-size:14px}'
            . '.muted{color:#5b6b7c;font-size:13px}'
            . '.login{max-width:380px;margin:12vh auto;background:#fff;padding:1.6rem;border-radius:8px;box-shadow:0 4px 18px rgba(20,48,74,.12)}'
            . 'ul.items{margin:.2rem 0 .6rem 1.1rem;padding:0}ul.items li{margin:.15rem 0;font-size:13px}'
            . 'pre.journal{background:#101820;color:#dfe8f0;padding:.9rem 1rem;border-radius:6px;overflow:auto;max-height:70vh;font-size:12px;line-height:1.45;white-space:pre-wrap;word-break:break-word;margin:0}'
            . '</style></head><body>';

        if ($authenticated) {
            $pages = [
                'dashboard' => 'Tableau de bord',
                'certifications' => 'Certifications',
                'liens' => 'Liens REAC',
                'etiquettes' => 'Étiquettes',
                'imports' => 'Imports',
                'maj' => 'Mise à jour',
                'mail' => 'Mail',
                'journal' => 'Journal',
                'favoris' => 'Favoris',
            ];
            echo '<header><span class="brand">Base tampon RNCP</span>';
            foreach ($pages as $key => $label) {
                $class = $page === $key ? ' class="on"' : '';
                echo '<a href="?p=' . self::e($key) . '"' . $class . '>' . self::e($label) . '</a>';
            }
            echo '<a href="?logout=1" style="margin-left:auto">Déconnexion</a></header>';
        }
        echo '<main>';
    }

    public static function footer(): void
    {
        echo '</main></body></html>';
    }

    public static function csrfField(string $token): string
    {
        return '<input type="hidden" name="csrf" value="' . self::e($token) . '">';
    }
}
