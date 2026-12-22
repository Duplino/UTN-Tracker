<?php

declare(strict_types=1);

namespace App\Notifications;

// Las categorías de avisos que se pueden prender o apagar por canal en Configuración >
// Notificaciones (mismo orden que la tabla).
//   - exam_reminders y weekly_digest: automáticas, las manda ReminderRunner.
//   - academic_dates, suggestions y news: las manda el admin a mano desde el panel.
// El mail de news es el de siempre (emailNews, la tabla email_unsubscribes, que es la
// que usa el link de baja de los mails sin categoría): ver NotificationRepository.
final class Concepts
{
    public const EXAM_REMINDERS = 'exam_reminders';
    public const WEEKLY_DIGEST = 'weekly_digest';
    public const ACADEMIC_DATES = 'academic_dates';
    public const SUGGESTIONS = 'suggestions';
    public const NEWS = 'news';

    public const CHANNELS = ['mail', 'push'];

    // Valor de cada canal si la persona nunca lo tocó. Push solo llega a los
    // dispositivos donde se activó, así que prenderlo por defecto no manda nada a
    // quien no lo pidió en el navegador.
    private const DEFAULTS = [
        self::EXAM_REMINDERS => ['mail' => true, 'push' => true],
        self::WEEKLY_DIGEST => ['mail' => true, 'push' => true],
        self::ACADEMIC_DATES => ['mail' => true, 'push' => true],
        // Sugerencias por push es lo que más puede cansar: arranca apagado.
        self::SUGGESTIONS => ['mail' => true, 'push' => false],
        self::NEWS => ['mail' => true, 'push' => true],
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
            self::ACADEMIC_DATES => 'fechas de la facultad',
            self::SUGGESTIONS => 'sugerencias',
            self::NEWS => 'novedades y eventos',
            default => $concept,
        };
    }
}
