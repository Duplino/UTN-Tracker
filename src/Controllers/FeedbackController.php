<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthMiddleware;
use App\Auth\Superadmin;
use App\Http\Request;
use App\Http\Response;
use App\Repositories\AdminMetricsRepository;
use App\Repositories\FeedbackRepository;
use PDO;

// Mejoras y requests.
//   POST  /api/feedback             {kind, message, appVersion?, device?, careerCode?}: con sesión.
//   GET   /api/admin/feedback       ?status=&page=: lista para el panel de superadmin.
//   PATCH /api/admin/feedback/{id}  {status?, githubIssueUrl?}: superadmin.
final class FeedbackController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);

        $kind = (string) $request->input('kind', '');
        if (!in_array($kind, FeedbackRepository::KINDS, true)) {
            Response::error('invalid_kind', 422);
        }
        $message = self::cleanMessage((string) $request->input('message', ''));
        $length = mb_strlen($message);
        if ($length < FeedbackRepository::MIN_LENGTH) {
            Response::error('message_too_short', 422);
        }
        if ($length > FeedbackRepository::MAX_LENGTH) {
            Response::error('message_too_long', 422);
        }

        $repo = new FeedbackRepository($this->pdo);
        if ($repo->countLastDay((int) $user['id']) >= FeedbackRepository::DAILY_LIMIT) {
            Response::error('rate_limited', 429);
        }

        $device = (string) $request->input('device', '');
        $id = $repo->create(
            (int) $user['id'],
            $kind,
            $message,
            self::shortText($request->input('appVersion'), 40),
            in_array($device, FeedbackRepository::DEVICES, true) ? $device : null,
            self::shortText($request->input('careerCode'), 60),
        );
        Response::json(['id' => $id], 201);
    }

    public function adminIndex(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $status = (string) $request->query('status', '');
        $status = in_array($status, FeedbackRepository::STATUSES, true) ? $status : null;
        $page = max(1, (int) $request->query('page', 1));

        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'feedback', 'status=' . ($status ?? 'all') . " page={$page}");
        Response::json((new FeedbackRepository($this->pdo))->list($status, $page));
    }

    public function adminUpdate(Request $request, array $params): void
    {
        $admin = Superadmin::require($this->pdo);
        $id = (int) ($params['id'] ?? 0);
        $body = $request->all();
        $changes = [];

        if (array_key_exists('status', $body)) {
            if (!in_array($body['status'], FeedbackRepository::STATUSES, true)) {
                Response::error('invalid_status', 422);
            }
            $changes['status'] = $body['status'];
        }
        if (array_key_exists('githubIssueUrl', $body)) {
            $url = trim((string) ($body['githubIssueUrl'] ?? ''));
            if ($url !== '' && !self::isGithubIssueUrl($url)) {
                Response::error('invalid_github_issue_url', 422);
            }
            $changes['githubIssueUrl'] = $url === '' ? null : $url;
        }

        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'feedback_update', "id={$id}");
        if (!(new FeedbackRepository($this->pdo))->update($id, $changes)) {
            Response::error('not_found', 404);
        }
        Response::noContent();
    }

    /** Solo links a un issue o PR de github.com (se muestran como link en el panel). */
    public static function isGithubIssueUrl(string $url): bool
    {
        return strlen($url) <= 255
            && preg_match('#^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/(issues|pull)/\d+/?$#', $url) === 1;
    }

    /** Saca caracteres de control (salvo saltos de línea y tabs) y espacios en los bordes. */
    public static function cleanMessage(string $message): string
    {
        $message = str_replace("\r\n", "\n", $message);
        $message = preg_replace('/[^\P{Cc}\n\t]/u', '', $message) ?? '';
        return trim($message);
    }

    private static function shortText(mixed $value, int $max): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(preg_replace('/\p{Cc}/u', '', $value) ?? '');
        return $value === '' ? null : mb_substr($value, 0, $max);
    }
}
