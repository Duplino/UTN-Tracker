<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthMiddleware;
use App\Http\Request;
use App\Http\Response;
use App\Notifications\Concepts;
use App\Notifications\PushSender;
use App\Repositories\NotificationRepository;
use PDO;

// Configuración > Notificaciones.
//   GET    /api/notifications              qué está prendido por concepto y canal, y si hay push
//   PATCH  /api/notifications              {concept, channel, enabled}
//   POST   /api/push/subscriptions         {endpoint, keys: {p256dh, auth}}: activa push en este navegador
//   DELETE /api/push/subscriptions         {endpoint}: lo desactiva
//   POST   /api/push/test                  manda una notificación de prueba a todos sus dispositivos
final class NotificationController
{
    // Servicios de push de los navegadores. El servidor le hace un POST a la URL que
    // manda el navegador, así que solo se aceptan estos (si no, cualquiera podría
    // hacer que el servidor le pegue a una dirección suya o de la red interna).
    private const PUSH_HOSTS = [
        'fcm.googleapis.com',            // Chrome, Edge (Android y escritorio), Opera, Samsung
        'android.googleapis.com',
        'updates.push.services.mozilla.com', // Firefox
        'web.push.apple.com',            // Safari (macOS, iPhone con la app instalada)
    ];
    private const PUSH_HOST_SUFFIXES = ['.push.services.mozilla.com', '.notify.windows.com', '.push.apple.com'];

    public function __construct(private PDO $pdo)
    {
    }

    public function show(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        Response::json($this->state((int) $user['id']));
    }

    public function update(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        $concept = (string) $request->input('concept', '');
        $channel = (string) $request->input('channel', '');
        $enabled = $request->input('enabled');
        if (!Concepts::isValid($concept, $channel)) {
            Response::error('invalid_concept', 422);
        }
        if (!is_bool($enabled)) {
            Response::error('invalid_enabled', 422);
        }
        $repo = new NotificationRepository($this->pdo);
        $repo->setSetting((int) $user['id'], $concept, $channel, $enabled);
        Response::json($this->state((int) $user['id']));
    }

    public function subscribe(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        if (PushSender::publicKey() === null) {
            Response::error('push_disabled', 409);
        }
        $endpoint = (string) $request->input('endpoint', '');
        $keys = $request->input('keys');
        $p256dh = is_array($keys) ? (string) ($keys['p256dh'] ?? '') : '';
        $auth = is_array($keys) ? (string) ($keys['auth'] ?? '') : '';
        if (!self::isPushEndpoint($endpoint)) {
            Response::error('invalid_endpoint', 422);
        }
        if (!self::isBase64Url($p256dh, 255) || !self::isBase64Url($auth, 255)) {
            Response::error('invalid_keys', 422);
        }
        $repo = new NotificationRepository($this->pdo);
        $repo->savePushSubscription((int) $user['id'], $endpoint, $p256dh, $auth, $_SERVER['HTTP_USER_AGENT'] ?? null);
        Response::json($this->state((int) $user['id']));
    }

    public function unsubscribe(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        $endpoint = (string) $request->input('endpoint', '');
        if ($endpoint === '') {
            Response::error('invalid_endpoint', 422);
        }
        $repo = new NotificationRepository($this->pdo);
        $repo->deletePushSubscription((int) $user['id'], $endpoint);
        Response::json($this->state((int) $user['id']));
    }

    public function test(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        $repo = new NotificationRepository($this->pdo);
        $sender = PushSender::fromEnv($repo);
        if (!$sender->isEnabled()) {
            Response::error('push_disabled', 409);
        }
        $sent = $sender->sendToUser((int) $user['id'], [
            'title' => 'Notificaciones activadas',
            'body' => 'Así te van a llegar los recordatorios de parciales y finales.',
            'url' => '/#configuracion/notificaciones',
            'tag' => 'test',
        ]);
        Response::json(['sent' => $sent]);
    }

    public static function isPushEndpoint(string $endpoint): bool
    {
        if (strlen($endpoint) > 1000) {
            return false;
        }
        $parts = parse_url($endpoint);
        if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || isset($parts['port']) || isset($parts['user'])) {
            return false;
        }
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (in_array($host, self::PUSH_HOSTS, true)) {
            return true;
        }
        foreach (self::PUSH_HOST_SUFFIXES as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return true;
            }
        }
        return false;
    }

    private static function isBase64Url(string $value, int $max): bool
    {
        return $value !== '' && strlen($value) <= $max && preg_match('/^[A-Za-z0-9_-]+=*$/', $value) === 1;
    }

    private function state(int $userId): array
    {
        $repo = new NotificationRepository($this->pdo);
        return [
            'settings' => $repo->settings($userId),
            'push' => [
                'publicKey' => PushSender::publicKey(),
                'devices' => $repo->pushDeviceCount($userId),
            ],
        ];
    }
}
