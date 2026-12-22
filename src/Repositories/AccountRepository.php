<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

// Configuración > Cuenta > Mis datos: todo lo que la app guarda de una persona, para
// descargarlo, y el borrado de la cuenta. Es el derecho de acceso y de supresión de
// la ley 25.326 (ver TERMINOS.md, sección de datos personales).
//
// Si sumás una tabla con user_id, agregala acá en las dos funciones: en export() con
// lo que la persona puede ver, y en delete() si su FK no es ON DELETE CASCADE.
final class AccountRepository
{
    public const FORMAT_VERSION = 1;

    public function __construct(private PDO $pdo)
    {
    }

    public function export(int $userId): ?array
    {
        $user = $this->one(
            'SELECT id, email, display_name, given_name, family_name, avatar_url, created_at, last_seen_at
             FROM users WHERE id = ?',
            [$userId],
        );
        if ($user === null) {
            return null;
        }

        $preferences = $this->one(
            'SELECT c.code AS active_career, p.show_correlativas, p.show_status, p.view_mode,
                    p.selected_stats, p.semester_plans, p.year_started, p.is_public, p.updated_at
             FROM user_preferences p LEFT JOIN careers c ON c.id = p.active_career_id
             WHERE p.user_id = ?',
            [$userId],
        );
        if ($preferences !== null) {
            foreach (['selected_stats', 'semester_plans'] as $col) {
                $preferences[$col] = $this->json($preferences[$col]);
            }
        }

        $enrollments = $this->all(
            'SELECT e.id, s.code AS subject, s.name AS subject_name, es.code AS evaluation_scheme,
                    e.enrollment_year, e.status_override, e.created_at, e.updated_at
             FROM enrollments e
             JOIN subjects s ON s.id = e.subject_id
             JOIN evaluation_schemes es ON es.id = e.evaluation_scheme_id
             WHERE e.user_id = ? ORDER BY s.code',
            [$userId],
        );
        $partials = $this->grouped(
            'SELECT p.enrollment_id, p.partial_number, p.attempt_number, p.grade, p.created_at, p.updated_at
             FROM enrollment_partials p JOIN enrollments e ON e.id = p.enrollment_id
             WHERE e.user_id = ? ORDER BY p.partial_number, p.attempt_number',
            $userId,
        );
        $finals = $this->grouped(
            'SELECT f.enrollment_id, f.attempt_number, f.grade, f.exam_date, f.created_at, f.updated_at
             FROM enrollment_finals f JOIN enrollments e ON e.id = f.enrollment_id
             WHERE e.user_id = ? ORDER BY f.attempt_number',
            $userId,
        );
        $checklist = $this->grouped(
            'SELECT c.enrollment_id, c.item_type, c.item_number, c.completed, c.completed_at
             FROM enrollment_checklist c JOIN enrollments e ON e.id = c.enrollment_id
             WHERE e.user_id = ? ORDER BY c.item_type, c.item_number',
            $userId,
        );
        foreach ($enrollments as &$enrollment) {
            $id = (int) $enrollment['id'];
            unset($enrollment['id']);
            $enrollment['partials'] = $partials[$id] ?? [];
            $enrollment['finals'] = $finals[$id] ?? [];
            $enrollment['checklist'] = $checklist[$id] ?? [];
        }
        unset($enrollment);

        return [
            'format' => 'utn-tracker-export',
            'version' => self::FORMAT_VERSION,
            'exported_at' => gmdate('Y-m-d\TH:i:s\Z'),
            'user' => $user,
            'preferences' => $preferences,
            'careers' => $this->all(
                'SELECT c.code AS career, c.name AS career_name, uc.show_intermediate_title, uc.enrolled_at
                 FROM user_careers uc JOIN careers c ON c.id = uc.career_id
                 WHERE uc.user_id = ? ORDER BY c.code',
                [$userId],
            ),
            'electives' => $this->all(
                'SELECT c.code AS career, s.code AS subject, s.name AS subject_name, ue.column_index, ue.created_at
                 FROM user_electives ue
                 JOIN careers c ON c.id = ue.career_id
                 JOIN subjects s ON s.id = ue.subject_id
                 WHERE ue.user_id = ? ORDER BY c.code, s.code',
                [$userId],
            ),
            'enrollments' => $enrollments,
            'retakes' => $this->all(
                'SELECT s.code AS subject, r.recursed_count
                 FROM subject_retakes r JOIN subjects s ON s.id = r.subject_id
                 WHERE r.user_id = ? ORDER BY s.code',
                [$userId],
            ),
            'exam_dates' => $this->all(
                'SELECT s.code AS subject, d.kind, d.partial_number, d.attempt_number, d.exam_date, d.created_at
                 FROM exam_dates d JOIN subjects s ON s.id = d.subject_id
                 WHERE d.user_id = ? ORDER BY d.exam_date',
                [$userId],
            ),
            'class_schedule' => $this->all(
                'SELECT s.code AS subject, cs.weekday, cs.start_time, cs.end_time, cs.commission, cs.campus
                 FROM class_sessions cs JOIN subjects s ON s.id = cs.subject_id
                 WHERE cs.user_id = ? ORDER BY cs.weekday, cs.start_time',
                [$userId],
            ),
            'notifications' => [
                'settings' => $this->all(
                    'SELECT concept, channel, enabled FROM notification_settings WHERE user_id = ? ORDER BY concept, channel',
                    [$userId],
                ),
                'unsubscribed_from_news_at' => $this->value(
                    'SELECT created_at FROM email_unsubscribes WHERE user_id = ?',
                    [$userId],
                ),
                // La URL del servicio de push y las claves de cifrado no se exportan: no le
                // sirven a nadie y con ellas se le podrían mandar notificaciones a ese navegador.
                'push_devices' => $this->all(
                    'SELECT user_agent, created_at, last_success_at FROM push_subscriptions WHERE user_id = ? ORDER BY created_at',
                    [$userId],
                ),
                'sent' => $this->all(
                    'SELECT concept, channel, ref, ok, created_at FROM notification_log WHERE user_id = ? ORDER BY created_at',
                    [$userId],
                ),
            ],
            'emails_received' => $this->all(
                'SELECT c.subject, c.category, d.email, d.status, d.created_at
                 FROM email_deliveries d JOIN email_campaigns c ON c.id = d.campaign_id
                 WHERE d.user_id = ? ORDER BY d.created_at',
                [$userId],
            ),
            'feedback' => $this->all(
                'SELECT kind, message, app_version, device, career_code, status, created_at
                 FROM feedback WHERE user_id = ? ORDER BY created_at',
                [$userId],
            ),
            'sessions' => $this->all(
                'SELECT user_agent, ip_address, created_at, last_used_at, expires_at
                 FROM user_sessions WHERE user_id = ? ORDER BY created_at',
                [$userId],
            ),
            'activity_days' => array_map(
                static fn(array $r): string => (string) $r['day'],
                $this->all('SELECT day FROM user_activity_days WHERE user_id = ? ORDER BY day', [$userId]),
            ),
            'events' => $this->all(
                'SELECT name, created_at FROM app_events WHERE user_id = ? ORDER BY created_at',
                [$userId],
            ),
        ];
    }

    // Borra la cuenta y todo lo que cuelga de ella. Casi todas las tablas tienen
    // ON DELETE CASCADE; las que no, se limpian a mano antes.
    //  - email_deliveries: la FK es SET NULL (para que los números de un envío no
    //    cambien) pero guarda la dirección, así que se borran las filas de la persona.
    //  - email_suppressions (rebotes y spam) se deja: no está atada a la cuenta, y
    //    sirve para no volver a mandarle a una dirección que la marcó como spam.
    public function delete(int $userId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $this->pdo->prepare('DELETE FROM email_deliveries WHERE user_id = ?')->execute([$userId]);
            $stmt = $this->pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmt->execute([$userId]);
            $deleted = $stmt->rowCount() > 0;
            $this->pdo->commit();
            return $deleted;
        } catch (\Throwable $e) {
            $this->pdo->rollBack();
            throw $e;
        }
    }

    private function one(string $sql, array $params): ?array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function all(string $sql, array $params): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    private function value(string $sql, array $params): mixed
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $value = $stmt->fetchColumn();
        return $value === false ? null : $value;
    }

    /** @return array<int, list<array>> filas por enrollment_id, sin esa columna */
    private function grouped(string $sql, int $userId): array
    {
        $out = [];
        foreach ($this->all($sql, [$userId]) as $row) {
            $id = (int) $row['enrollment_id'];
            unset($row['enrollment_id']);
            $out[$id][] = $row;
        }
        return $out;
    }

    private function json(mixed $value): mixed
    {
        if (!is_string($value)) {
            return $value;
        }
        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
