<?php
declare(strict_types=1);

/**
 * Acces au backoffice par cle secrete unique definie dans config.php.
 * Aucun compte en base n est necessaire : la cle fait office d authentification.
 */
final class Auth
{
    private const SESSION = 'rncp_auth';
    private const TRIES = 'rncp_tries';

    public function __construct(private array $config) {}

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
        session_name('rncpsess');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => $https,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public function configured(): bool
    {
        $key = (string) ($this->config['security']['secret_key'] ?? '');
        return strlen($key) >= 16 && !preg_match('/(changeme|a-changer|change-me)/i', $key);
    }

    public function check(): bool
    {
        if (!$this->configured() || !isset($_SESSION[self::SESSION])) {
            return false;
        }
        $idle = (int) ($this->config['security']['session_minutes'] ?? 120) * 60;
        if ($idle > 0 && (time() - (int) $_SESSION[self::SESSION]) > $idle) {
            $this->logout();
            return false;
        }
        $_SESSION[self::SESSION] = time();
        return true;
    }

    public function login(string $key): bool
    {
        if (!$this->configured() || $this->tooManyTries()) {
            return false;
        }
        if (!hash_equals((string) $this->config['security']['secret_key'], $key)) {
            $this->registerTry();
            usleep(500000);
            return false;
        }
        session_regenerate_id(true);
        $_SESSION[self::SESSION] = time();
        $_SESSION[self::TRIES] = [];
        $_SESSION['rncp_csrf'] = bin2hex(random_bytes(32));
        return true;
    }

    public function logout(): void
    {
        unset($_SESSION[self::SESSION]);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function csrf(): string
    {
        if (!isset($_SESSION['rncp_csrf'])) {
            $_SESSION['rncp_csrf'] = bin2hex(random_bytes(32));
        }
        return (string) $_SESSION['rncp_csrf'];
    }

    public function csrfTokenField(): string
    {
        return '<input type="hidden" name="csrf" value="'
            . htmlspecialchars($this->csrf(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public function checkCsrf(?string $token): bool
    {
        return is_string($token) && isset($_SESSION['rncp_csrf']) && hash_equals((string) $_SESSION['rncp_csrf'], $token);
    }

    private function tooManyTries(): bool
    {
        $tries = (array) ($_SESSION[self::TRIES] ?? []);
        $tries = array_values(array_filter($tries, static fn ($t): bool => (time() - (int) $t) < 600));
        $_SESSION[self::TRIES] = $tries;
        return count($tries) >= 6;
    }

    private function registerTry(): void
    {
        $tries = (array) ($_SESSION[self::TRIES] ?? []);
        $tries[] = time();
        $_SESSION[self::TRIES] = $tries;
    }
}
