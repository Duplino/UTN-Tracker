<?php

declare(strict_types=1);

namespace App\Http;

use App\Config\Env;
use DateTimeImmutable;
use PDO;

final class Session
{
    private const COOKIE_NAME = 'utn_session';
    private const TTL_DAYS = 30;

    private static ?string $resolvedHash = null;
    private static ?array $resolvedUser = null;

    public static function issue(PDO $pdo, int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $hash = hash('sha256', $token);
        $expiresAt = (new DateTimeImmutable('+' . self::TTL_DAYS . ' days'))->format('Y-m-d H:i:s');

        $stmt = $pdo->prepare(
            'INSERT INTO user_sessions (user_id, token_hash, user_agent, ip_address, expires_at)
             VALUES (:user_id, :token_hash, :user_agent, :ip_address, :expires_at)'
        );
        $stmt->execute([
            'user_id' => $userId,
            'token_hash' => $hash,
            'user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            'expires_at' => $expiresAt,
        ]);

        self::setCookie($token, time() + self::TTL_DAYS * 86400);
        self::recordActivity($pdo, $userId);
    }

    // Última actividad (users.last_seen_at) y día de uso (user_activity_days), para
    // las métricas del panel de superadmin. `updated_at = updated_at` para que no
    // cuente como un cambio del perfil. Si falla (base sin migrar), no corta el request.
    private static function recordActivity(PDO $pdo, int $userId): void
    {
        try {
            $pdo->prepare('UPDATE users SET last_seen_at = NOW(), updated_at = updated_at WHERE id = :id')
                ->execute(['id' => $userId]);
            $pdo->prepare('INSERT IGNORE INTO user_activity_days (user_id, day) VALUES (:id, CURDATE())')
                ->execute(['id' => $userId]);
        } catch (\PDOException) {
        }
    }

    public static function currentUser(PDO $pdo): ?array
    {
        $token = $_COOKIE[self::COOKIE_NAME] ?? null;
        if (!$token) {
            return null;
        }
        $hash = hash('sha256', $token);

        // Cache por request: varios controllers (y /api/bootstrap) pueden pedir el
        // usuario actual en la misma ejecución.
        if (self::$resolvedHash === $hash) {
            return self::$resolvedUser;
        }

        $stmt = $pdo->prepare(
            'SELECT u.*, (s.last_used_at < NOW() - INTERVAL 10 MINUTE) AS session_stale
             FROM user_sessions s
             JOIN users u ON u.id = s.user_id
             WHERE s.token_hash = :hash AND s.expires_at > NOW()'
        );
        $stmt->execute(['hash' => $hash]);
        $user = $stmt->fetch() ?: null;

        // last_used_at es informativo: actualizarlo como mucho cada 10 minutos evita
        // una escritura en cada request autenticado. Con el mismo límite se anota la
        // actividad del usuario para el panel de superadmin.
        if ($user && (int) $user['session_stale'] === 1) {
            $pdo->prepare('UPDATE user_sessions SET last_used_at = NOW() WHERE token_hash = :hash')
                ->execute(['hash' => $hash]);
            self::recordActivity($pdo, (int) $user['id']);
        }
        if ($user) {
            unset($user['session_stale']);
        }

        self::$resolvedHash = $hash;
        self::$resolvedUser = $user;
        return $user;
    }

    public static function destroy(PDO $pdo): void
    {
        $token = $_COOKIE[self::COOKIE_NAME] ?? null;
        if ($token) {
            $hash = hash('sha256', $token);
            $pdo->prepare('DELETE FROM user_sessions WHERE token_hash = :hash')->execute(['hash' => $hash]);
        }
        self::setCookie('', time() - 3600);
    }

    private static function setCookie(string $value, int $expires): void
    {
        setcookie(self::COOKIE_NAME, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => self::isSecure($_SERVER, Env::get('SESSION_COOKIE_SECURE')),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // Si la cookie sale con Secure. En el servidor Apache recibe HTTP plano desde
    // Caddy (que termina el TLS), así que $_SERVER['HTTPS'] nunca está seteado:
    // por eso se mira también X-Forwarded-Proto. SESSION_COOKIE_SECURE ("true" o
    // "false") pisa la detección; docker-compose.yml la fija en true.
    // Un cliente que mande X-Forwarded-Proto: https sobre HTTP solo consigue que
    // su propio navegador no devuelva la cookie: no abre nada.
    public static function isSecure(array $server, ?string $override): bool
    {
        if ($override === 'true') {
            return true;
        }
        if ($override === 'false') {
            return false;
        }
        $https = strtolower((string) ($server['HTTPS'] ?? ''));
        if ($https !== '' && $https !== 'off') {
            return true;
        }
        $proto = strtolower(trim(explode(',', (string) ($server['HTTP_X_FORWARDED_PROTO'] ?? ''))[0]));
        return $proto === 'https';
    }
}
