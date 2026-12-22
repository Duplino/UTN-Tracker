<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\Env;
use App\Repositories\EmailRepository;
use RuntimeException;

// Manda los mails de un envío (email_campaigns). Lo usan el panel (mail de prueba, uno
// solo y en el momento) y bin/mail-worker.php (envío a todos, de a uno, respetando el
// límite por segundo de SES).
final class CampaignSender
{
    private const BATCH = 50;

    public function __construct(private EmailRepository $repo, private Mailer $mailer, private MailVariables $variables)
    {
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
        $unsubscribeUrl = $userId !== null ? Unsubscribe::url($userId) : null;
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
        $perSecond = max(1, (int) Env::get('MAIL_RATE_PER_SECOND', '5'));
        $pause = (int) (1_000_000 / $perSecond);
        $sent = 0;
        $failed = 0;
        $log("envío #{$id} «{$campaign['subject']}»: arranca ({$campaign['recipients_total']} destinatarios)");

        while (true) {
            if ($this->repo->status($id) !== 'sending') {
                $log("envío #{$id}: cancelado ({$sent} enviados en esta corrida)");
                return;
            }
            $batch = $this->repo->pendingRecipients($id, self::BATCH, EmailRepository::normalizeAudience($campaign['audience'] ?? null));
            if ($batch === []) {
                break;
            }
            foreach ($batch as $recipient) {
                $error = $this->sendTo($campaign, $recipient, $recipient['email']);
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
