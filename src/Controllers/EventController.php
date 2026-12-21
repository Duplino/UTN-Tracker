<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Http\Request;
use App\Http\Response;
use App\Http\Session;
use App\Repositories\EventRepository;
use PDO;

// POST /api/events {name}: el frontend avisa que se usó una función (importar del
// SIU, Wrapped...). Con sesión queda asociado al usuario; en modo invitado se guarda
// sin usuario (se cuenta, pero no se sabe quién fue). Solo nombres de la lista cerrada.
final class EventController
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(Request $request): void
    {
        $name = (string) $request->input('name', '');
        if (!EventRepository::isClientEvent($name)) {
            Response::error('invalid_event', 422);
        }
        $user = Session::currentUser($this->pdo);
        (new EventRepository($this->pdo))->record($user ? (int) $user['id'] : null, $name);
        Response::noContent();
    }
}
