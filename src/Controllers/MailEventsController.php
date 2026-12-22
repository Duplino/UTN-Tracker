<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Config\Env;
use App\Http\Request;
use App\Http\Response;
use App\Mail\SesEvents;
use App\Mail\SnsMessage;
use App\Repositories\EmailRepository;
use PDO;

// POST /api/mail/ses-events: avisos de Amazon SES (entregado, rebotado, spam...) que
// llegan por una suscripción HTTPS de SNS. Solo se aceptan mensajes firmados por SNS y
// del tema configurado en MAIL_SNS_TOPIC_ARN; sin esa variable, la ruta no existe (404).
// La primera vez SNS manda una SubscriptionConfirmation: se confirma sola visitando
// su SubscribeURL. Ver docs/ o readme.md, sección Mails.
final class MailEventsController
{
    /** @param (callable(string): ?string)|null $fetch para los tests: baja certificados y confirma suscripciones */
    public function __construct(private PDO $pdo, private $fetch = null)
    {
    }

    public function sns(Request $request): void
    {
        $topic = trim((string) Env::get('MAIL_SNS_TOPIC_ARN', ''));
        if ($topic === '') {
            Response::error('not_found', 404);
        }
        $message = $request->all();
        if (($message['TopicArn'] ?? null) !== $topic) {
            Response::error('unknown_topic', 403);
        }
        if (!(new SnsMessage($this->fetch))->verify($message)) {
            Response::error('invalid_signature', 403);
        }

        switch ($message['Type']) {
            case 'SubscriptionConfirmation':
                $url = (string) ($message['SubscribeURL'] ?? '');
                $ok = SnsMessage::isSnsUrl($url)
                    && ($this->fetch !== null ? ($this->fetch)($url) : SnsMessage::download($url)) !== null;
                error_log('ses-events: confirmación de suscripción ' . ($ok ? 'ok' : 'falló'));
                if (!$ok) {
                    Response::error('confirm_failed', 502);
                }
                Response::noContent();

            case 'Notification':
                $event = json_decode((string) ($message['Message'] ?? ''), true);
                if (!is_array($event)) {
                    Response::error('invalid_message', 400);
                }
                $result = (new SesEvents(new EmailRepository($this->pdo)))->apply($event);
                error_log('ses-events: ' . $result);
                Response::noContent();

            default:
                Response::noContent();
        }
    }
}
