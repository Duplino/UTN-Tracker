<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Config\Env;
use App\Repositories\NotificationRepository;
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Log\AbstractLogger;
use Stringable;
use Throwable;

// Manda notificaciones push estándar (Web Push con claves VAPID), sin Firebase: el
// navegador de cada persona tiene su propio servicio de push (Google, Mozilla, Apple)
// y este servidor le manda el mensaje cifrado a la URL que el navegador nos dio.
//
// Las claves se generan una sola vez con `php bin/vapid-keys.php` y van en el .env
// (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY, VAPID_SUBJECT). Sin ellas push queda apagado:
// la app no ofrece activarlo y los recordatorios salen solo por mail.
final class PushSender
{
    private ?WebPush $webPush = null;

    public function __construct(private NotificationRepository $repo, private array $vapid)
    {
    }

    public static function fromEnv(NotificationRepository $repo): self
    {
        return new self($repo, [
            'subject' => (string) Env::get('VAPID_SUBJECT', 'mailto:notificaciones@utntracker.com.ar'),
            'publicKey' => (string) Env::get('VAPID_PUBLIC_KEY', ''),
            'privateKey' => (string) Env::get('VAPID_PRIVATE_KEY', ''),
        ]);
    }

    public static function publicKey(): ?string
    {
        $key = (string) Env::get('VAPID_PUBLIC_KEY', '');
        return $key !== '' && (string) Env::get('VAPID_PRIVATE_KEY', '') !== '' ? $key : null;
    }

    public function isEnabled(): bool
    {
        return $this->vapid['publicKey'] !== '' && $this->vapid['privateKey'] !== '';
    }

    /**
     * Manda una notificación a todos los dispositivos de una persona. Devuelve cuántos
     * la recibieron. Los dispositivos que el servicio de push da por muertos se borran.
     *
     * @param array{title: string, body: string, url?: string, tag?: string} $message
     */
    public function sendToUser(int $userId, array $message, ?callable $log = null): int
    {
        if (!$this->isEnabled()) {
            return 0;
        }
        $subscriptions = $this->repo->pushSubscriptions($userId);
        if ($subscriptions === []) {
            return 0;
        }

        $payload = json_encode([
            'title' => $message['title'],
            'body' => $message['body'],
            'url' => $message['url'] ?? '/',
            'tag' => $message['tag'] ?? null,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $ok = 0;
        try {
            $push = $this->webPush();
            foreach ($subscriptions as $s) {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $s['endpoint'],
                    'publicKey' => $s['p256dh'],
                    'authToken' => $s['auth'],
                    'contentEncoding' => 'aes128gcm',
                ]), $payload, ['TTL' => 12 * 3600, 'urgency' => 'normal']);
            }
            foreach ($push->flush() as $report) {
                $endpoint = $report->getEndpoint();
                if ($report->isSuccess()) {
                    $ok++;
                    $this->repo->markPushSuccess($endpoint);
                } elseif ($report->isSubscriptionExpired()) {
                    $this->repo->deletePushEndpoint($endpoint);
                } elseif ($log !== null) {
                    $log('push falló: ' . mb_substr($report->getReason(), 0, 200));
                }
            }
        } catch (Throwable $e) {
            if ($log !== null) {
                $log('push falló: ' . $e->getMessage());
            }
        }
        return $ok;
    }

    private function webPush(): WebPush
    {
        if ($this->webPush === null) {
            $factory = new HttpFactory();
            $this->webPush = new WebPush(
                ['VAPID' => $this->vapid],
                [],
                new Client(['timeout' => 15, 'connect_timeout' => 10, 'http_errors' => false]),
                $factory,
                $factory,
                null,
                // Sin logger, web-push avisa con trigger_error (por ejemplo "instalá GMP o
                // BCMath"), y en la API ese aviso salía impreso antes del JSON: la app no
                // podía leer la respuesta aunque el push hubiera salido.
                new class extends AbstractLogger {
                    public function log($level, string|Stringable $message, array $context = []): void
                    {
                        error_log("web-push {$level}: {$message}");
                    }
                },
            );
            $this->webPush->setReuseVAPIDHeaders(true);
        }
        return $this->webPush;
    }
}
