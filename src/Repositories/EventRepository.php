<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

// Uso de funciones puntuales, para el panel de superadmin (tabla app_events, ver
// database/migrations/0017_admin_metrics.sql). Solo el nombre del evento y cuándo:
// nunca contenido (notas, materias, archivos).
final class EventRepository
{
    // Los que puede mandar el frontend (POST /api/events), con su nombre en el panel.
    public const CLIENT_EVENTS = [
        'siu_import' => 'Importó la historia académica del SIU',
        'schedule_import' => 'Importó el comprobante de cursada',
        'wrapped_view' => 'Abrió el Wrapped',
        'wrapped_share' => 'Compartió el Wrapped',
    ];

    // Los que anota el backend.
    public const SERVER_EVENTS = [
        'guest_converted' => 'Pasó sus datos de invitado a una cuenta',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    public static function isClientEvent(string $name): bool
    {
        return isset(self::CLIENT_EVENTS[$name]);
    }

    /** @return array<string,string> nombre => descripción */
    public static function labels(): array
    {
        return self::CLIENT_EVENTS + self::SERVER_EVENTS;
    }

    public function record(?int $userId, string $name): void
    {
        $this->pdo->prepare('INSERT INTO app_events (user_id, name) VALUES (:user_id, :name)')
            ->execute(['user_id' => $userId, 'name' => $name]);
    }
}
