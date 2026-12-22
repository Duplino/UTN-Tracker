<?php

declare(strict_types=1);

namespace App\Notifications;

use DateTimeImmutable;

// Qué avisarle a una persona hoy, a partir de su agenda. No toca la base ni manda
// nada: recibe las fechas y las inscripciones ya leídas y devuelve los avisos, así se
// puede probar sola (ver tests/Unit/ReminderPlannerTest.php).
//
// Las fechas salen de los mismos lugares que la agenda (assets/js/agenda.js):
//   - Parciales: exam_dates (ExamDateRepository::allForUser).
//   - Finales: las mesas con fecha de cada inscripción (enrollment_finals).
// Y se descartan igual que ahí: materia ya aprobada, nota ya cargada, o un
// recuperatorio de un parcial que ya se aprobó.
final class ReminderPlanner
{
    public const LEAD_DAYS = [7, 1];
    // Fechas pasadas sin nota que entran en el resumen del lunes.
    public const PENDING_GRADE_DAYS = 30;

    private const APPROVED = ['Aprobada', 'Promocionada'];
    private const WEEKDAYS = [1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo'];
    private const ATTEMPTS = [1 => 'primera fecha', 2 => '1er recuperatorio', 3 => '2do recuperatorio'];

    /**
     * Fechas de la agenda de una persona, cada una con su inscripción (o null).
     *
     * @param list<array{subjectCode: string, partialNumber: ?int, attemptNumber: ?int, date: string}> $partialDates
     * @param list<array> $enrollments inscripciones hidratadas (EnrollmentRepository::allForUser)
     * @param array<string, string> $names código de materia => nombre
     * @return list<array{kind: string, subjectCode: string, subjectName: string, partialNumber: ?int, attemptNumber: ?int, finalAttempt: ?int, date: string, enrollment: ?array}>
     */
    public static function entries(array $partialDates, array $enrollments, array $names): array
    {
        $bySubject = [];
        foreach ($enrollments as $e) {
            $bySubject[$e['subjectCode']] = $e;
        }

        $out = [];
        foreach ($partialDates as $d) {
            $code = (string) $d['subjectCode'];
            $out[] = [
                'kind' => 'parcial',
                'subjectCode' => $code,
                'subjectName' => $names[$code] ?? $code,
                'partialNumber' => (int) $d['partialNumber'],
                'attemptNumber' => (int) $d['attemptNumber'],
                'finalAttempt' => null,
                'date' => (string) $d['date'],
                'enrollment' => $bySubject[$code] ?? null,
            ];
        }
        foreach ($enrollments as $e) {
            foreach ($e['finals'] ?? [] as $f) {
                if (empty($f['examDate'])) {
                    continue;
                }
                $code = (string) $e['subjectCode'];
                $out[] = [
                    'kind' => 'final',
                    'subjectCode' => $code,
                    'subjectName' => $names[$code] ?? $code,
                    'partialNumber' => null,
                    'attemptNumber' => null,
                    'finalAttempt' => (int) $f['attemptNumber'],
                    'date' => (string) $f['examDate'],
                    'enrollment' => $e,
                ];
            }
        }
        usort($out, static fn (array $a, array $b) => [$a['date'], self::order($a)] <=> [$b['date'], self::order($b)]);
        return $out;
    }

    /**
     * Recordatorios de hoy: las fechas que caen dentro de 7 días o mañana.
     *
     * @return list<array> cada fecha con 'days' (7 o 1) y 'ref' (para no repetirlo)
     */
    public static function reminders(array $entries, DateTimeImmutable $today): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $days = self::daysUntil($entry['date'], $today);
            if (!in_array($days, self::LEAD_DAYS, true) || !self::stillToTake($entry)) {
                continue;
            }
            $out[] = $entry + ['days' => $days, 'ref' => self::ref($entry) . ':d' . $days];
        }
        return $out;
    }

    /**
     * Resumen de la semana: qué se rinde en los próximos 7 días (hoy incluido) y qué
     * fechas ya pasaron sin nota cargada. null si no hay nada que contar.
     *
     * @return array{upcoming: list<array>, pendingGrades: list<array>}|null
     */
    public static function digest(array $entries, DateTimeImmutable $today): ?array
    {
        $upcoming = [];
        $pending = [];
        foreach ($entries as $entry) {
            $days = self::daysUntil($entry['date'], $today);
            if ($days === null) {
                continue;
            }
            if ($days >= 0 && $days < 7 && self::stillToTake($entry)) {
                $upcoming[] = $entry + ['days' => $days];
            } elseif ($days < 0 && $days >= -self::PENDING_GRADE_DAYS && self::needsGrade($entry)) {
                $pending[] = $entry + ['days' => $days];
            }
        }
        if ($upcoming === [] && $pending === []) {
            return null;
        }
        return ['upcoming' => $upcoming, 'pendingGrades' => $pending];
    }

    // ¿Todavía hay que rendir esta fecha? No, si la materia ya está aprobada, si la
    // nota ya está cargada, o si es un recuperatorio y la instancia anterior ya se
    // aprobó. Si no hay inscripción no se puede saber: se avisa igual.
    public static function stillToTake(array $entry): bool
    {
        $enrollment = $entry['enrollment'] ?? null;
        if ($enrollment === null) {
            return true;
        }
        if (in_array($enrollment['status'] ?? '', self::APPROVED, true)) {
            return false;
        }
        if (self::gradeFor($entry, $enrollment) !== null) {
            return false;
        }
        if ($entry['kind'] === 'final' || $entry['attemptNumber'] <= 1) {
            return true;
        }
        $prev = self::gradeFor(['attemptNumber' => $entry['attemptNumber'] - 1] + $entry, $enrollment);
        return $prev === null || $prev < self::minNote($enrollment);
    }

    // ¿Falta cargar la nota de esta fecha (ya pasada)? Mismo criterio que needsGrade
    // de agenda.js: un recuperatorio solo cuenta si el anterior tiene nota y no alcanzó.
    public static function needsGrade(array $entry): bool
    {
        $enrollment = $entry['enrollment'] ?? null;
        if ($enrollment === null || in_array($enrollment['status'] ?? '', self::APPROVED, true)) {
            return false;
        }
        if (self::gradeFor($entry, $enrollment) !== null) {
            return false;
        }
        if ($entry['kind'] === 'final' || $entry['attemptNumber'] <= 1) {
            return true;
        }
        $prev = self::gradeFor(['attemptNumber' => $entry['attemptNumber'] - 1] + $entry, $enrollment);
        return $prev !== null && $prev < self::minNote($enrollment);
    }

    // "Parcial 1 (1er recuperatorio)" o "Final".
    public static function examLabel(array $entry): string
    {
        if ($entry['kind'] === 'final') {
            return 'Final';
        }
        $label = 'Parcial ' . $entry['partialNumber'];
        return (int) $entry['attemptNumber'] > 1
            ? $label . ' (' . (self::ATTEMPTS[$entry['attemptNumber']] ?? 'instancia ' . $entry['attemptNumber']) . ')'
            : $label;
    }

    // "martes 20/4"
    public static function dateLabel(string $date): string
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false) {
            return $date;
        }
        return self::WEEKDAYS[(int) $d->format('N')] . ' ' . $d->format('j/n');
    }

    public static function daysUntil(string $date, DateTimeImmutable $today): ?int
    {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($d === false) {
            return null;
        }
        $t = DateTimeImmutable::createFromFormat('!Y-m-d', $today->format('Y-m-d'));
        return (int) round(($d->getTimestamp() - $t->getTimestamp()) / 86400);
    }

    // Identifica la fecha (sin el "cuántos días antes"): si se mueve, es otra.
    public static function ref(array $entry): string
    {
        return $entry['kind'] === 'final'
            ? "final:{$entry['subjectCode']}:{$entry['finalAttempt']}:{$entry['date']}"
            : "parcial:{$entry['subjectCode']}:{$entry['partialNumber']}:{$entry['attemptNumber']}:{$entry['date']}";
    }

    private static function gradeFor(array $entry, array $enrollment): ?int
    {
        if ($entry['kind'] === 'final') {
            foreach ($enrollment['finals'] ?? [] as $f) {
                if ((int) $f['attemptNumber'] === (int) $entry['finalAttempt']) {
                    return $f['grade'] !== null ? (int) $f['grade'] : null;
                }
            }
            return null;
        }
        $grade = $enrollment['partials'][$entry['partialNumber']][$entry['attemptNumber']] ?? null;
        return $grade !== null ? (int) $grade : null;
    }

    private static function minNote(array $enrollment): int
    {
        return (int) ($enrollment['schemeConfig']['regularization']['min_note'] ?? 6);
    }

    private static function order(array $e): int
    {
        return $e['kind'] === 'final' ? 1000 : (int) $e['partialNumber'] * 10 + (int) $e['attemptNumber'];
    }
}
