<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\Env;
use App\Notifications\Concepts;
use App\Notifications\PushSender;
use App\Repositories\EmailRepository;
use RuntimeException;

// Manda un envío del panel (email_campaigns), por mail o por push. Lo usan el panel
// (prueba a una persona, en el momento) y bin/mail-worker.php (envío a todos, de a uno,
// respetando el límite por segundo de SES).
final class CampaignSender
{
    private const BATCH = 50;

    public function __construct(
        private EmailRepository $repo,
        private Mailer $mailer,
        private MailVariables $variables,
        private ?PushSender $push = null,
    ) {
    }

    // Link de baja de un mail del panel: el de esa categoría, o el de siempre para novedades.
    public static function unsubscribeUrl(int $userId, string $category): string
    {
        return $category === Concepts::NEWS ? Unsubscribe::url($userId) : Unsubscribe::url($userId, null, null, $category);
    }

    /**
     * Título, texto y link de un push para una persona: las variables reemplazadas y sin
     * el formato del mail (**negrita**).
     *
     * @return array{title: string, body: string, url: string}
     */
    public function pushContent(array $campaign, ?array $user): array
    {
        $title = (string) $campaign['subject'];
        $body = (string) $campaign['body'];
        $needed = MailVariables::used($title, $body);
        $values = $needed === [] ? [] : $this->variables->forUser($user ?? [], $needed);
        $plain = static fn (string $t): string => trim(preg_replace('/\*\*(.+?)\*\*/s', '$1', $t) ?? $t);
        return [
            'title' => $plain(MailVariables::apply($title, $values)),
            'body' => $plain(MailVariables::apply($body, $values)),
            'url' => self::pushPath($campaign['cta_url'] ?? null),
        ];
    }

    // El push abre la app: un camino de la app ("/#agenda") o un link a la app entera
    // (APP_URL/...), que se pasa a camino. Cualquier otra cosa abre el inicio.
    public static function pushPath(?string $url, ?string $base = null): string
    {
        $url = trim((string) $url);
        $base = rtrim($base ?? Unsubscribe::baseUrl(), '/');
        if ($url !== '' && str_starts_with($url, $base . '/')) {
            $url = substr($url, strlen($base));
        }
        return preg_match('~^/(?!/)~', $url) === 1 ? $url : '/';
    }

    public static function isPushLink(string $url, ?string $base = null): bool
    {
        $base = rtrim($base ?? Unsubscribe::baseUrl(), '/');
        return preg_match('~^/(?!/)~', $url) === 1 || str_starts_with($url, $base . '/') || $url === $base;
    }

    /**
     * Manda un push a una persona (a todos sus dispositivos). Devuelve null si le llegó a
     * alguno, o el error.
     */
    public function pushTo(array $campaign, array $recipient, ?array $dataUser = null): ?string
    {
        if ($this->push === null || !$this->push->isEnabled()) {
            $error = 'push apagado en el servidor (VAPID_*)';
        } else {
            $content = $this->pushContent($campaign, $dataUser ?? $recipient);
            $sent = $this->push->sendToUser((int) $recipient['id'], $content + ['tag' => 'campaign:' . $campaign['id']]);
            $error = $sent > 0 ? null : 'ningún dispositivo lo recibió';
        }
        $this->repo->recordDelivery((int) $campaign['id'], (int) $recipient['id'], (string) $recipient['email'], $error);
        return $error;
    }

    /**
     * Asunto, HTML y texto de un envío para una persona: reemplaza las variables con
     * sus datos (ver MailVariables) y arma el mail.
     *
     * @param array $campaign fila de email_campaigns (o lo mismo armado a mano para la vista previa)
     * @param array|null $user fila de users de quien pone los datos (null: variables vacías)
     * @return array{subject: string, html: string, text: string}
     */
    public function content(array $campaign, ?array $user, ?string $unsubscribeUrl): array
    {
        $subject = (string) $campaign['subject'];
        $body = (string) $campaign['body'];
        $ctaLabel = $campaign['cta_label'] ?? null;
        $needed = MailVariables::used($subject, $body, (string) $ctaLabel);
        $values = $needed === [] ? [] : $this->variables->forUser($user ?? [], $needed);
        $subject = MailVariables::apply($subject, $values);
        $rendered = EmailTemplate::render(
            $subject,
            MailVariables::apply($body, $values),
            $ctaLabel !== null ? MailVariables::apply($ctaLabel, $values) : null,
            $campaign['cta_url'] ?? null,
            $unsubscribeUrl,
        );
        return ['subject' => $subject] + $rendered;
    }

    /**
     * Manda a una persona. Devuelve null si salió, o el error.
     *
     * @param array|null $recipient fila de users del destinatario (null si la dirección no es de un usuario)
     * @param array|null $dataUser de quién salen los datos de las variables, si no es el destinatario
     */
    public function sendTo(array $campaign, ?array $recipient, string $email, ?array $dataUser = null): ?string
    {
        $userId = $recipient !== null ? (int) $recipient['id'] : null;
        $unsubscribeUrl = $userId !== null ? self::unsubscribeUrl($userId, EmailRepository::categoryOf($campaign)) : null;
        try {
            $content = $this->content($campaign, $dataUser ?? $recipient, $unsubscribeUrl);
            // El header vuelve en los avisos de SES: así se sabe de qué envío es cada uno.
            $headers = [SesEvents::CAMPAIGN_HEADER => (string) $campaign['id']];
            $this->mailer->send($email, $recipient['display_name'] ?? null, $content['subject'], $content, $unsubscribeUrl, $headers);
            $error = null;
        } catch (RuntimeException $e) {
            $error = $e->getMessage() !== '' ? $e->getMessage() : 'error';
        }
        $this->repo->recordDelivery((int) $campaign['id'], $userId, $email, $error);
        return $error;
    }

    /**
     * Manda un envío a todos hasta terminar (o hasta que lo cancelen desde el panel).
     *
     * @param callable(string): void $log
     */
    public function runBroadcast(array $campaign, callable $log): void
    {
        $id = (int) $campaign['id'];
        $channel = EmailRepository::channelOf($campaign);
        $category = EmailRepository::categoryOf($campaign);
        // El límite por segundo es de SES; los servicios de push aguantan mucho más.
        $perSecond = $channel === 'push' ? 20 : max(1, (int) Env::get('MAIL_RATE_PER_SECOND', '5'));
        $pause = (int) (1_000_000 / $perSecond);
        $sent = 0;
        $failed = 0;
        $log("envío #{$id} ({$channel}, {$category}) «{$campaign['subject']}»: arranca ({$campaign['recipients_total']} destinatarios)");

        while (true) {
            if ($this->repo->status($id) !== 'sending') {
                $log("envío #{$id}: cancelado ({$sent} enviados en esta corrida)");
                return;
            }
            $batch = $this->repo->pendingRecipients($id, self::BATCH, EmailRepository::normalizeAudience($campaign['audience'] ?? null), $channel, $category);
            if ($batch === []) {
                break;
            }
            foreach ($batch as $recipient) {
                $error = $channel === 'push'
                    ? $this->pushTo($campaign, $recipient)
                    : $this->sendTo($campaign, $recipient, $recipient['email']);
                if ($error === null) {
                    $sent++;
                } else {
                    $failed++;
                    $log("envío #{$id}: falló {$recipient['email']}: {$error}");
                }
                usleep($pause);
            }
        }

        // Si no salió ninguno (SMTP mal configurado, por ejemplo) queda como fallido.
        $final = $this->repo->find($id);
        $allFailed = $final !== null && (int) $final['sent_count'] === 0 && (int) $final['failed_count'] > 0;
        $this->repo->finish($id, $allFailed ? 'failed' : 'sent');
        $log("envío #{$id}: terminado ({$sent} enviados, {$failed} fallidos en esta corrida)");
    }
}
