<?php

declare(strict_types=1);

namespace App\Auth;

use App\Config\Env;
use App\Http\Response;
use App\Http\Session;
use PDO;

// Quién puede entrar al panel de superadmin (/admin.html, /api/admin/*).
//
// La lista vive en el .env (SUPERADMIN_GOOGLE_SUBS: `sub` de Google separados por
// coma), no en la base: no hay forma de volverse admin desde la app. Va por `sub` y
// no por email porque el `sub` no cambia nunca. Para saber el tuyo:
//   SELECT google_sub FROM users WHERE email = 'vos@gmail.com';
//
// El usuario del login de prueba (mock-dev-user) nunca es admin, aunque esté en la
// lista: staging tiene ese login prendido y cualquiera podría entrar con él. Solo
// docker-compose.dev.yml lo habilita, con SUPERADMIN_ALLOW_MOCK=true.
final class Superadmin
{
    public const MOCK_SUB = 'mock-dev-user';

    public static function isSuperadmin(?array $user): bool
    {
        if (!$user || !isset($user['google_sub'])) {
            return false;
        }
        return self::allows(
            (string) $user['google_sub'],
            (string) Env::get('SUPERADMIN_GOOGLE_SUBS', ''),
            Env::get('SUPERADMIN_ALLOW_MOCK') === 'true' && Env::get('MOCK_AUTH_ENABLED') === 'true',
        );
    }

    public static function allows(string $googleSub, string $allowlist, bool $allowMock): bool
    {
        if ($googleSub === '') {
            return false;
        }
        if ($googleSub === self::MOCK_SUB && !$allowMock) {
            return false;
        }
        $subs = array_filter(array_map('trim', explode(',', $allowlist)), static fn (string $s): bool => $s !== '');
        return in_array($googleSub, $subs, true);
    }

    /**
     * Corta con 404 (no 401/403) a quien no es superadmin, para no revelar que el
     * panel existe. Devuelve el usuario.
     */
    public static function require(PDO $pdo): array
    {
        $user = Session::currentUser($pdo);
        if (!self::isSuperadmin($user)) {
            Response::error('not_found', 404);
        }
        return $user;
    }
}
