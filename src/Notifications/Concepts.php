<?php

declare(strict_types=1);

namespace App\Notifications;

// Las categorías de avisos que se pueden prender o apagar por canal en Configuración >
// Notificaciones (mismo orden que la tabla).
//   - exam_reminders, weekly_digest y exam_tables: automáticas, las manda ReminderRunner
//     (exam_tables: mesas de final nuevas en Guaraní de materias regularizadas).
//   - academic_dates, suggestions y news: las manda el admin a mano desde el panel.
// El mail de news es el de siempre (emailNews, la tabla email_unsubscribes, que es la
// que usa el link de baja de los mails sin categoría): ver NotificationRepository.
final class Concepts
{
    public const EXAM_REMINDERS = 'exam_reminders';
    public const WEEKLY_DIGEST = 'weekly_digest';
    public const EXAM_TABLES = 'exam_tables';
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
        self::EXAM_TABLES => ['mail' => true, 'push' => true],
        self::ACADEMIC_DATES => ['mail' => true, 'push' => true],
        // Sugerencias por push es lo que más puede cansar: arranca apagado.
        self::SUGGESTIONS => ['mail' => true, 'push' => false],
        self::NEWS => ['mail' => true, 'push' => true],
    ];

    // Las que se mandan a mano desde el panel de admin (mail o push).
    public const MANUAL = [self::ACADEMIC_DATES, self::SUGGESTIONS, self::NEWS];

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

    public static function defaultFor(string $concept, string $channel): bool
    {
        return self::DEFAULTS[$concept][$channel] ?? false;
    }

    /**
     * Condición SQL sobre la fila `u` de users: la persona tiene esa categoría prendida en
     * ese canal (con el default si nunca la tocó). El mail de novedades es
     * email_unsubscribes. Solo arma SQL con categorías y canales conocidos.
     */
    public static function enabledSql(string $concept, string $channel): string
    {
        if (!self::isValid($concept, $channel)) {
            throw new \InvalidArgumentException("categoría inválida: {$concept}/{$channel}");
        }
        if ($concept === self::NEWS && $channel === 'mail') {
            return 'NOT EXISTS (SELECT 1 FROM email_unsubscribes eu WHERE eu.user_id = u.id)';
        }
        $match = "SELECT 1 FROM notification_settings ns WHERE ns.user_id = u.id AND ns.concept = '{$concept}' AND ns.channel = '{$channel}'";
        return self::defaultFor($concept, $channel)
            ? "NOT EXISTS ({$match} AND ns.enabled = 0)"
            : "EXISTS ({$match} AND ns.enabled = 1)";
    }

    // Nombre para la página de baja de los mails.
    public static function label(string $concept): string
    {
        return match ($concept) {
            self::EXAM_REMINDERS => 'recordatorios de parciales y finales',
            self::WEEKLY_DIGEST => 'resumen de la semana',
            self::EXAM_TABLES => 'avisos de mesas de final',
            self::ACADEMIC_DATES => 'fechas de la facultad',
            self::SUGGESTIONS => 'sugerencias',
            self::NEWS => 'novedades y eventos',
            default => $concept,
        };
    }

    // Nombre para el panel de admin.
    public static function title(string $concept): string
    {
        return match ($concept) {
            self::EXAM_REMINDERS => 'Parciales y finales',
            self::WEEKLY_DIGEST => 'Resumen de la semana',
            self::EXAM_TABLES => 'Mesas de final',
            self::ACADEMIC_DATES => 'Fechas de la facultad',
            self::SUGGESTIONS => 'Sugerencias',
            self::NEWS => 'Novedades y eventos',
            default => $concept,
        };
    }
}
