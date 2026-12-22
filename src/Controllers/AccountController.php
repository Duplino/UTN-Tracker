<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\AuthMiddleware;
use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\AccountRepository;
use PDO;

// Configuración > Cuenta > Mis datos.
//   GET    /api/account/export   descarga en JSON todo lo que la app guarda de la persona
//   DELETE /api/account          {confirm: "<su mail>"}: borra la cuenta y cierra la sesión
final class AccountController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function export(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        $data = (new AccountRepository($this->pdo))->export((int) $user['id']);
        if ($data === null) {
            Response::error('not_found', 404);
        }
        header('Content-Disposition: attachment; filename="' . self::filename(gmdate('Y-m-d')) . '"');
        Response::json($data);
    }

    public function delete(Request $request): void
    {
        $user = AuthMiddleware::requireAuth($this->pdo);
        // Se pide escribir el mail de la cuenta, para que no se borre por un click
        // de más ni por un pedido armado desde otra pestaña de la misma sesión.
        $confirm = $request->input('confirm');
        if (!is_string($confirm) || !self::confirms($confirm, (string) $user['email'])) {
            Response::error('confirmation_mismatch', 422);
        }
        (new AccountRepository($this->pdo))->delete((int) $user['id']);
        error_log(sprintf('account deleted: user %d', (int) $user['id']));
        Session::destroy($this->pdo);
        Response::noContent();
    }

    public static function confirms(string $typed, string $email): bool
    {
        $typed = mb_strtolower(trim($typed));
        return $typed !== '' && hash_equals(mb_strtolower(trim($email)), $typed);
    }

    public static function filename(string $date): string
    {
        return "utn-tracker-mis-datos-{$date}.json";
    }
}
