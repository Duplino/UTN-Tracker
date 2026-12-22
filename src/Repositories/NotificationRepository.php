<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Notifications\Concepts;
use PDO;

// Preferencias de notificaciones por concepto y canal, dispositivos con push y
// registro de lo ya mandado. Ver database/migrations/0027_notifications.sql.
final class NotificationRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @return array<string, array{mail: bool, push: bool}> */
    public function settings(int $userId): array
    {
        $out = Concepts::defaults();
        $stmt = $this->pdo->prepare('SELECT concept, channel, enabled FROM notification_settings WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        foreach ($stmt->fetchAll() as $row) {
            if (Concepts::isValid($row['concept'], $row['channel'])) {
                $out[$row['concept']][$row['channel']] = (bool) $row['enabled'];
            }
        }
        // Novedades por mail: la baja vive en email_unsubscribes (ver Concepts).
        $unsubscribed = $this->pdo->prepare('SELECT 1 FROM email_unsubscribes WHERE user_id = :uid');
        $unsubscribed->execute(['uid' => $userId]);
        $out[Concepts::NEWS]['mail'] = $unsubscribed->fetchColumn() === false;
        return $out;
    }

    public function setSetting(int $userId, string $concept, string $channel, bool $enabled): void
    {
        if ($concept === Concepts::NEWS && $channel === 'mail') {
            $sql = $enabled
                ? 'DELETE FROM email_unsubscribes WHERE user_id = :uid'
                : 'INSERT IGNORE INTO email_unsubscribes (user_id) VALUES (:uid)';
            $this->pdo->prepare($sql)->execute(['uid' => $userId]);
            return;
        }
        $this->pdo->prepare(
            'INSERT INTO notification_settings (user_id, concept, channel, enabled) VALUES (:uid, :c, :ch, :en)
             ON DUPLICATE KEY UPDATE enabled = VALUES(enabled)'
        )->execute(['uid' => $userId, 'c' => $concept, 'ch' => $channel, 'en' => $enabled ? 1 : 0]);
    }

    // --- Push ---

    public function savePushSubscription(int $userId, string $endpoint, string $p256dh, string $auth, ?string $userAgent): void
    {
        // Si el mismo navegador ya estaba registrado (por ejemplo con otra cuenta), pasa
        // a esta: un dispositivo recibe los avisos de quien lo activó último.
        $this->pdo->prepare(
            'INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent)
             VALUES (:uid, :endpoint, :hash, :p256dh, :auth, :ua)
             ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), endpoint = VALUES(endpoint), p256dh = VALUES(p256dh),
               auth = VALUES(auth), user_agent = VALUES(user_agent)'
        )->execute([
            'uid' => $userId,
            'endpoint' => $endpoint,
            'hash' => hash('sha256', $endpoint),
            'p256dh' => $p256dh,
            'auth' => $auth,
            'ua' => $userAgent !== null ? mb_substr($userAgent, 0, 255) : null,
        ]);
    }

    public function deletePushSubscription(int $userId, string $endpoint): void
    {
        $this->pdo->prepare('DELETE FROM push_subscriptions WHERE user_id = :uid AND endpoint_hash = :hash')
            ->execute(['uid' => $userId, 'hash' => hash('sha256', $endpoint)]);
    }

    // El servicio de push dijo que la suscripción ya no existe (404/410).
    public function deletePushEndpoint(string $endpoint): void
    {
        $this->pdo->prepare('DELETE FROM push_subscriptions WHERE endpoint_hash = :hash')
            ->execute(['hash' => hash('sha256', $endpoint)]);
    }

    public function markPushSuccess(string $endpoint): void
    {
        $this->pdo->prepare('UPDATE push_subscriptions SET last_success_at = UTC_TIMESTAMP() WHERE endpoint_hash = :hash')
            ->execute(['hash' => hash('sha256', $endpoint)]);
    }

    /** @return list<array{endpoint: string, p256dh: string, auth: string}> */
    public function pushSubscriptions(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT endpoint, p256dh, auth FROM push_subscriptions WHERE user_id = :uid ORDER BY id');
        $stmt->execute(['uid' => $userId]);
        return $stmt->fetchAll();
    }

    public function pushDeviceCount(int $userId): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE user_id = :uid');
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    // --- Recordatorios ---

    /**
     * Personas con alguna fecha de la agenda entre $from y $to (inclusive), las únicas
     * a las que puede tocarles un aviso.
     *
     * @return list<int>
     */
    public function usersWithDatesBetween(string $from, string $to): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT user_id FROM exam_dates WHERE kind = 'parcial' AND exam_date BETWEEN :f1 AND :t1
             UNION
             SELECT e.user_id FROM enrollment_finals f JOIN enrollments e ON e.id = f.enrollment_id
             WHERE f.exam_date BETWEEN :f2 AND :t2"
        );
        $stmt->execute(['f1' => $from, 't1' => $to, 'f2' => $from, 't2' => $to]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return array{id: int, email: string, display_name: ?string, given_name: ?string}|null */
    public function user(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.email, u.display_name, u.given_name,
                    (SELECT 1 FROM email_suppressions s WHERE s.email = u.email) AS suppressed
             FROM users u WHERE u.id = :uid'
        );
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    /** @return array<string, string> código => nombre */
    public function subjectNames(): array
    {
        return $this->pdo->query('SELECT code, name FROM subjects')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    /**
     * De estos avisos, cuáles ya salieron por ese canal.
     *
     * @param list<string> $refs
     * @return list<string>
     */
    public function alreadySent(int $userId, string $concept, string $channel, array $refs): array
    {
        if ($refs === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($refs), '?'));
        $stmt = $this->pdo->prepare(
            "SELECT ref FROM notification_log WHERE user_id = ? AND concept = ? AND channel = ? AND ref IN ($placeholders)"
        );
        $stmt->execute([$userId, $concept, $channel, ...$refs]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @param list<string> $refs */
    public function logSent(int $userId, string $concept, string $channel, array $refs, bool $ok): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT IGNORE INTO notification_log (user_id, concept, ref, channel, ok) VALUES (:uid, :c, :ref, :ch, :ok)'
        );
        foreach ($refs as $ref) {
            $stmt->execute(['uid' => $userId, 'c' => $concept, 'ref' => $ref, 'ch' => $channel, 'ok' => $ok ? 1 : 0]);
        }
    }

    // El registro solo sirve para no repetir avisos de los últimos días.
    // Las mesas se publican con meses de anticipación a veces: su registro se guarda
    // más tiempo, para no volver a avisar la misma mesa cuando se borre.
    public function pruneLog(int $days = 60, int $examTableDays = 400): void
    {
        $this->pdo->prepare(
            "DELETE FROM notification_log
             WHERE created_at < UTC_TIMESTAMP() - INTERVAL IF(concept = 'exam_tables', :t, :d) DAY"
        )->execute(['d' => $days, 't' => $examTableDays]);
    }

    /** Quiénes cursaron alguna materia que tiene mesa de final después de $after. */
    public function usersWithExamTablesAfter(string $after): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT DISTINCT e.user_id FROM enrollments e
             JOIN guarani_exam_dates g ON g.subject_id = e.subject_id
             WHERE g.exam_date > :after'
        );
        $stmt->execute(['after' => $after]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }
}
