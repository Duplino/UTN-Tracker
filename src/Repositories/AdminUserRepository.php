<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use PDO;

// Ficha de un usuario en el panel de superadmin (GET /api/admin/users/{id}): datos de la
// cuenta, carreras, qué funciones usa (conteos), actividad, sesiones abiertas, mails que
// se le mandaron y pedidos que hizo. Como el resto del panel, nunca notas ni el detalle
// académico (qué materias aprobó, con cuánto), ni la IP de las sesiones.
final class AdminUserRepository
{
    public const ACTIVITY_WEEKS = 12;
    private const MAILS_LIMIT = 50;
    private const FEEDBACK_LIMIT = 20;

    public function __construct(private PDO $pdo)
    {
    }

    public function find(int $id, DateTimeImmutable $today): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.email, u.display_name, u.given_name, u.family_name, u.avatar_url,
                    u.created_at, u.last_seen_at,
                    p.year_started, p.is_public, p.share_token, c.name AS active_career,
                    un.created_at AS unsubscribed_at, sp.reason AS suppressed_reason, sp.created_at AS suppressed_at
             FROM users u
             LEFT JOIN user_preferences p ON p.user_id = u.id
             LEFT JOIN careers c ON c.id = p.active_career_id
             LEFT JOIN email_unsubscribes un ON un.user_id = u.id
             LEFT JOIN email_suppressions sp ON sp.email = u.email
             WHERE u.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $u = $stmt->fetch();
        if (!$u) {
            return null;
        }

        return [
            'id' => (int) $u['id'],
            'email' => $u['email'],
            'name' => $u['display_name'],
            'givenName' => $u['given_name'],
            'familyName' => $u['family_name'],
            'avatar' => $u['avatar_url'],
            'createdAt' => $u['created_at'],
            'lastSeenAt' => $u['last_seen_at'],
            'yearStarted' => $u['year_started'] === null ? null : (int) $u['year_started'],
            'activeCareer' => $u['active_career'],
            'isPublic' => (bool) $u['is_public'],
            'shareToken' => $u['is_public'] ? $u['share_token'] : null,
            'emailNews' => $u['unsubscribed_at'] === null,
            'unsubscribedAt' => $u['unsubscribed_at'],
            // Dirección bloqueada por SES (rebote permanente o marcó spam): no se le manda más.
            'suppressed' => $u['suppressed_reason'] === null ? null : ['reason' => $u['suppressed_reason'], 'at' => $u['suppressed_at']],
            'careers' => $this->careers($id),
            'usage' => $this->usage($id),
            'activity' => $this->activity($id, $today),
            'events' => $this->events($id),
            'sessions' => $this->sessions($id),
            'mails' => $this->mails($id),
            'feedback' => $this->feedback($id),
        ];
    }

    private function careers(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT c.code, c.name, uc.enrolled_at,
                    (SELECT COUNT(*) FROM enrollments e JOIN career_subjects cs ON cs.subject_id = e.subject_id
                      WHERE e.user_id = uc.user_id AND cs.career_id = uc.career_id) AS enrollments
             FROM user_careers uc JOIN careers c ON c.id = uc.career_id
             WHERE uc.user_id = :id ORDER BY uc.enrolled_at'
        );
        $stmt->execute(['id' => $id]);
        return array_map(static fn (array $r): array => [
            'code' => $r['code'],
            'name' => $r['name'],
            'enrolledAt' => $r['enrolled_at'],
            'enrollments' => (int) $r['enrollments'],
        ], $stmt->fetchAll());
    }

    // Cuánto tiene cargado en cada función (los mismos rubros que «Uso de funciones»).
    private function usage(int $id): array
    {
        $count = function (string $sql) use ($id): int {
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute(['id' => $id]);
            return (int) $stmt->fetchColumn();
        };

        return [
            ['key' => 'enrollments', 'label' => 'Materias cargadas', 'count' => $count('SELECT COUNT(*) FROM enrollments WHERE user_id = :id')],
            ['key' => 'retakes', 'label' => 'Recursadas anotadas', 'count' => $count('SELECT COALESCE(SUM(recursed_count), 0) FROM subject_retakes WHERE user_id = :id')],
            ['key' => 'schedule', 'label' => 'Clases en el horario', 'count' => $count('SELECT COUNT(*) FROM class_sessions WHERE user_id = :id')],
            ['key' => 'agenda', 'label' => 'Fechas en la agenda', 'count' => $count('SELECT COUNT(*) FROM exam_dates WHERE user_id = :id')],
            ['key' => 'finals', 'label' => 'Fechas de final', 'count' => $count(
                'SELECT COUNT(*) FROM enrollment_finals f JOIN enrollments e ON e.id = f.enrollment_id
                 WHERE e.user_id = :id AND f.exam_date IS NOT NULL'
            )],
            ['key' => 'planner', 'label' => 'Cuatrimestres planificados', 'count' => $count(
                'SELECT COALESCE(JSON_LENGTH(semester_plans), 0) FROM user_preferences WHERE user_id = :id'
            )],
            ['key' => 'electives', 'label' => 'Electivas elegidas', 'count' => $count('SELECT COUNT(*) FROM user_electives WHERE user_id = :id')],
        ];
    }

    // Días que usó la app: en total, en los últimos 30 y por semana (últimas 12).
    private function activity(int $id, DateTimeImmutable $today): array
    {
        $monday = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
        $from = $monday->modify('-' . (self::ACTIVITY_WEEKS - 1) . ' weeks');
        $weeks = [];
        for ($i = 0; $i < self::ACTIVITY_WEEKS; $i++) {
            $weeks[$from->modify("+{$i} weeks")->format('Y-m-d')] = 0;
        }

        $stmt = $this->pdo->prepare(
            'SELECT DATE_SUB(day, INTERVAL WEEKDAY(day) DAY) AS week, COUNT(*) AS n
             FROM user_activity_days WHERE user_id = :id AND day >= :from GROUP BY week'
        );
        $stmt->execute(['id' => $id, 'from' => $from->format('Y-m-d')]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($weeks[$r['week']])) {
                $weeks[$r['week']] = (int) $r['n'];
            }
        }

        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) AS total, SUM(day >= :since) AS last30, MIN(day) AS first_day
             FROM user_activity_days WHERE user_id = :id'
        );
        $stmt->execute(['id' => $id, 'since' => $today->modify('-29 days')->format('Y-m-d')]);
        $row = $stmt->fetch() ?: [];

        return [
            'daysTotal' => (int) ($row['total'] ?? 0),
            'days30' => (int) ($row['last30'] ?? 0),
            'firstDay' => $row['first_day'] ?? null,
            'weekly' => array_map(static fn (string $week, int $days): array => ['week' => $week, 'days' => $days], array_keys($weeks), $weeks),
        ];
    }

    private function events(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT name, COUNT(*) AS n, MAX(created_at) AS last_at FROM app_events
             WHERE user_id = :id GROUP BY name ORDER BY last_at DESC'
        );
        $stmt->execute(['id' => $id]);
        $labels = EventRepository::labels();
        return array_map(static fn (array $r): array => [
            'name' => $r['name'],
            'label' => $labels[$r['name']] ?? $r['name'],
            'count' => (int) $r['n'],
            'lastAt' => $r['last_at'],
        ], $stmt->fetchAll());
    }

    // Sesiones abiertas (al cerrar sesión la fila se borra). Sin la IP.
    private function sessions(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT user_agent, created_at, last_used_at, expires_at FROM user_sessions
             WHERE user_id = :id AND expires_at > NOW() ORDER BY last_used_at DESC'
        );
        $stmt->execute(['id' => $id]);
        return array_map(static fn (array $r): array => self::describeUserAgent((string) $r['user_agent']) + [
            'createdAt' => $r['created_at'],
            'lastUsedAt' => $r['last_used_at'],
            'expiresAt' => $r['expires_at'],
        ], $stmt->fetchAll());
    }

    // Mails que se le mandaron (pruebas incluidas), del más nuevo al más viejo.
    private function mails(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT d.campaign_id, d.status, d.error, d.outcome, d.outcome_detail, d.outcome_at, d.created_at, c.subject, c.kind
             FROM email_deliveries d JOIN email_campaigns c ON c.id = d.campaign_id
             WHERE d.user_id = :id ORDER BY d.id DESC LIMIT ' . self::MAILS_LIMIT
        );
        $stmt->execute(['id' => $id]);
        return array_map(static fn (array $r): array => [
            'campaignId' => (int) $r['campaign_id'],
            'subject' => $r['subject'],
            'kind' => $r['kind'],
            'status' => $r['status'],
            'error' => $r['error'],
            // Lo que avisó SES después (entregado, rebotó, spam...), si avisó.
            'outcome' => $r['outcome'],
            'outcomeDetail' => $r['outcome_detail'],
            'outcomeAt' => $r['outcome_at'],
            'sentAt' => $r['created_at'],
        ], $stmt->fetchAll());
    }

    private function feedback(int $id): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kind, status, message, github_issue_url, created_at FROM feedback
             WHERE user_id = :id ORDER BY id DESC LIMIT ' . self::FEEDBACK_LIMIT
        );
        $stmt->execute(['id' => $id]);
        return array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'kind' => $r['kind'],
            'status' => $r['status'],
            'message' => $r['message'],
            'githubIssueUrl' => $r['github_issue_url'],
            'createdAt' => $r['created_at'],
        ], $stmt->fetchAll());
    }

    /**
     * Celular o computadora, navegador y sistema, a grandes rasgos, para mostrar las
     * sesiones sin el user agent entero.
     *
     * @return array{device:string, browser:?string, os:?string}
     */
    public static function describeUserAgent(string $ua): array
    {
        $os = match (true) {
            (bool) preg_match('/iPhone|iPad|iPod/i', $ua) => 'iOS',
            (bool) preg_match('/Android/i', $ua) => 'Android',
            (bool) preg_match('/Windows/i', $ua) => 'Windows',
            (bool) preg_match('/Mac OS X|Macintosh/i', $ua) => 'macOS',
            (bool) preg_match('/CrOS/i', $ua) => 'ChromeOS',
            (bool) preg_match('/Linux/i', $ua) => 'Linux',
            default => null,
        };
        // El orden importa: Edge, Opera y Samsung también dicen «Chrome»; Chrome dice «Safari».
        $browser = match (true) {
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
            (bool) preg_match('/Firefox|FxiOS/', $ua) => 'Firefox',
            (bool) preg_match('/Chrome|CriOS/', $ua) => 'Chrome',
            (bool) preg_match('/Safari/', $ua) => 'Safari',
            default => null,
        };
        return [
            'device' => AdminMetricsRepository::deviceKind($ua),
            'browser' => $browser,
            'os' => $os,
        ];
    }
}
