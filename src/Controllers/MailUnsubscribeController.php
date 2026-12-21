<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Mail\Unsubscribe;
use App\Repositories\EmailRepository;
use PDO;

// Baja de los mails: /api/mail/unsubscribe?u=<id>&t=<firma> (ver App\Mail\Unsubscribe).
//   GET   muestra una página con el botón para confirmar. No da de baja solo: los
//         antivirus y algunos clientes de mail abren los links por su cuenta.
//   POST  da de baja. Lo manda ese botón, o Gmail directo con su "Desuscribirse"
//         (header List-Unsubscribe-Post, RFC 8058).
final class MailUnsubscribeController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function show(Request $request): void
    {
        [$userId, $token] = self::params($request);
        if (!Unsubscribe::verify($userId, $token, Unsubscribe::secret())) {
            self::page(400, 'Link inválido', '<p>Este link de baja no es válido. Si lo copiaste del mail, fijate que esté completo.</p>');
        }
        if ((new EmailRepository($this->pdo))->isUnsubscribed($userId)) {
            self::page(200, 'Ya estás dado de baja', '<p>No te vamos a mandar más mails de novedades de UTN Tracker. Si cambiás de idea, lo volvés a activar en la app, en Configuración.</p>');
        }
        $action = '/api/mail/unsubscribe?u=' . $userId . '&t=' . rawurlencode($token);
        self::page(200, 'Dejar de recibir mails', '<p>¿Querés dejar de recibir los mails de novedades de UTN Tracker (como el Wrapped)? Tu cuenta y tus datos no cambian, y los avisos importantes de tu cuenta te llegan igual.</p>'
            . '<form method="post" action="' . htmlspecialchars($action, ENT_QUOTES) . '"><button type="submit">Sí, no quiero recibir más mails</button></form>');
    }

    public function confirm(Request $request): void
    {
        [$userId, $token] = self::params($request);
        if (!Unsubscribe::verify($userId, $token, Unsubscribe::secret())) {
            self::page(400, 'Link inválido', '<p>Este link de baja no es válido.</p>');
        }
        (new EmailRepository($this->pdo))->unsubscribe($userId);
        self::page(200, 'Listo', '<p>No te vamos a mandar más mails de novedades de UTN Tracker. Si cambiás de idea, lo volvés a activar en la app, en Configuración.</p><p><a href="/">Volver a la app</a></p>');
    }

    /** @return array{0:int, 1:string} */
    private static function params(Request $request): array
    {
        return [(int) $request->query('u', 0), (string) $request->query('t', '')];
    }

    private static function page(int $status, string $title, string $content): never
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
        $title = htmlspecialchars($title, ENT_QUOTES);
        echo '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
            . "<title>{$title} · UTN Tracker</title>"
            . '<style>body{font-family:system-ui,Arial,sans-serif;max-width:480px;margin:15vh auto;padding:0 20px;color:#212529;line-height:1.5}'
            . 'h1{font-size:1.4rem}button{background:#0d6efd;color:#fff;border:0;border-radius:6px;padding:10px 16px;font-size:1rem;cursor:pointer}'
            . 'a{color:#0d6efd}@media (prefers-color-scheme:dark){body{background:#16191d;color:#dee2e6}}</style></head>'
            . "<body><h1>{$title}</h1>{$content}</body></html>";
        exit;
    }
}
