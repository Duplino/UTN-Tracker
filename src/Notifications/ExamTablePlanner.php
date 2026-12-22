<?php

declare(strict_types=1);

namespace App\Notifications;

use DateTimeImmutable;

// Qué mesas de final de Guaraní avisarle a una persona (categoría "Mesas de final").
// Lógica pura, sin base: la usa ExamTableRunner.
//
// Se avisa una mesa cuando:
//  - la materia está Regularizada (cursada aprobada, falta el final);
//  - no tiene ya cargado un final a futuro sin nota (ya eligió fecha: no hace falta);
//  - la mesa es para regulares (las de tipo "Libre" son para quien no la cursó);
//  - es después de hoy y la inscripción no cerró.
// Cada mesa se avisa una sola vez por canal (ref "mesa:CODIGO:FECHA" en notification_log).
final class ExamTablePlanner
{
    private const NEEDS_FINAL = 'Regularizada';

    /**
     * @param list<array> $enrollments EnrollmentRepository::allForUser
     * @param list<array> $tables      GuaraniExamDateRepository::upcoming
     * @param array<string, string> $names código de materia => nombre
     * @param DateTimeImmutable $now hora de Buenos Aires (la de Guaraní)
     * @return list<array{ref: string, subjectCode: string, subjectName: string, date: string,
     *                    startTime: ?string, locations: list<string>, inscriptionStart: ?string, inscriptionEnd: ?string}>
     */
    public static function tables(array $enrollments, array $tables, array $names, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        $nowStr = $now->format('Y-m-d H:i:s');

        $wanted = [];
        foreach ($enrollments as $e) {
            if (($e['status'] ?? '') !== self::NEEDS_FINAL || self::hasUpcomingFinal($e, $today)) {
                continue;
            }
            $wanted[(string) $e['subjectCode']] = true;
        }
        if ($wanted === []) {
            return [];
        }

        $byKey = [];
        foreach ($tables as $t) {
            $code = (string) ($t['subjectCode'] ?? '');
            $date = (string) ($t['date'] ?? '');
            if (!isset($wanted[$code]) || $date <= $today || self::isLibre($t['inscriptionType'] ?? '')) {
                continue;
            }
            $end = $t['inscriptionEnd'] ?? null;
            if ($end !== null && $end !== '' && $end <= $nowStr) {
                continue;
            }
            // El mismo día puede haber mesa en Medrano y en Campus: es una sola fecha.
            $key = "{$code}:{$date}";
            $row = $byKey[$key] ?? [
                'ref' => "mesa:{$key}",
                'subjectCode' => $code,
                'subjectName' => $names[$code] ?? $code,
                'date' => $date,
                'startTime' => null,
                'locations' => [],
                'inscriptionStart' => null,
                'inscriptionEnd' => null,
            ];
            $time = $t['startTime'] ?? null;
            if ($time !== null && ($row['startTime'] === null || $time < $row['startTime'])) {
                $row['startTime'] = $time;
            }
            $loc = trim((string) ($t['location'] ?? ''));
            if ($loc !== '' && !in_array($loc, $row['locations'], true)) {
                $row['locations'][] = $loc;
            }
            $start = $t['inscriptionStart'] ?? null;
            if ($start && ($row['inscriptionStart'] === null || $start < $row['inscriptionStart'])) {
                $row['inscriptionStart'] = $start;
            }
            if ($end && ($row['inscriptionEnd'] === null || $end > $row['inscriptionEnd'])) {
                $row['inscriptionEnd'] = $end;
            }
            $byKey[$key] = $row;
        }

        $out = array_values($byKey);
        usort($out, static fn (array $a, array $b) => [$a['date'], $a['subjectName']] <=> [$b['date'], $b['subjectName']]);
        return $out;
    }

    private static function hasUpcomingFinal(array $enrollment, string $today): bool
    {
        foreach ($enrollment['finals'] ?? [] as $f) {
            $date = $f['examDate'] ?? null;
            if ($date !== null && $date >= $today && ($f['grade'] ?? null) === null) {
                return true;
            }
        }
        return false;
    }

    private static function isLibre(string $type): bool
    {
        return mb_strtolower(trim($type)) === 'libre';
    }

    // "jueves 12/2"
    public static function dateLabel(string $date): string
    {
        return ReminderPlanner::dateLabel($date);
    }

    // "2026-02-10 19:00:00" => "martes 10/2 a las 19"
    public static function dateTimeLabel(string $dateTime): string
    {
        $d = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dateTime);
        if ($d === false) {
            return $dateTime;
        }
        $label = ReminderPlanner::dateLabel($d->format('Y-m-d'));
        $hm = $d->format('H:i');
        if ($hm === '00:00') {
            return $label;
        }
        return $label . ' a las ' . (str_ends_with($hm, ':00') ? (string) (int) substr($hm, 0, 2) : $hm);
    }
}
