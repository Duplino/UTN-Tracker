<?php

declare(strict_types=1);

namespace App\Repositories;

use DateTimeImmutable;
use PDO;

// Consultas del panel de superadmin. Todo agregado (cuántos usuarios, cuántas veces),
// salvo la lista de usuarios, que muestra datos de la cuenta y conteos pero nunca
// notas ni el detalle académico de nadie.
final class AdminMetricsRepository
{
    public const USERS_PAGE_SIZE = 50;
    private const WEEKS = 26;

    public function __construct(private PDO $pdo)
    {
    }

    public function totals(): array
    {
        $row = $this->pdo->query(
            'SELECT
               COUNT(*) AS users,
               SUM(created_at >= NOW() - INTERVAL 7 DAY) AS new7,
               SUM(created_at >= NOW() - INTERVAL 30 DAY) AS new30,
               SUM(last_seen_at >= NOW() - INTERVAL 1 DAY) AS active1,
               SUM(last_seen_at >= NOW() - INTERVAL 7 DAY) AS active7,
               SUM(last_seen_at >= NOW() - INTERVAL 30 DAY) AS active30,
               SUM(EXISTS (SELECT 1 FROM user_careers uc WHERE uc.user_id = users.id)) AS with_career,
               SUM(EXISTS (SELECT 1 FROM enrollments e WHERE e.user_id = users.id)) AS with_enrollments
             FROM users'
        )->fetch();

        return array_map('intval', $row);
    }

    /**
     * Altas y usuarios activos por semana (lunes a domingo), las últimas 26 semanas,
     * incluida la actual. Las semanas sin datos van en 0.
     *
     * @return list<array{week: string, signups: int, active: int}>
     */
    public function weekly(DateTimeImmutable $today): array
    {
        $monday = $today->modify('-' . ((int) $today->format('N') - 1) . ' days');
        $from = $monday->modify('-' . (self::WEEKS - 1) . ' weeks');
        $weeks = [];
        for ($i = 0; $i < self::WEEKS; $i++) {
            $weeks[$from->modify("+{$i} weeks")->format('Y-m-d')] = ['signups' => 0, 'active' => 0];
        }

        $stmt = $this->pdo->prepare(
            'SELECT DATE_SUB(DATE(created_at), INTERVAL WEEKDAY(created_at) DAY) AS week, COUNT(*) AS n
             FROM users WHERE created_at >= :from GROUP BY week'
        );
        $stmt->execute(['from' => $from->format('Y-m-d')]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($weeks[$r['week']])) {
                $weeks[$r['week']]['signups'] = (int) $r['n'];
            }
        }

        $stmt = $this->pdo->prepare(
            'SELECT DATE_SUB(day, INTERVAL WEEKDAY(day) DAY) AS week, COUNT(DISTINCT user_id) AS n
             FROM user_activity_days WHERE day >= :from GROUP BY week'
        );
        $stmt->execute(['from' => $from->format('Y-m-d')]);
        foreach ($stmt->fetchAll() as $r) {
            if (isset($weeks[$r['week']])) {
                $weeks[$r['week']]['active'] = (int) $r['n'];
            }
        }

        $out = [];
        foreach ($weeks as $week => $v) {
            $out[] = ['week' => $week] + $v;
        }
        return $out;
    }

    /**
     * Cohortes por mes de alta (los últimos 6 meses): cuántos volvieron a usar la app
     * pasada su primera semana, y cuántos siguen activos en los últimos 30 días.
     */
    public function cohorts(): array
    {
        $rows = $this->pdo->query(
            "SELECT DATE_FORMAT(u.created_at, '%Y-%m') AS month,
                    COUNT(*) AS users,
                    SUM(EXISTS (
                      SELECT 1 FROM user_activity_days a
                      WHERE a.user_id = u.id AND a.day >= DATE(u.created_at) + INTERVAL 7 DAY
                    )) AS returned,
                    SUM(u.last_seen_at >= NOW() - INTERVAL 30 DAY) AS active30
             FROM users u
             WHERE u.created_at >= DATE_FORMAT(NOW() - INTERVAL 5 MONTH, '%Y-%m-01')
             GROUP BY month
             ORDER BY month"
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'month' => $r['month'],
            'users' => (int) $r['users'],
            'returned' => (int) $r['returned'],
            'active30' => (int) $r['active30'],
        ], $rows);
    }

    public function careers(): array
    {
        $rows = $this->pdo->query(
            'SELECT c.code, c.name, COUNT(uc.user_id) AS users
             FROM careers c
             LEFT JOIN user_careers uc ON uc.career_id = c.id
             GROUP BY c.id, c.code, c.name
             ORDER BY users DESC, c.name'
        )->fetchAll();

        return array_map(static fn (array $r): array => [
            'code' => $r['code'],
            'name' => $r['name'],
            'users' => (int) $r['users'],
        ], $rows);
    }

    /** Cuántos usuarios usan cada función (con algo cargado, no solo que la abrieron). */
    public function features(): array
    {
        $count = fn (string $sql): int => (int) $this->pdo->query($sql)->fetchColumn();

        return [
            ['key' => 'enrollments', 'label' => 'Tienen materias cargadas', 'users' => $count('SELECT COUNT(DISTINCT user_id) FROM enrollments')],
            ['key' => 'schedule', 'label' => 'Horario semanal', 'users' => $count('SELECT COUNT(DISTINCT user_id) FROM class_sessions')],
            ['key' => 'agenda', 'label' => 'Agenda (fechas de parciales)', 'users' => $count('SELECT COUNT(DISTINCT user_id) FROM exam_dates')],
            ['key' => 'finals', 'label' => 'Fechas de final', 'users' => $count(
                'SELECT COUNT(DISTINCT e.user_id) FROM enrollment_finals f JOIN enrollments e ON e.id = f.enrollment_id WHERE f.exam_date IS NOT NULL'
            )],
            ['key' => 'planner', 'label' => 'Planificador de cuatrimestres', 'users' => $count(
                "SELECT COUNT(*) FROM user_preferences WHERE semester_plans IS NOT NULL AND JSON_LENGTH(semester_plans) > 0"
            )],
            ['key' => 'electives', 'label' => 'Electivas elegidas', 'users' => $count('SELECT COUNT(DISTINCT user_id) FROM user_electives')],
            ['key' => 'public', 'label' => 'Perfil público', 'users' => $count('SELECT COUNT(*) FROM user_preferences WHERE is_public = 1')],
        ];
    }

    /** Por evento: veces y usuarios distintos en los últimos 30 días, y veces en total. */
    public function events(): array
    {
        $rows = $this->pdo->query(
            'SELECT name,
                    COUNT(*) AS total,
                    SUM(created_at >= NOW() - INTERVAL 30 DAY) AS last30,
                    COUNT(DISTINCT CASE WHEN created_at >= NOW() - INTERVAL 30 DAY THEN user_id END) AS users30,
                    SUM(created_at >= NOW() - INTERVAL 30 DAY AND user_id IS NULL) AS guests30
             FROM app_events GROUP BY name'
        )->fetchAll();
        $byName = [];
        foreach ($rows as $r) {
            $byName[$r['name']] = $r;
        }

        $out = [];
        foreach (EventRepository::labels() as $name => $label) {
            $r = $byName[$name] ?? null;
            $out[] = [
                'name' => $name,
                'label' => $label,
                'total' => (int) ($r['total'] ?? 0),
                'last30' => (int) ($r['last30'] ?? 0),
                'users30' => (int) ($r['users30'] ?? 0),
                'guests30' => (int) ($r['guests30'] ?? 0),
            ];
        }
        return $out;
    }

    /** Las materias con más inscripciones de este año (enrollment_year). */
    public function topSubjectsThisYear(int $year, int $limit = 10): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT s.code, s.name, COUNT(*) AS users
             FROM enrollments e JOIN subjects s ON s.id = e.subject_id
             WHERE e.enrollment_year = :year
             GROUP BY s.id, s.code, s.name
             ORDER BY users DESC, s.name
             LIMIT ' . $limit
        );
        $stmt->execute(['year' => $year]);
        return array_map(static fn (array $r): array => [
            'code' => $r['code'], 'name' => $r['name'], 'users' => (int) $r['users'],
        ], $stmt->fetchAll());
    }

    /** Las materias que más gente recursó (subject_retakes). */
    public function topRetakes(int $limit = 10): array
    {
        $rows = $this->pdo->query(
            'SELECT s.code, s.name, COUNT(*) AS users, SUM(r.recursed_count) AS retakes
             FROM subject_retakes r JOIN subjects s ON s.id = r.subject_id
             WHERE r.recursed_count > 0
             GROUP BY s.id, s.code, s.name
             ORDER BY users DESC, retakes DESC, s.name
             LIMIT ' . $limit
        )->fetchAll();
        return array_map(static fn (array $r): array => [
            'code' => $r['code'], 'name' => $r['name'], 'users' => (int) $r['users'], 'retakes' => (int) $r['retakes'],
        ], $rows);
    }

    /** Usuarios que entraron en los últimos 30 días desde cada tipo de dispositivo. */
    public function devices(): array
    {
        $rows = $this->pdo->query(
            'SELECT DISTINCT user_id, user_agent FROM user_sessions WHERE last_used_at >= NOW() - INTERVAL 30 DAY'
        )->fetchAll();
        $users = ['mobile' => [], 'desktop' => []];
        foreach ($rows as $r) {
            $users[self::deviceKind((string) $r['user_agent'])][(int) $r['user_id']] = true;
        }
        return ['mobile' => count($users['mobile']), 'desktop' => count($users['desktop'])];
    }

    public static function deviceKind(string $userAgent): string
    {
        return preg_match('/Mobi|Android|iPhone|iPad|iPod/i', $userAgent) ? 'mobile' : 'desktop';
    }

    public function guaraniHealth(): array
    {
        $repo = new GuaraniExamDateRepository($this->pdo);
        $upcoming = (int) $this->pdo->query('SELECT COUNT(*) FROM guarani_exam_dates WHERE exam_date >= CURDATE()')->fetchColumn();
        $runs = $this->pdo->query(
            'SELECT r.triggered_by, r.started_at, r.finished_at, r.ok, r.saved_count, r.message, u.display_name AS admin_name
             FROM guarani_fetch_runs r LEFT JOIN users u ON u.id = r.admin_user_id
             ORDER BY r.id DESC LIMIT 5'
        )->fetchAll();

        return [
            'lastFetchedAt' => $repo->lastFetchedAt(),
            'upcoming' => $upcoming,
            'runs' => array_map(static fn (array $r): array => [
                'triggeredBy' => $r['triggered_by'],
                'adminName' => $r['admin_name'],
                'startedAt' => $r['started_at'],
                'finishedAt' => $r['finished_at'],
                'ok' => $r['ok'] === null ? null : (bool) $r['ok'],
                'saved' => $r['saved_count'] === null ? null : (int) $r['saved_count'],
                'message' => $r['message'],
            ], $runs),
        ];
    }

    /** Segundos desde que empezó la última corrida del scraper (null si nunca corrió). */
    public function secondsSinceLastFetchRun(): ?int
    {
        $value = $this->pdo->query(
            'SELECT TIMESTAMPDIFF(SECOND, MAX(started_at), NOW()) FROM guarani_fetch_runs'
        )->fetchColumn();
        return $value === null || $value === false ? null : (int) $value;
    }

    /**
     * Una página de la lista de usuarios.
     *
     * @param 'created'|'last_seen'|'enrollments'|'name' $sort
     * @return array{total: int, page: int, pageSize: int, users: list<array>}
     */
    public function users(string $query, string $sort, int $page): array
    {
        $where = '';
        $params = [];
        if ($query !== '') {
            $where = 'WHERE u.email LIKE :q OR u.display_name LIKE :q2';
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $params = ['q' => $like, 'q2' => $like];
        }
        $order = match ($sort) {
            'last_seen' => 'u.last_seen_at IS NULL, u.last_seen_at DESC',
            'enrollments' => 'enrollments DESC, u.created_at DESC',
            'name' => 'u.display_name IS NULL, u.display_name, u.email',
            default => 'u.created_at DESC',
        };

        $stmt = $this->pdo->prepare("SELECT COUNT(*) FROM users u {$where}");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $page = max(1, $page);
        $offset = ($page - 1) * self::USERS_PAGE_SIZE;
        $stmt = $this->pdo->prepare(
            "SELECT u.id, u.email, u.display_name, u.avatar_url, u.created_at, u.last_seen_at,
                    COALESCE(p.is_public, 0) AS is_public,
                    (SELECT COUNT(*) FROM enrollments e WHERE e.user_id = u.id) AS enrollments,
                    (SELECT GROUP_CONCAT(c.name ORDER BY c.name SEPARATOR ', ')
                       FROM user_careers uc JOIN careers c ON c.id = uc.career_id WHERE uc.user_id = u.id) AS careers,
                    (SELECT s.user_agent FROM user_sessions s WHERE s.user_id = u.id
                       ORDER BY s.last_used_at DESC LIMIT 1) AS last_user_agent
             FROM users u
             LEFT JOIN user_preferences p ON p.user_id = u.id
             {$where}
             ORDER BY {$order}
             LIMIT " . self::USERS_PAGE_SIZE . " OFFSET {$offset}"
        );
        $stmt->execute($params);

        $users = array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'email' => $r['email'],
            'name' => $r['display_name'],
            'avatar' => $r['avatar_url'],
            'createdAt' => $r['created_at'],
            'lastSeenAt' => $r['last_seen_at'],
            'careers' => $r['careers'] ?? '',
            'enrollments' => (int) $r['enrollments'],
            'isPublic' => (bool) $r['is_public'],
            'device' => $r['last_user_agent'] === null ? null : self::deviceKind((string) $r['last_user_agent']),
        ], $stmt->fetchAll());

        return ['total' => $total, 'page' => $page, 'pageSize' => self::USERS_PAGE_SIZE, 'users' => $users];
    }

    public function audit(int $adminUserId, string $action, ?string $detail = null): void
    {
        $this->pdo->prepare('INSERT INTO admin_audit_log (admin_user_id, action, detail) VALUES (:id, :action, :detail)')
            ->execute(['id' => $adminUserId, 'action' => $action, 'detail' => $detail === null ? null : mb_substr($detail, 0, 255)]);
    }
}
