<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\Env;

// Link de baja de cada mail: /api/mail/unsubscribe?u=<id>&t=<firma>. La firma es un
// HMAC del id del usuario, así nadie puede dar de baja a otro cambiando el número, y
// no hace falta guardar tokens en la base.
//
// Los recordatorios (ver App\Notifications\Concepts) llevan además &c=<concepto>: ese
// link apaga solo ese tipo de mail, y la firma incluye el concepto.
//
// El secreto es MAIL_UNSUBSCRIBE_SECRET; si no está, se deriva de DB_PASSWORD (que ya
// es secreto y no cambia). Cambiar el secreto invalida los links de los mails viejos.
final class Unsubscribe
{
    public static function token(int $userId, string $secret, ?string $concept = null): string
    {
        $data = 'unsubscribe:' . $userId . ($concept !== null ? ':' . $concept : '');
        return substr(hash_hmac('sha256', $data, $secret), 0, 32);
    }

    public static function verify(int $userId, string $token, string $secret, ?string $concept = null): bool
    {
        return $userId > 0 && $token !== '' && hash_equals(self::token($userId, $secret, $concept), $token);
    }

    public static function url(int $userId, ?string $baseUrl = null, ?string $secret = null, ?string $concept = null): string
    {
        $base = rtrim($baseUrl ?? self::baseUrl(), '/');
        return $base . '/api/mail/unsubscribe?u=' . $userId . '&t=' . self::token($userId, $secret ?? self::secret(), $concept)
            . ($concept !== null ? '&c=' . rawurlencode($concept) : '');
    }

    public static function secret(): string
    {
        $secret = (string) Env::get('MAIL_UNSUBSCRIBE_SECRET', '');
        if ($secret !== '') {
            return $secret;
        }
        return hash('sha256', 'utn-tracker-unsubscribe|' . Env::get('DB_PASSWORD', ''));
    }

    // Dirección pública de la app, para los links de los mails.
    public static function baseUrl(): string
    {
        return (string) Env::get('APP_URL', 'https://app.utntracker.com.ar');
    }
}
