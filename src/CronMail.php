<?php
declare(strict_types=1);

/**
 * Resume d execution du cron par mail, et test manuel depuis le backoffice.
 * Reglages : config.php, rubrique cron (to, from, mode, url), surchargeables
 * par --mail=adresse et --mail-mode=toujours|erreurs|fin.
 */
final class CronMail
{
    /** Destinataire effectif : --mail, puis cron.to, puis security.operator_email. */
    public static function destinataire(array $config, array $options = []): string
    {
        $reglage = (array) ($config['cron'] ?? []);
        return trim((string) ($options['mail'] ?? ($reglage['to'] ?? ($config['security']['operator_email'] ?? ''))));
    }

    public static function expediteur(array $config): string
    {
        $reglage = (array) ($config['cron'] ?? []);
        $from = trim((string) ($reglage['from'] ?? ''));
        return $from !== '' ? $from : 'rncp-tampon@' . (gethostname() ?: 'serveur');
    }

    public static function disponible(): bool
    {
        return function_exists('mail');
    }

    /**
     * Envoi immediat d un message de test.
     *
     * @return array{ok: bool, message: string}
     */
    public static function tester(array $config, string $adresse): array
    {
        $adresse = trim($adresse);
        if (!filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'Adresse invalide : ' . ($adresse === '' ? 'aucune adresse fournie' : $adresse) . '.'];
        }
        if (!self::disponible()) {
            return ['ok' => false, 'message' => 'La fonction mail() est désactivée sur ce serveur.'];
        }
        $sujet = '[RNCP] Test du ' . date('d/m H:i');
        $corps = "Message de test envoyé depuis le backoffice de la base tampon RNCP.\n"
            . 'Serveur : ' . (gethostname() ?: 'inconnu') . "\n"
            . 'Version PHP : ' . PHP_VERSION . "\n"
            . 'Expéditeur : ' . self::expediteur($config) . "\n"
            . "Si ce message arrive, l'envoi des résumés de cron fonctionnera.\n";
        if (!self::expedier($adresse, $sujet, $corps, $config)) {
            return ['ok' => false, 'message' => 'Le serveur a refusé le message ; consulter les journaux de messagerie de cPanel.'];
        }
        return ['ok' => true, 'message' => 'Message accepté par le serveur pour ' . $adresse
            . '. Vérifier la boîte de réception, puis les indésirables.'];
    }

    /**
     * @param array<int,string> $journal lignes deja affichees par la commande
     */
    public static function envoyer(array $config, array $options, string $commande, array $journal, ?string $erreur): void
    {
        $reglage = (array) ($config['cron'] ?? []);
        $destinataire = self::destinataire($config, $options);
        $mode = strtolower(trim((string) ($options['mail-mode'] ?? ($reglage['mode'] ?? 'nouveau'))));
        if ($mode === 'jamais' || $destinataire === '') {
            return;
        }
        if (!filter_var($destinataire, FILTER_VALIDATE_EMAIL)) {
            fwrite(STDERR, 'Destinataire de mail invalide : ' . $destinataire . PHP_EOL);
            return;
        }

        $lignes = array_values(array_filter(
            array_map('trim', $journal),
            static fn (string $ligne): bool => $ligne !== ''
        ));
        $texte = implode("\n", $lignes);
        $position = null;
        if (preg_match('/Position\s+(\d+)\s*\/\s*(\d+)/', $texte, $m)) {
            $position = $m[1] . '/' . $m[2];
        }
        $termine = str_contains($texte, ': termine.') || str_contains($texte, 'deja termine');

        // Mode nouveau (defaut) : silence quand rien ne bouge. Un socle CSV recharge
        // sans tranche XML, un verrou deja pris ou une archive deja traitee ne sont
        // pas des nouvelles ; une progression, une fin, une archive fraiche ou une
        // erreur en sont.
        $progression = preg_match('/Tranche\s*:\s*fiches\s*(\d+)/u', $texte, $m) === 1 && (int) $m[1] > 0;
        $archiveNeuve = str_contains($texte, 'Telechargement de l archive XML');
        $socleSeul = str_contains($texte, 'Socle charge') && !$progression;
        if ($erreur === null && $mode === 'nouveau') {
            if ($lignes === [] || $socleSeul || !($progression || $termine || $archiveNeuve)) {
                return;
            }
        }

        // Autres modes : toujours (chaque passage), erreurs (echecs seulement), fin (derniere tranche ou echec).
        if ($erreur === null && $mode === 'erreurs') {
            return;
        }
        if ($erreur === null && $mode === 'fin' && !$termine) {
            return;
        }

        $lien = trim((string) ($reglage['url'] ?? ''));
        $sujet = '[RNCP] ' . date('d/m H:i') . ' '
            . ($erreur !== null ? 'ECHEC' : ($termine ? 'TERMINE' : 'OK'));
        if ($position !== null) {
            $sujet .= ' - ' . $position;
        }
        $corps = ['Execution ' . $commande . ' sur ' . (gethostname() ?: 'serveur'), date('Y-m-d H:i:s'), ''];
        if ($erreur !== null) {
            $corps[] = 'ERREUR : ' . $erreur;
            $corps[] = '';
        }
        foreach ($lignes as $ligne) {
            $corps[] = $ligne;
        }
        $corps[] = '';
        $corps[] = $lien !== '' ? 'Detail : ' . $lien : 'Detail : backoffice, onglet Journal.';

        if (!self::disponible()) {
            fwrite(STDERR, 'mail() indisponible : resume non envoye.' . PHP_EOL);
            return;
        }
        if (!self::expedier($destinataire, $sujet, implode("\n", $corps), $config)) {
            fwrite(STDERR, 'Envoi du resume impossible : verifier la fonction mail du serveur.' . PHP_EOL);
        }
    }

    private static function expedier(string $destinataire, string $sujet, string $corps, array $config): bool
    {
        if (!function_exists('mail')) {
            return false;
        }
        $entetes = implode("\r\n", [
            'From: ' . self::expediteur($config),
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ]);
        return (bool) @mail(
            $destinataire,
            mb_encode_mimeheader($sujet, 'UTF-8'),
            $corps,
            $entetes
        );
    }
}
