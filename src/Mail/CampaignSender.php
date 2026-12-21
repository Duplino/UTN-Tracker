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

    public function __construct(private EmailRepository $repo, private Mailer $mailer)
    {
    }

    /** @return array{html: string, text: string} */
    public static function content(array $campaign, ?string $recipientName, ?string $unsubscribeUrl): array
    {
        return EmailTemplate::render(
            (string) $campaign['subject'],
            (string) $campaign['body'],
            $campaign['cta_label'] ?? null,
            $campaign['cta_url'] ?? null,
            $recipientName,
            $unsubscribeUrl,
        );
    }

    /** Manda a una persona. Devuelve null si salió, o el error. */
    public function sendTo(array $campaign, ?int $userId, string $email, ?string $name): ?string
    {
        $unsubscribeUrl = $userId !== null ? Unsubscribe::url($userId) : null;
        try {
            $this->mailer->send($email, $name, (string) $campaign['subject'], self::content($campaign, $name, $unsubscribeUrl), $unsubscribeUrl);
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
            $batch = $this->repo->pendingRecipients($id, self::BATCH);
            if ($batch === []) {
                break;
            }
            foreach ($batch as $recipient) {
                $error = $this->sendTo($campaign, $recipient['id'], $recipient['email'], $recipient['display_name']);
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
