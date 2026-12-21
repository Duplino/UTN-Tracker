<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Superadmin;
use App\Http\Request;
use App\Http\Response;
use App\Mail\CampaignSender;
use App\Mail\EmailTemplate;
use App\Mail\Mailer;
use App\Mail\Unsubscribe;
use App\Repositories\AdminMetricsRepository;
use App\Repositories\EmailRepository;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use PDO;

// Mails desde el panel de superadmin.
//   GET  /api/admin/mail               envíos recientes y a cuántos les llegaría uno a todos
//   POST /api/admin/mail/preview       {subject, body, ctaLabel?, ctaUrl?} -> {html}
//   POST /api/admin/mail/test          {..., to}: manda uno de prueba ya mismo
//   POST /api/admin/mail/broadcast     {..., scheduledAt?}: envío a todos (ahora o programado)
//   POST /api/admin/mail/{id}/cancel   cancela un envío a todos que no terminó
// Los envíos a todos los manda bin/mail-worker.php (servicio `mailer` del compose).
final class AdminMailController
{
    // Lo más lejos que se puede programar un envío.
    private const MAX_SCHEDULE_DAYS = 366;

    public function __construct(private PDO $pdo)
    {
    }

    public function index(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $repo = new EmailRepository($this->pdo);
        $mailer = Mailer::fromEnv();
        Response::json([
            'enabled' => $mailer->isEnabled(),
            'from' => $mailer->fromAddress(),
            'adminEmail' => $admin['email'] ?? null,
            'audience' => $repo->audienceCount(),
            'unsubscribed' => $repo->unsubscribedCount(),
            'campaigns' => $repo->list(),
        ]);
    }

    public function preview(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $data = self::validated($request);
        $content = EmailTemplate::render(
            $data['subject'],
            $data['body'],
            $data['ctaLabel'],
            $data['ctaUrl'],
            $admin['display_name'] ?? null,
            Unsubscribe::baseUrl() . '/api/mail/unsubscribe',
        );
        Response::json(['html' => $content['html'], 'text' => $content['text']]);
    }

    public function test(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $data = self::validated($request);
        $to = trim((string) $request->input('to', ''));
        if (filter_var($to, FILTER_VALIDATE_EMAIL) === false || mb_strlen($to) > 255) {
            Response::error('invalid_to', 422);
        }

        $repo = new EmailRepository($this->pdo);
        $user = $repo->findUserByEmail($to);
        if ($user !== null && $repo->isUnsubscribed((int) $user['id'])) {
            Response::error('unsubscribed', 409);
        }

        $now = gmdate('Y-m-d H:i:s');
        $id = $repo->create('test', $data, 'sending', $now, (int) $admin['id']);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'mail_test', "campaign={$id}");

        $campaign = $repo->find($id);
        $error = (new CampaignSender($repo, Mailer::fromEnv()))->sendTo(
            $campaign,
            $user !== null ? (int) $user['id'] : null,
            $to,
            $user['display_name'] ?? null,
        );
        $repo->finish($id, $error === null ? 'sent' : 'failed');
        if ($error !== null) {
            Response::json(['id' => $id, 'error' => 'send_failed', 'detail' => $error], 502);
        }
        Response::json(['id' => $id], 201);
    }

    public function broadcast(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $data = self::validated($request);
        $scheduledAt = self::scheduledAt($request->input('scheduledAt'));

        $repo = new EmailRepository($this->pdo);
        $id = $repo->create('broadcast', $data, 'scheduled', $scheduledAt, (int) $admin['id']);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'mail_broadcast', "campaign={$id} at={$scheduledAt}");
        Response::json(['id' => $id, 'scheduledAt' => $scheduledAt, 'audience' => $repo->audienceCount()], 201);
    }

    public function cancel(Request $request, array $params): void
    {
        $admin = Superadmin::require($this->pdo);
        $id = (int) ($params['id'] ?? 0);
        $repo = new EmailRepository($this->pdo);
        $campaign = $repo->find($id);
        if ($campaign === null || $campaign['kind'] !== 'broadcast') {
            Response::error('not_found', 404);
        }
        if (!$repo->cancel($id)) {
            Response::error('not_cancellable', 409);
        }
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'mail_cancel', "campaign={$id}");
        Response::noContent();
    }

    /** @return array{subject:string, body:string, ctaLabel:?string, ctaUrl:?string} */
    public static function validated(Request $request): array
    {
        $subject = trim(preg_replace('/\s+/u', ' ', (string) $request->input('subject', '')) ?? '');
        $body = trim(str_replace(["\r\n", "\r"], "\n", (string) $request->input('body', '')));
        $ctaLabel = trim((string) $request->input('ctaLabel', ''));
        $ctaUrl = trim((string) $request->input('ctaUrl', ''));

        if ($subject === '' || mb_strlen($subject) > EmailRepository::SUBJECT_MAX) {
            Response::error('invalid_subject', 422);
        }
        if ($body === '' || mb_strlen($body) > EmailRepository::BODY_MAX) {
            Response::error('invalid_body', 422);
        }
        if (($ctaLabel === '') !== ($ctaUrl === '')) {
            Response::error('invalid_cta', 422);
        }
        if ($ctaLabel !== '' && (mb_strlen($ctaLabel) > EmailRepository::CTA_LABEL_MAX
            || mb_strlen($ctaUrl) > EmailRepository::CTA_URL_MAX || !EmailTemplate::isHttpUrl($ctaUrl))) {
            Response::error('invalid_cta', 422);
        }

        return [
            'subject' => $subject,
            'body' => $body,
            'ctaLabel' => $ctaLabel !== '' ? $ctaLabel : null,
            'ctaUrl' => $ctaUrl !== '' ? $ctaUrl : null,
        ];
    }

    // ISO 8601 con zona (lo manda el navegador con toISOString) -> "Y-m-d H:i:s" en UTC.
    // Vacío o en el pasado: ahora.
    public static function scheduledAt(mixed $value, ?DateTimeImmutable $now = null): string
    {
        $utc = new DateTimeZone('UTC');
        $now ??= new DateTimeImmutable('now', $utc);
        if ($value === null || $value === '') {
            return $now->format('Y-m-d H:i:s');
        }
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:\d{2})$/', $value)) {
            Response::error('invalid_scheduled_at', 422);
        }
        try {
            $at = (new DateTimeImmutable($value))->setTimezone($utc);
        } catch (Exception) {
            Response::error('invalid_scheduled_at', 422);
        }
        if ($at > $now->modify('+' . self::MAX_SCHEDULE_DAYS . ' days')) {
            Response::error('invalid_scheduled_at', 422);
        }
        return ($at < $now ? $now : $at)->format('Y-m-d H:i:s');
    }
}
