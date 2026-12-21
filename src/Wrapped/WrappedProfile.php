<?php

declare(strict_types=1);

namespace App\Wrapped;

/**
 * Perfil del año del wrapped ("Promoción serial", "Revancha cumplida", ...), para
 * ver en el admin cómo se reparten entre los usuarios.
 *
 * Espejo de la función personality() de public_html/assets/js/wrapped/stats.js:
 * mantener las dos iguales. tests/fixtures/wrapped-profile-cases.json corre en los
 * dos lados (WrappedProfileTest y tests/js/wrapped.test.mjs).
 *
 * Las inscripciones vienen con la forma que arma EnrollmentRepository (subjectCode,
 * enrollmentYear, status, schemeConfig, partials, finals, recursedCount).
 */
final class WrappedProfile
{
    // Parte de las materias del año que tiene que estar promocionada para
    // "Promoción serial" (con un mínimo de 2).
    public const PROMO_SHARE = 0.75;

    public const TITLES = [
        'Promoción serial',
        'Revancha cumplida',
        'Máquina de rendir finales',
        'Especialista en remontadas',
        'Modo maratón',
        'Cuadro de honor',
        'Constancia pura',
    ];

    // El wrapped de un año se ve hasta febrero del siguiente.
    public static function year(\DateTimeInterface $now): int
    {
        $y = (int) $now->format('Y');
        return (int) $now->format('n') >= 3 ? $y : $y - 1;
    }

    // null si el usuario no tiene nada del año (le sale el wrapped vacío).
    public static function compute(array $enrollments, int $year, float $promoShare = self::PROMO_SHARE): ?string
    {
        $ofYear = array_values(array_filter($enrollments, static fn(array $e) => (int) ($e['enrollmentYear'] ?? 0) === $year));
        $count = count($ofYear);

        $finalsCount = 0;
        $finalsApproved = 0;
        foreach ($enrollments as $e) {
            $min = self::approveMin($e);
            foreach ($e['finals'] ?? [] as $f) {
                if (!isset($f['grade']) || $f['grade'] === null) {
                    continue;
                }
                $y = self::yearOf($f['examDate'] ?? null);
                if ($y === $year || ($y === null && (int) ($e['enrollmentYear'] ?? 0) === $year)) {
                    $finalsCount++;
                    if ((int) $f['grade'] >= $min) {
                        $finalsApproved++;
                    }
                }
            }
        }

        if ($count === 0 && $finalsCount === 0) {
            return null;
        }

        $promos = 0;
        $recoveries = 0;
        $retaken = null;
        foreach ($ofYear as $e) {
            if (($e['status'] ?? null) === 'Promocionada') {
                $promos++;
            }
            foreach ($e['partials'] ?? [] as $attempts) {
                foreach ($attempts as $attempt => $grade) {
                    if ($grade !== null && (int) $attempt >= 2) {
                        $recoveries++;
                    }
                }
            }
            $r = (int) ($e['recursedCount'] ?? 0);
            if ($r > 0 && ($retaken === null || $r > (int) ($retaken['recursedCount'] ?? 0))) {
                $retaken = $e;
            }
        }

        if ($promos >= 2 && $promos >= $count * $promoShare) {
            return 'Promoción serial';
        }
        if ($retaken !== null && in_array($retaken['status'] ?? null, ['Promocionada', 'Aprobada', 'Regularizada'], true)) {
            return 'Revancha cumplida';
        }
        if ($finalsApproved >= 3) {
            return 'Máquina de rendir finales';
        }
        if ($recoveries >= 3) {
            return 'Especialista en remontadas';
        }
        if ($count >= 7) {
            return 'Modo maratón';
        }
        $avg = self::yearAverage($enrollments, $year);
        if ($avg !== null && round($avg, 1) >= 8) {
            return 'Cuadro de honor';
        }
        return 'Constancia pura';
    }

    private static function yearAverage(array $enrollments, int $year): ?float
    {
        $grades = [];
        foreach ($enrollments as $e) {
            if (self::approvalYear($e) !== $year) {
                continue;
            }
            $g = self::subjectGrade($e);
            if ($g !== null) {
                $grades[] = $g;
            }
        }
        return $grades ? array_sum($grades) / count($grades) : null;
    }

    private static function approvalYear(array $e): ?int
    {
        $status = $e['status'] ?? null;
        $enrollmentYear = isset($e['enrollmentYear']) ? (int) $e['enrollmentYear'] : null;
        if ($status === 'Promocionada') {
            return $enrollmentYear ?: null;
        }
        if ($status === 'Aprobada') {
            $f = self::approvingFinal($e);
            return ($f ? self::yearOf($f['examDate'] ?? null) : null) ?? ($enrollmentYear ?: null);
        }
        return null;
    }

    private static function subjectGrade(array $e): ?int
    {
        $status = $e['status'] ?? null;
        if ($status === 'Aprobada') {
            $f = self::approvingFinal($e);
            return $f ? (int) $f['grade'] : null;
        }
        if ($status === 'Promocionada') {
            $n = (int) ($e['schemeConfig']['partials'] ?? 2);
            $sum = 0;
            $count = 0;
            for ($p = 1; $p <= $n; $p++) {
                $attempts = $e['partials'][$p] ?? [];
                for ($a = 3; $a >= 1; $a--) {
                    if (isset($attempts[$a]) && $attempts[$a] !== null) {
                        $sum += (int) $attempts[$a];
                        $count++;
                        break;
                    }
                }
            }
            // Math.round de JS: .5 redondea hacia arriba.
            return $count ? (int) floor($sum / $count + 0.5) : null;
        }
        return null;
    }

    private static function approvingFinal(array $e): ?array
    {
        $min = self::approveMin($e);
        $finals = $e['finals'] ?? [];
        usort($finals, static fn(array $a, array $b) => ($a['attemptNumber'] ?? 0) <=> ($b['attemptNumber'] ?? 0));
        foreach ($finals as $f) {
            if (isset($f['grade']) && $f['grade'] !== null && (int) $f['grade'] >= $min) {
                return $f;
            }
        }
        return null;
    }

    private static function approveMin(array $e): int
    {
        $n = $e['schemeConfig']['approve']['min_note'] ?? null;
        return is_numeric($n) ? (int) $n : 6;
    }

    private static function yearOf(?string $date): ?int
    {
        return ($date !== null && preg_match('/^(\d{4})-/', $date, $m)) ? (int) $m[1] : null;
    }
}
