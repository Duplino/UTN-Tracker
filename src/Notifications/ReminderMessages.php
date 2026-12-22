<?php

declare(strict_types=1);

namespace App\Notifications;

// Textos de los recordatorios y del resumen semanal, para mail y para push. El cuerpo
// del mail usa el formato de EmailTemplate (líneas "- " para listas, **negrita**).
final class ReminderMessages
{
    /**
     * Recordatorios de un mismo día (pueden ser varios: dos parciales mañana, un
     * final en una semana...). Uno solo arma un mensaje puntual.
     *
     * @param list<array> $items salida de ReminderPlanner::reminders
     * @return array{subject: string, body: string, pushTitle: string, pushBody: string}
     */
    public static function reminders(array $items, string $firstName = ''): array
    {
        $hi = $firstName !== '' ? "Hola {$firstName}," : 'Hola,';
        if (count($items) === 1) {
            $it = $items[0];
            $what = ReminderPlanner::examLabel($it) . ' de ' . $it['subjectName'];
            $when = self::when($it['days']);
            $date = ReminderPlanner::dateLabel($it['date']);
            return [
                'subject' => ucfirst($when) . ": {$what}",
                'body' => "{$hi}\n\nTe recordamos que {$when} ({$date}) tenés **{$what}**."
                    . ($it['days'] === 1 ? "\n\n¡Éxitos!" : ''),
                'pushTitle' => ucfirst($when) . ": {$what}",
                'pushBody' => ucfirst($date) . ($it['days'] === 1 ? '. ¡Éxitos!' : '.'),
            ];
        }

        $lines = array_map(
            static fn (array $it) => '- ' . ucfirst(self::when($it['days'])) . ' (' . ReminderPlanner::dateLabel($it['date']) . '): **'
                . ReminderPlanner::examLabel($it) . '** de ' . $it['subjectName'],
            $items,
        );
        $short = array_map(
            static fn (array $it) => ReminderPlanner::examLabel($it) . ' de ' . $it['subjectName'] . ' (' . self::when($it['days']) . ')',
            $items,
        );
        $n = count($items);
        return [
            'subject' => "Tenés {$n} exámenes cerca",
            'body' => "{$hi}\n\nTe recordamos lo que se viene:\n" . implode("\n", $lines),
            'pushTitle' => "Tenés {$n} exámenes cerca",
            'pushBody' => implode(' · ', $short),
        ];
    }

    /**
     * @param array{upcoming: list<array>, pendingGrades: list<array>} $digest
     * @return array{subject: string, body: string, pushTitle: string, pushBody: string}
     */
    public static function digest(array $digest, string $firstName = ''): array
    {
        $hi = $firstName !== '' ? "Hola {$firstName}," : 'Hola,';
        $parts = [$hi];
        $push = [];

        $upcoming = $digest['upcoming'];
        if ($upcoming !== []) {
            $parts[] = 'Esta semana tenés:';
            $parts[] = implode("\n", array_map(
                static fn (array $it) => '- ' . ucfirst(ReminderPlanner::dateLabel($it['date'])) . ': **'
                    . ReminderPlanner::examLabel($it) . '** de ' . $it['subjectName'],
                $upcoming,
            ));
            $push[] = count($upcoming) === 1
                ? '1 examen esta semana'
                : count($upcoming) . ' exámenes esta semana';
        } else {
            $parts[] = 'Esta semana no tenés exámenes en la agenda.';
        }

        $pending = $digest['pendingGrades'];
        if ($pending !== []) {
            $parts[] = 'Y te falta cargar la nota de:';
            $parts[] = implode("\n", array_map(
                static fn (array $it) => '- ' . ReminderPlanner::examLabel($it) . ' de ' . $it['subjectName']
                    . ' (' . ReminderPlanner::dateLabel($it['date']) . ')',
                $pending,
            ));
            $push[] = count($pending) === 1 ? '1 nota sin cargar' : count($pending) . ' notas sin cargar';
        }

        $subject = $upcoming !== []
            ? (count($upcoming) === 1 ? 'Tu semana: 1 examen' : 'Tu semana: ' . count($upcoming) . ' exámenes')
            : 'Tu semana: notas para cargar';
        return [
            'subject' => $subject,
            'body' => implode("\n\n", $parts),
            'pushTitle' => 'Tu semana en UTN Tracker',
            'pushBody' => ucfirst(implode(' y ', $push)) . '.',
        ];
    }

    private static function when(int $days): string
    {
        return match ($days) {
            0 => 'hoy',
            1 => 'mañana',
            7 => 'en una semana',
            default => "en {$days} días",
        };
    }
}
