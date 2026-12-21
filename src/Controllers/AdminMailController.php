<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Superadmin;
use App\Config\Env;
use App\Http\Request;
use App\Http\Response;
use App\Mail\CampaignSender;
use App\Mail\EmailTemplate;
use App\Mail\Mailer;
use App\Mail\MailVariables;
use App\Mail\Unsubscribe;
use App\Repositories\AdminMetricsRepository;
use App\Repositories\EmailRepository;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use PDO;

// Mails desde el panel de superadmin.
//   GET  /api/admin/mail               envíos recientes, variables y a cuántos les llegaría uno a todos
//   GET  /api/admin/mail/audience      ?subjects=&activity= -> {count}: a cuántos les llega con esos filtros
//   GET  /api/admin/mail/users         ?q= -> usuarios para "Ver como" en la vista previa
//   POST /api/admin/mail/preview       {subject, body, ctaLabel?, ctaUrl?, previewUserId?} -> {subject, html, text, previewUser}
//   POST /api/admin/mail/test          {..., to, previewUserId?}: manda uno de prueba ya mismo
//   POST /api/admin/mail/broadcast     {..., audience?, scheduledAt?}: envío a todos (ahora o programado)
//   GET  /api/admin/mail/{id}          destinatarios de un envío y qué pasó con cada uno (avisos de SES)
//   POST /api/admin/mail/{id}/cancel   cancela un envío a todos que no terminó
// Las variables ({nombre}, {materias_aprobadas}...) salen de MailVariables. En la vista
// previa y en la prueba se llenan con los datos de previewUserId, o del destinatario
// si es un usuario, o del admin.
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
            'suppressed' => $repo->suppressedCount(),
            // Los avisos de SES solo llegan si está configurado el tema de SNS.
            'eventsEnabled' => trim((string) Env::get('MAIL_SNS_TOPIC_ARN', '')) !== '',
            'stats' => $repo->stats(30),
            'variables' => array_map(
                static fn (string $name, string $label): array => ['name' => $name, 'label' => $label],
                array_keys(MailVariables::VARIABLES),
                array_values(MailVariables::VARIABLES),
            ),
            'campaigns' => $repo->list(),
        ]);
    }

    public function audience(Request $request): void
    {
        Superadmin::require($this->pdo);
        $audience = self::audienceInput([
            'subjects' => $request->query('subjects', 'any'),
            'activity' => $request->query('activity', 'any'),
        ]);
        Response::json(['count' => (new EmailRepository($this->pdo))->audienceCount($audience)]);
    }

    public function users(Request $request): void
    {
        Superadmin::require($this->pdo);
        $q = trim((string) $request->query('q', ''));
        Response::json(['users' => mb_strlen($q) < 2 ? [] : (new EmailRepository($this->pdo))->searchUsers(mb_substr($q, 0, 100))]);
    }

    public function preview(Request $request): void
    {
        $admin = Superadmin::require($this->pdo);
        $data = self::validated($request);
        $repo = new EmailRepository($this->pdo);
        $dataUser = $this->previewUser($request, $repo) ?? $repo->findUser((int) $admin['id']);
        $content = $this->sender($repo)->content(
            self::campaignRow($data),
            $dataUser,
            Unsubscribe::baseUrl() . '/api/mail/unsubscribe',
        );
        Response::json([
            'subject' => $content['subject'],
            'html' => $content['html'],
            'text' => $content['text'],
            'previewUser' => $dataUser === null ? null : [
                'id' => (int) $dataUser['id'],
                'email' => $dataUser['email'],
                'name' => $dataUser['display_name'],
            ],
        ]);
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
        if ($repo->isSuppressed($to)) {
            Response::error('suppressed', 409);
        }

        $now = gmdate('Y-m-d H:i:s');
        $id = $repo->create('test', $data, 'sending', $now, (int) $admin['id']);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'mail_test', "campaign={$id}");

        $campaign = $repo->find($id);
        $dataUser = $this->previewUser($request, $repo) ?? $user ?? $repo->findUser((int) $admin['id']);
        $error = $this->sender($repo)->sendTo($campaign, $user, $to, $dataUser);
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
        $data['audience'] = self::audienceInput($request->input('audience'));
        $scheduledAt = self::scheduledAt($request->input('scheduledAt'));

        $repo = new EmailRepository($this->pdo);
        $id = $repo->create('broadcast', $data, 'scheduled', $scheduledAt, (int) $admin['id']);
        $filters = $data['audience'] === null ? 'todos' : json_encode($data['audience']);
        (new AdminMetricsRepository($this->pdo))->audit((int) $admin['id'], 'mail_broadcast', "campaign={$id} at={$scheduledAt} audience={$filters}");
        Response::json(['id' => $id, 'scheduledAt' => $scheduledAt, 'audience' => $repo->audienceCount($data['audience'])], 201);
    }

    /** Un envío con sus destinatarios y lo que pasó con cada uno. */
    public function show(Request $request, array $params): void
    {
        Superadmin::require($this->pdo);
        $id = (int) ($params['id'] ?? 0);
        $repo = new EmailRepository($this->pdo);
        if ($repo->find($id) === null) {
            Response::error('not_found', 404);
        }
        Response::json(['deliveries' => $repo->deliveries($id)]);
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

        $unknown = MailVariables::unknown($subject, $body, $ctaLabel);
        if ($unknown !== []) {
            Response::json(['error' => 'unknown_variable', 'detail' => implode(', ', array_map(static fn ($v) => '{' . $v . '}', $unknown))], 422);
        }

        return [
            'subject' => $subject,
            'body' => $body,
            'ctaLabel' => $ctaLabel !== '' ? $ctaLabel : null,
            'ctaUrl' => $ctaUrl !== '' ? $ctaUrl : null,
        ];
    }

    /** Filtros de a quién le llega: {subjects, activity}, con claves de EmailRepository::AUDIENCE_FILTERS. */
    public static function audienceInput(mixed $value): ?array
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (!EmailRepository::isValidAudience($value)) {
            Response::error('invalid_audience', 422);
        }
        return EmailRepository::normalizeAudience($value);
    }

    /** Lo validado, con la forma de una fila de email_campaigns (para CampaignSender::content). */
    private static function campaignRow(array $data): array
    {
        return ['subject' => $data['subject'], 'body' => $data['body'], 'cta_label' => $data['ctaLabel'], 'cta_url' => $data['ctaUrl']];
    }

    private function sender(EmailRepository $repo): CampaignSender
    {
        return new CampaignSender($repo, Mailer::fromEnv(), new MailVariables($this->pdo));
    }

    private function previewUser(Request $request, EmailRepository $repo): ?array
    {
        $id = $request->input('previewUserId');
        if ($id === null || $id === '') {
            return null;
        }
        $user = is_numeric($id) ? $repo->findUser((int) $id) : null;
        if ($user === null) {
            Response::error('invalid_preview_user', 422);
        }
        return $user;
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
