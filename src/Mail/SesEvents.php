<?php

declare(strict_types=1);

namespace App\Mail;


/**
 * Avisos de Amazon SES sobre cada mail (event publishing del configuration set por
 * defecto del dominio, publicado en un tema de SNS). Ver
 * https://docs.aws.amazon.com/ses/latest/dg/event-publishing-retrieving-sns-contents.html
 *
 * Cada mail sale con el header X-UTN-Campaign (CampaignSender), que SES devuelve en
 * mail.headers: con eso y la dirección se encuentra la fila de email_deliveries.
 * Un rebote permanente o una queja de spam, además, suprimen la dirección para los
 * próximos envíos (y la queja da de baja al usuario).
 */
final class SesEvents
{
    public const CAMPAIGN_HEADER = 'X-UTN-Campaign';

    public function __construct(private DeliveryOutcomes $repo)
    {
    }

    /**
     * Aplica un evento. Devuelve qué se hizo, para el log.
     */
    public function apply(array $event): string
    {
        $type = (string) ($event['eventType'] ?? $event['notificationType'] ?? '');
        $campaignId = self::campaignId($event['mail'] ?? []);
        $at = self::timestamp($event[lcfirst($type)]['timestamp'] ?? $event['mail']['timestamp'] ?? null);

        switch ($type) {
            case 'Delivery':
                $emails = $event['delivery']['recipients'] ?? [];
                $this->outcome($campaignId, $emails, 'delivered', null, $at);
                return 'delivery ' . count($emails);

            case 'Bounce':
                $bounce = $event['bounce'] ?? [];
                $permanent = ($bounce['bounceType'] ?? '') === 'Permanent';
                $detail = trim(($bounce['bounceType'] ?? '') . ' ' . ($bounce['bounceSubType'] ?? ''));
                $count = 0;
                foreach ($bounce['bouncedRecipients'] ?? [] as $r) {
                    $email = (string) ($r['emailAddress'] ?? '');
                    if ($email === '') {
                        continue;
                    }
                    $count++;
                    $why = self::short($detail . (isset($r['diagnosticCode']) ? ': ' . $r['diagnosticCode'] : ''));
                    $this->outcome($campaignId, [$email], 'bounced', $why, $at);
                    if ($permanent) {
                        $this->repo->suppress($email, 'bounce', $why);
                    }
                }
                return "bounce {$detail} {$count}";

            case 'Complaint':
                $complaint = $event['complaint'] ?? [];
                $detail = self::short((string) ($complaint['complaintFeedbackType'] ?? 'spam'));
                $count = 0;
                foreach ($complaint['complainedRecipients'] ?? [] as $r) {
                    $email = (string) ($r['emailAddress'] ?? '');
                    if ($email === '') {
                        continue;
                    }
                    $count++;
                    $this->outcome($campaignId, [$email], 'complained', $detail, $at);
                    $this->repo->suppress($email, 'complaint', $detail);
                    $this->repo->unsubscribeEmail($email);
                }
                return "complaint {$count}";

            case 'Reject':
                $emails = $event['mail']['destination'] ?? [];
                $this->outcome($campaignId, $emails, 'rejected', self::short((string) ($event['reject']['reason'] ?? '')), $at);
                return 'reject ' . count($emails);

            case 'DeliveryDelay':
                $delay = $event['deliveryDelay'] ?? [];
                $recipients = $delay['delayedRecipients'] ?? [];
                // La documentación lo muestra como objeto suelto; por las dudas, también lista.
                if (isset($recipients['emailAddress'])) {
                    $recipients = [$recipients];
                }
                $emails = array_values(array_filter(array_map(static fn ($r) => (string) ($r['emailAddress'] ?? ''), $recipients)));
                $this->outcome($campaignId, $emails, 'delayed', self::short((string) ($delay['delayType'] ?? '')), $at);
                return 'delay ' . count($emails);

            default:
                return 'ignored ' . ($type !== '' ? $type : '?');
        }
    }

    /** @param list<string> $emails */
    private function outcome(?int $campaignId, array $emails, string $outcome, ?string $detail, string $at): void
    {
        if ($campaignId === null) {
            return; // mail que no salió del panel (por ejemplo, una prueba desde la consola de SES)
        }
        foreach ($emails as $email) {
            $this->repo->recordOutcome($campaignId, (string) $email, $outcome, $detail, $at);
        }
    }

    public static function campaignId(array $mail): ?int
    {
        foreach ($mail['headers'] ?? [] as $header) {
            if (strcasecmp((string) ($header['name'] ?? ''), self::CAMPAIGN_HEADER) === 0) {
                $value = trim((string) ($header['value'] ?? ''));
                return ctype_digit($value) ? (int) $value : null;
            }
        }
        return null;
    }

    /** ISO 8601 de SES -> "Y-m-d H:i:s" en UTC (ahora, si no vino o no se entiende). */
    private static function timestamp(mixed $value): string
    {
        try {
            $date = is_string($value) && $value !== '' ? new \DateTimeImmutable($value) : new \DateTimeImmutable('now');
        } catch (\Exception) {
            $date = new \DateTimeImmutable('now');
        }
        return $date->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    private static function short(string $text): ?string
    {
        $text = trim(preg_replace('/\s+/', ' ', $text) ?? $text);
        return $text === '' ? null : mb_substr($text, 0, 255);
    }
}
