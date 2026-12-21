<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

// Mejoras y requests de los usuarios (tabla feedback, ver
// database/migrations/0018_feedback.sql).
final class FeedbackRepository
{
    public const KINDS = ['idea', 'bug', 'other'];
    public const STATUSES = ['new', 'planned', 'done', 'dismissed'];
    public const DEVICES = ['mobile', 'desktop'];
    public const MIN_LENGTH = 10;
    public const MAX_LENGTH = 2000;
    // Por usuario, en las últimas 24 horas: alcanza para cualquier uso normal y corta
    // a quien quiera llenar la tabla.
    public const DAILY_LIMIT = 5;
    public const ADMIN_PAGE_SIZE = 50;

    public function __construct(private PDO $pdo)
    {
    }

    public function countLastDay(int $userId): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM feedback WHERE user_id = :user_id AND created_at >= NOW() - INTERVAL 1 DAY'
        );
        $stmt->execute(['user_id' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    public function create(int $userId, string $kind, string $message, ?string $appVersion, ?string $device, ?string $careerCode): int
    {
        $this->pdo->prepare(
            'INSERT INTO feedback (user_id, kind, message, app_version, device, career_code)
             VALUES (:user_id, :kind, :message, :app_version, :device, :career_code)'
        )->execute([
            'user_id' => $userId,
            'kind' => $kind,
            'message' => $message,
            'app_version' => $appVersion,
            'device' => $device,
            'career_code' => $careerCode,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Para el panel: más nuevos primero, con el nombre y el email de quien lo mandó.
     *
     * @return array{items: list<array<string,mixed>>, total: int, page: int, pageSize: int, counts: array<string,int>}
     */
    public function list(?string $status, int $page): array
    {
        $where = $status !== null ? 'WHERE f.status = :status' : '';
        $params = $status !== null ? ['status' => $status] : [];

        $count = $this->pdo->prepare("SELECT COUNT(*) FROM feedback f {$where}");
        $count->execute($params);
        $total = (int) $count->fetchColumn();

        $offset = ($page - 1) * self::ADMIN_PAGE_SIZE;
        $stmt = $this->pdo->prepare(
            "SELECT f.id, f.kind, f.message, f.app_version, f.device, f.career_code, f.status,
                    f.github_issue_url, f.created_at, f.updated_at,
                    u.display_name AS user_name, u.email AS user_email, u.avatar_url AS user_avatar
             FROM feedback f
             JOIN users u ON u.id = f.user_id
             {$where}
             ORDER BY f.created_at DESC, f.id DESC
             LIMIT " . self::ADMIN_PAGE_SIZE . " OFFSET {$offset}"
        );
        $stmt->execute($params);
        $items = array_map(static fn (array $r): array => [
            'id' => (int) $r['id'],
            'kind' => $r['kind'],
            'message' => $r['message'],
            'appVersion' => $r['app_version'],
            'device' => $r['device'],
            'careerCode' => $r['career_code'],
            'status' => $r['status'],
            'githubIssueUrl' => $r['github_issue_url'],
            'createdAt' => $r['created_at'],
            'updatedAt' => $r['updated_at'],
            'userName' => $r['user_name'],
            'userEmail' => $r['user_email'],
            'userAvatar' => $r['user_avatar'],
        ], $stmt->fetchAll());

        $counts = array_fill_keys(self::STATUSES, 0);
        foreach ($this->pdo->query('SELECT status, COUNT(*) AS n FROM feedback GROUP BY status')->fetchAll() as $r) {
            $counts[$r['status']] = (int) $r['n'];
        }

        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageSize' => self::ADMIN_PAGE_SIZE, 'counts' => $counts];
    }

    /** @param array{status?: string, githubIssueUrl?: ?string} $changes */
    public function update(int $id, array $changes): bool
    {
        $sets = [];
        $params = ['id' => $id];
        if (array_key_exists('status', $changes)) {
            $sets[] = 'status = :status';
            $params['status'] = $changes['status'];
        }
        if (array_key_exists('githubIssueUrl', $changes)) {
            $sets[] = 'github_issue_url = :url';
            $params['url'] = $changes['githubIssueUrl'];
        }
        if (!$sets) {
            return $this->exists($id);
        }
        $this->pdo->prepare('UPDATE feedback SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
        return $this->exists($id);
    }

    private function exists(int $id): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM feedback WHERE id = :id');
        $stmt->execute(['id' => $id]);
        return (bool) $stmt->fetchColumn();
    }
}
