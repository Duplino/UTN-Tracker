<?php

declare(strict_types=1);

namespace App\Notifications;

use DateTimeImmutable;

// Textos del aviso de mesas de final nuevas, para mail y push (mismo formato que
// ReminderMessages: líneas "- " para listas, **negrita**). Se agrupa por materia:
// Guaraní suele publicar un turno entero de golpe (una mesa por semana de cada materia).
final class ExamTableMessages
{
    // Materias que se listan en un mail; el resto se resume.
    public const MAX_SUBJECTS = 10;

    /**
     * @param list<array> $tables salida de ExamTablePlanner::tables (no vacía)
     * @return array{subject: string, body: string, pushTitle: string, pushBody: string}
     */
    public static function build(array $tables, DateTimeImmutable $now, string $firstName = ''): array
    {
        $hi = $firstName !== '' ? "Hola {$firstName}," : 'Hola,';
        $bySubject = [];
        foreach ($tables as $t) {
            $bySubject[$t['subjectCode']][] = $t;
        }
        $outro = 'Te avisamos porque ' . (count($bySubject) === 1 ? 'la tenés regularizada' : 'las tenés regularizadas')
            . '. Anotate en el SIU Guaraní y, si decidís rendir, cargá la fecha en la agenda para que te recordemos antes.';

        if (count($bySubject) === 1) {
            $name = $tables[0]['subjectName'];
            $n = count($tables);
            $subject = $n === 1
                ? "Hay mesa de final de {$name} el " . ExamTablePlanner::dateLabel($tables[0]['date'])
                : "Hay {$n} mesas de final de {$name}";
            return [
                'subject' => $subject,
                'body' => "{$hi}\n\nGuaraní publicó " . ($n === 1 ? 'una mesa' : 'mesas') . " de final de **{$name}**: "
                    . self::dates($tables) . '.' . self::inscription($tables, $now, "\n\n") . "\n\n{$outro}",
                'pushTitle' => $n === 1 ? "Mesa de final de {$name}" : "{$n} mesas de final de {$name}",
                'pushBody' => self::cut(ucfirst(self::dates($tables, false)) . '.' . self::inscription($tables, $now, ' '), 200),
            ];
        }

        $groups = array_values($bySubject);
        $shown = array_slice($groups, 0, self::MAX_SUBJECTS);
        $lines = array_map(
            static fn (array $g) => "- **{$g[0]['subjectName']}**: " . self::dates($g) . '.' . self::inscription($g, $now, ' '),
            $shown,
        );
        $rest = count($groups) - count($shown);
        if ($rest > 0) {
            $lines[] = $rest === 1 ? '- Y 1 materia más.' : "- Y {$rest} materias más.";
        }
        $n = count($tables);
        $short = array_map(
            static fn (array $g) => $g[0]['subjectName'] . (count($g) === 1 ? ' (' . ExamTablePlanner::dateLabel($g[0]['date']) . ')' : ' (' . count($g) . ' fechas)'),
            $groups,
        );
        return [
            'subject' => "Hay {$n} mesas de final para tus materias",
            'body' => "{$hi}\n\nGuaraní publicó mesas de final de materias que tenés para rendir:\n" . implode("\n", $lines) . "\n\n{$outro}",
            'pushTitle' => "Hay {$n} mesas de final para tus materias",
            'pushBody' => self::cut(implode(' · ', $short), 200),
        ];
    }

    // "el jueves 3/12, el jueves 10/12 y el jueves 17/12 a las 19 (Sede Campus)". La hora
    // y la sede van al final si son las mismas en todas; si no, en cada fecha.
    private static function dates(array $tables, bool $withPlace = true): string
    {
        $times = array_unique(array_map(static fn (array $t) => (string) ($t['startTime'] ?? ''), $tables));
        $places = array_unique(array_map(static fn (array $t) => implode(' o ', $t['locations']), $tables));
        $sameTime = count($times) === 1;
        $samePlace = count($places) === 1;

        $parts = array_map(static function (array $t) use ($sameTime, $samePlace, $withPlace): string {
            $s = 'el ' . ExamTablePlanner::dateLabel($t['date']);
            if (!$sameTime && !empty($t['startTime'])) {
                $s .= ' a las ' . self::hour((string) $t['startTime']);
            }
            if ($withPlace && !$samePlace && $t['locations'] !== []) {
                $s .= ' (' . implode(' o ', $t['locations']) . ')';
            }
            return $s;
        }, $tables);
        $out = self::join($parts);
        if ($sameTime && reset($times) !== '') {
            $out .= ' a las ' . self::hour((string) reset($times));
        }
        if ($withPlace && $samePlace && reset($places) !== '') {
            $out .= ' (' . reset($places) . ')';
        }
        return $out;
    }

    // Cuándo anotarse. Lo de siempre en Guaraní es que cada mesa cierra el día anterior;
    // si es así se dice una vez, y si no, el cierre de la primera.
    private static function inscription(array $tables, DateTimeImmutable $now, string $sep): string
    {
        $first = $tables[0];
        $end = $first['inscriptionEnd'] ?? null;
        if (!$end) {
            return '';
        }
        $nowStr = $now->format('Y-m-d H:i:s');
        $start = $first['inscriptionStart'] ?? null;
        $opens = $start && $start > $nowStr ? ' Abre el ' . ExamTablePlanner::dateTimeLabel($start) . '.' : '';

        if (count($tables) > 1) {
            $endTimes = [];
            foreach ($tables as $t) {
                $e = $t['inscriptionEnd'] ?? null;
                $dayBefore = (new DateTimeImmutable($t['date']))->modify('-1 day')->format('Y-m-d');
                if (!$e || substr($e, 0, 10) !== $dayBefore) {
                    $endTimes = null;
                    break;
                }
                $endTimes[substr($e, 11, 5)] = true;
            }
            if ($endTimes !== null && count($endTimes) === 1) {
                return $sep . 'Para cada una te anotás hasta el día anterior a las ' . self::hour((string) array_key_first($endTimes)) . '.' . $opens;
            }
            return $sep . 'La inscripción a la primera cierra el ' . ExamTablePlanner::dateTimeLabel($end) . '.' . $opens;
        }

        if ($start && $start > $nowStr) {
            return $sep . 'Inscripción del ' . ExamTablePlanner::dateTimeLabel($start) . ' al ' . ExamTablePlanner::dateTimeLabel($end) . '.';
        }
        return $sep . 'Inscripción abierta hasta el ' . ExamTablePlanner::dateTimeLabel($end) . '.';
    }

    private static function hour(string $hm): string
    {
        $hm = substr($hm, 0, 5);
        return str_ends_with($hm, ':00') ? (string) (int) substr($hm, 0, 2) : $hm;
    }

    private static function join(array $parts): string
    {
        if (count($parts) <= 1) {
            return implode('', $parts);
        }
        $last = array_pop($parts);
        return implode(', ', $parts) . ' y ' . $last;
    }

    private static function cut(string $s, int $max): string
    {
        return mb_strlen($s) <= $max ? $s : rtrim(mb_substr($s, 0, $max - 1)) . '…';
    }
}
