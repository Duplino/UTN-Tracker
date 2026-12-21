<?php

declare(strict_types=1);

namespace App\Wrapped;

use App\Domain\StatusCalculator;
use App\Repositories\EvaluationSchemeRepository;
use PDO;

/**
 * Cuántos usuarios caen en cada perfil del wrapped (admin). Lee todas las
 * inscripciones de una vez (no por usuario) y calcula el estado igual que
 * EnrollmentRepository. Solo usuarios con cuenta: los invitados guardan todo en
 * su navegador.
 */
final class WrappedProfileReport
{
    public function __construct(private PDO $pdo)
    {
    }

    /** @param float[] $shares umbrales de "Promoción serial" a comparar */
    public function build(int $year, array $shares): array
    {
        $schemes = [];
        foreach ((new EvaluationSchemeRepository($this->pdo))->all() as $scheme) {
            $schemes[(int) $scheme['id']] = $scheme['config'] ?? [];
        }

        $partials = [];
        foreach ($this->pdo->query('SELECT enrollment_id, partial_number, attempt_number, grade FROM enrollment_partials') as $r) {
            $partials[(int) $r['enrollment_id']][(int) $r['partial_number']][(int) $r['attempt_number']] =
                $r['grade'] !== null ? (int) $r['grade'] : null;
        }
        $finals = [];
        foreach ($this->pdo->query('SELECT enrollment_id, attempt_number, grade, exam_date FROM enrollment_finals ORDER BY attempt_number') as $r) {
            $finals[(int) $r['enrollment_id']][] = [
                'attemptNumber' => (int) $r['attempt_number'],
                'grade' => $r['grade'] !== null ? (int) $r['grade'] : null,
                'examDate' => $r['exam_date'],
            ];
        }
        $checklist = [];
        foreach ($this->pdo->query('SELECT enrollment_id, item_type, item_number, completed FROM enrollment_checklist') as $r) {
            $checklist[(int) $r['enrollment_id']][$r['item_type']][(int) $r['item_number']] = (bool) $r['completed'];
        }
        $retakes = [];
        foreach ($this->pdo->query('SELECT user_id, subject_id, recursed_count FROM subject_retakes') as $r) {
            $retakes[(int) $r['user_id']][(int) $r['subject_id']] = (int) $r['recursed_count'];
        }

        $byUser = [];
        $rows = $this->pdo->query('SELECT id, user_id, subject_id, evaluation_scheme_id, enrollment_year, status_override FROM enrollments');
        foreach ($rows as $r) {
            $id = (int) $r['id'];
            $userId = (int) $r['user_id'];
            $config = $schemes[(int) $r['evaluation_scheme_id']] ?? [];
            $byUser[$userId][] = [
                'enrollmentYear' => (int) $r['enrollment_year'],
                'status' => StatusCalculator::compute(
                    $config,
                    $partials[$id] ?? [],
                    $finals[$id] ?? [],
                    $checklist[$id] ?? [],
                    $r['status_override'] ?: null
                ),
                'schemeConfig' => $config,
                'partials' => $partials[$id] ?? [],
                'finals' => $finals[$id] ?? [],
                'recursedCount' => $retakes[$userId][(int) $r['subject_id']] ?? 0,
            ];
        }

        $counts = [];
        foreach ($shares as $i => $share) {
            $counts[$i] = array_fill_keys(WrappedProfile::TITLES, 0);
        }
        $withData = 0;
        foreach ($byUser as $enrollments) {
            $any = false;
            foreach ($shares as $i => $share) {
                $title = WrappedProfile::compute($enrollments, $year, (float) $share);
                if ($title !== null) {
                    $counts[$i][$title]++;
                    $any = true;
                }
            }
            if ($any) {
                $withData++;
            }
        }

        $profiles = [];
        foreach (WrappedProfile::TITLES as $title) {
            $profiles[] = ['title' => $title, 'counts' => array_map(static fn(array $c) => $c[$title], array_values($counts))];
        }

        return [
            'year' => $year,
            'users' => (int) $this->pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
            'withEnrollments' => count($byUser),
            'withData' => $withData,
            'shares' => array_values($shares),
            'profiles' => $profiles,
        ];
    }
}
