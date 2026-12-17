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
            . '.card.tint-reac{border-left:4px solid #2f7a3f;background:#f6fbf7}'
            . '.card.tint-propose{border-left:4px dashed #c8871c;background:#fffaf1}'
            . '.card.tint-none{border-left:4px solid #c7d3e0}'
            . 'ul.items li.src{list-style:none;margin-left:-1.1rem;padding:.15rem .45rem;background:#eef7ef;border-left:2px solid #2f7a3f;border-radius:2px}'
            . 'ul.items li.src.propose{background:#fdf4e6;border-left-color:#c8871c}'
            . '.tag.src{background:#dbefdf;color:#20602c;margin-right:.35rem;font-size:11px}'
            . '.tag.src.propose{background:#fbeacd;color:#7a5211}'
            . '.legende{display:flex;gap:1rem;flex-wrap:wrap;margin:.1rem 0 .8rem;font-size:12px;color:#5b6b7c}'
            . '.legende span::before{content:"";display:inline-block;width:.65rem;height:.65rem;border-radius:2px;margin-right:.32rem;vertical-align:middle}'
            . '.legende .l-reac::before{background:#2f7a3f}'
            . '.legende .l-propose::before{background:#c8871c}'
            . '.legende .l-rncp::before{background:#c7d3e0}'
            . '.card>summary{cursor:pointer;font-size:14px}.card[open]>summary{margin-bottom:.2rem}'
            . 'tr.reac-oui td{background:#f1f8f2}tr.reac-oui:hover td{background:#e8f3ea}'
            . '.pager{display:flex;gap:.35rem;align-items:center;flex-wrap:wrap;margin:.9rem 0;font-size:13px}'
            . '.pager a{padding:.15rem .5rem;border:1px solid #c7d3e0;border-radius:4px;background:#fff;text-decoration:none;color:#14304a}'
            . '.pager .cur{padding:.15rem .55rem;background:#14304a;color:#fff;border-radius:4px}'
            . 'dialog#reac-apercu{width:min(1100px,94vw);max-width:94vw;border:1px solid #c7d3e0;border-radius:8px;padding:.8rem;box-shadow:0 10px 40px rgba(20,48,74,.25)}'
            . 'dialog#reac-apercu::backdrop{background:rgba(20,48,74,.45)}'
            . '.fiche-tete{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:1.2rem;align-items:start;margin-bottom:1rem}'
            . '.fiche-tete .col-gauche .card{margin:0}'
            . '.fiche-tete .col-gauche h2,.fiche-tete .col-droite h2{margin-top:0}'
            . '@media(max-width:860px){.fiche-tete{grid-template-columns:1fr}}'
            . 'table.at-cp{width:100%;border-collapse:collapse;table-layout:fixed}'
            . 'table.at-cp th,table.at-cp td{border:1px solid #9aa7b4;padding:.5rem .6rem;vertical-align:top}'
            . 'table.at-cp thead th{background:#fff;text-align:center;font-size:.8rem;line-height:1.15}'
            . 'table.at-cp th.c-at,table.at-cp td.c-at{width:56px;text-align:center;background:#cdf3c7}'
            . 'table.at-cp td.c-at-lib{width:38%;background:#cdf3c7}'
            . 'table.at-cp th.c-cp,table.at-cp td.c-cp{width:56px;text-align:center;background:#fbf9a3}'
            . 'table.at-cp td.c-cp-lib{background:#fbf9a3}'
            . 'table.at-cp details.detail-cp{margin-top:.35rem}'
            . 'table.at-cp ul.items{margin:.2rem 0 .2rem 1rem}'
            . 'button.succes{background:#2f7a3f;border-color:#2f7a3f}'
            . '.reac-ligne{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}'
            . '.reac-mini{font-size:11px;color:#5b6b7c;line-height:1.35}'
            . '.titre-ligne{display:flex;align-items:flex-start;justify-content:space-between;gap:1rem;flex-wrap:wrap;margin-bottom:.8rem}'
            . '.titre-texte{min-width:0}'
            . '.titre-ligne h1{margin:0 0 .15rem}'
            . '.titre-ligne .card{margin:0;padding:.35rem .6rem;align-self:center}'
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
                'diag' => 'Diagnostic',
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
