<?php

declare(strict_types=1);

namespace App\Notifications;

// Los avisos que se pueden prender o apagar por canal en Configuración >
// Notificaciones. Los mails de novedades (y el Wrapped) no están acá: son el switch
// emailNews de las preferencias, que vive en email_unsubscribes.
final class Concepts
{
    public const EXAM_REMINDERS = 'exam_reminders';
    public const WEEKLY_DIGEST = 'weekly_digest';

    public const CHANNELS = ['mail', 'push'];

    // Valor de cada canal si la persona nunca lo tocó. Push solo llega a los
    // dispositivos donde se activó, así que prenderlo por defecto no manda nada a
    // quien no lo pidió en el navegador.
    private const DEFAULTS = [
        self::EXAM_REMINDERS => ['mail' => true, 'push' => true],
        self::WEEKLY_DIGEST => ['mail' => true, 'push' => true],
    ];

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::DEFAULTS);
    }

    public static function isValid(string $concept, ?string $channel = null): bool
    {
        if (!isset(self::DEFAULTS[$concept])) {
            return false;
        }
        return $channel === null || in_array($channel, self::CHANNELS, true);
    }

    /** @return array<string, array{mail: bool, push: bool}> */
    public static function defaults(): array
    {
        return self::DEFAULTS;
    }

    // Nombre para la página de baja de los mails.
    public static function label(string $concept): string
    {
        return match ($concept) {
            self::EXAM_REMINDERS => 'recordatorios de parciales y finales',
            self::WEEKLY_DIGEST => 'resumen de la semana',
            default => $concept,
        };
    }
}
