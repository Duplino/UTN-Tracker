<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Domain\StatusCalculator;
use PDO;

final class EnrollmentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    // Las inscripciones están linkeadas a la MATERIA (global, compartida entre
    // carreras), no a una carrera puntual — por eso el lookup es (user_id, subjectCode).
    public function find(int $userId, string $subjectCode): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.*, s.code AS subject_code FROM enrollments e
             JOIN subjects s ON s.id = e.subject_id
             WHERE e.user_id = :uid AND s.code = :subject'
        );
        $stmt->execute(['uid' => $userId, 'subject' => $subjectCode]);
        $row = $stmt->fetch();
        return $row ?: null;
    }

    public function subjectIdByCode(string $subjectCode): ?int
    {
        $stmt = $this->pdo->prepare('SELECT id FROM subjects WHERE code = :code');
        $stmt->execute(['code' => $subjectCode]);
        $row = $stmt->fetch();
        return $row ? (int) $row['id'] : null;
    }

    public function create(int $userId, string $subjectCode, int $schemeId): ?int
    {
        $subjectId = $this->subjectIdByCode($subjectCode);
        if ($subjectId === null) {
            return null;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO enrollments (user_id, subject_id, evaluation_scheme_id, enrollment_year)
             VALUES (:uid, :subject, :scheme, :year)'
        );
        $stmt->execute([
            'uid' => $userId,
            'subject' => $subjectId,
            'scheme' => $schemeId,
            'year' => (int) date('Y'),
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    // Cambiar el esquema conserva las notas: solo se descartan las de parciales, TP o
    // laboratorios que el esquema nuevo ya no tiene (ej. de 3 a 2 parciales se borra
    // el tercero). Los finales no dependen del esquema y quedan siempre.
    public function updateSchemeAndYear(int $enrollmentId, ?array $scheme, ?int $year): void
    {
        if ($scheme !== null) {
            $config = $scheme['config'] ?? [];
            $this->pdo->prepare('DELETE FROM enrollment_partials WHERE enrollment_id = :id AND partial_number > :n')
                ->execute(['id' => $enrollmentId, 'n' => (int) ($config['partials'] ?? 2)]);
            foreach (['tp' => 'tp', 'lab' => 'labs'] as $type => $countKey) {
                $this->pdo->prepare('DELETE FROM enrollment_checklist WHERE enrollment_id = :id AND item_type = :type AND item_number > :n')
                    ->execute(['id' => $enrollmentId, 'type' => $type, 'n' => (int) ($config[$countKey] ?? 0)]);
            }
            $this->pdo->prepare('UPDATE enrollments SET evaluation_scheme_id = :scheme WHERE id = :id')
                ->execute(['scheme' => (int) $scheme['id'], 'id' => $enrollmentId]);
        }
        if ($year !== null) {
            $this->pdo->prepare('UPDATE enrollments SET enrollment_year = :year WHERE id = :id')
                ->execute(['year' => $year, 'id' => $enrollmentId]);
        }
    }

    public function setOverride(int $enrollmentId, ?string $status): void
    {
        $this->pdo->prepare('UPDATE enrollments SET status_override = :status WHERE id = :id')
            ->execute(['status' => $status, 'id' => $enrollmentId]);
    }

    // Baja completa (no "recursar"): borra la inscripción entera, no solo las notas.
    // enrollment_partials/finals/checklist tienen ON DELETE CASCADE sobre enrollment_id
    // (ver database/migrations/0001_initial_schema.sql), así que se limpian solas.
    public function delete(int $enrollmentId): void
    {
        $this->pdo->prepare('DELETE FROM enrollments WHERE id = :id')->execute(['id' => $enrollmentId]);
    }

    private function clearResults(int $enrollmentId): void
    {
        $this->pdo->prepare('DELETE FROM enrollment_partials WHERE enrollment_id = :id')->execute(['id' => $enrollmentId]);
        $this->pdo->prepare('DELETE FROM enrollment_finals WHERE enrollment_id = :id')->execute(['id' => $enrollmentId]);
        $this->pdo->prepare('DELETE FROM enrollment_checklist WHERE enrollment_id = :id')->execute(['id' => $enrollmentId]);
    }

    // $clockHoursDone: horas reloj hechas de la PPS. false = no tocarlas (el resto de
    // las materias no las manda); null = borrarlas.
    public function saveResults(int $enrollmentId, array $partials, array $finals, array $checklist, bool $clearOverride, int|null|false $clockHoursDone = false): void
    {
        if ($clockHoursDone !== false) {
            $this->pdo->prepare('UPDATE enrollments SET clock_hours_done = :hours WHERE id = :id')
                ->execute(['hours' => $clockHoursDone, 'id' => $enrollmentId]);
        }

        foreach ($partials as $partialNumber => $attempts) {
            foreach ($attempts as $attemptNumber => $grade) {
                $this->upsertPartial($enrollmentId, (int) $partialNumber, (int) $attemptNumber, $this->toGrade($grade));
            }
        }

        foreach ($finals as $attemptNumber => $final) {
            $this->upsertFinal(
                $enrollmentId,
                (int) $attemptNumber,
                $this->toGrade($final['grade'] ?? null),
                $final['examDate'] ?? null
            );
        }

        foreach ($checklist as $itemType => $items) {
            foreach ($items as $itemNumber => $completed) {
                $this->upsertChecklist($enrollmentId, (string) $itemType, (int) $itemNumber, (bool) $completed);
            }
        }

        if ($clearOverride) {
            $this->pdo->prepare('UPDATE enrollments SET status_override = NULL WHERE id = :id')
                ->execute(['id' => $enrollmentId]);
        }
    }

    public const MAX_FINALS = 4;

    // Agrega una mesa de final sin nota en esa fecha a la inscripción del usuario en
    // la materia (la usa el import de la agenda del invitado; la agenda del frontend
    // manda los finales por PUT /results). No hace nada si no hay inscripción, si ya
    // hay un final en esa fecha o si están las 4 mesas ocupadas. Devuelve si agregó.
    public function addFinalDate(int $userId, int $subjectId, string $date): bool
    {
        $stmt = $this->pdo->prepare('SELECT id FROM enrollments WHERE user_id = :uid AND subject_id = :sid');
        $stmt->execute(['uid' => $userId, 'sid' => $subjectId]);
        $enrollmentId = $stmt->fetchColumn();
        if ($enrollmentId === false) {
            return false;
        }
        $stmt = $this->pdo->prepare('SELECT attempt_number, exam_date FROM enrollment_finals WHERE enrollment_id = :eid');
        $stmt->execute(['eid' => $enrollmentId]);
        $used = [];
        foreach ($stmt->fetchAll() as $row) {
            if ($row['exam_date'] === $date) {
                return false;
            }
            $used[(int) $row['attempt_number']] = true;
        }
        for ($attempt = 1; $attempt <= self::MAX_FINALS; $attempt++) {
            if (!isset($used[$attempt])) {
                $this->upsertFinal((int) $enrollmentId, $attempt, null, $date);
                return true;
            }
        }
        return false;
    }

    public static function toClockHours(mixed $value): ?int
    {
        if ($value === null || $value === '' || !is_numeric($value)) {
            return null;
        }
        return max(0, min(65535, (int) $value));
    }

    private function toGrade(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        return (int) $value;
    }

    private function upsertPartial(int $enrollmentId, int $partialNumber, int $attemptNumber, ?int $grade): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO enrollment_partials (enrollment_id, partial_number, attempt_number, grade)
             VALUES (:eid, :pn, :an, :grade)
             ON DUPLICATE KEY UPDATE grade = VALUES(grade)'
        );
        $stmt->execute(['eid' => $enrollmentId, 'pn' => $partialNumber, 'an' => $attemptNumber, 'grade' => $grade]);
    }

    private function upsertFinal(int $enrollmentId, int $attemptNumber, ?int $grade, ?string $examDate): void
    {
        // Sin nota ni fecha: el intento se borró en el modal, no queda una fila vacía.
        if ($grade === null && ($examDate === null || $examDate === '')) {
            $this->pdo->prepare('DELETE FROM enrollment_finals WHERE enrollment_id = :eid AND attempt_number = :an')
                ->execute(['eid' => $enrollmentId, 'an' => $attemptNumber]);
            return;
        }
        $stmt = $this->pdo->prepare(
            'INSERT INTO enrollment_finals (enrollment_id, attempt_number, grade, exam_date)
             VALUES (:eid, :an, :grade, :date)
             ON DUPLICATE KEY UPDATE grade = VALUES(grade), exam_date = VALUES(exam_date)'
        );
        $stmt->execute(['eid' => $enrollmentId, 'an' => $attemptNumber, 'grade' => $grade, 'date' => $examDate]);
    }

    private function upsertChecklist(int $enrollmentId, string $itemType, int $itemNumber, bool $completed): void
    {
        $stmt = $this->pdo->prepare(
            'INSERT INTO enrollment_checklist (enrollment_id, item_type, item_number, completed, completed_at)
             VALUES (:eid, :type, :num, :completed, :completed_at)
             ON DUPLICATE KEY UPDATE completed = VALUES(completed), completed_at = VALUES(completed_at)'
        );
        $stmt->execute([
            'eid' => $enrollmentId,
            'type' => $itemType,
            'num' => $itemNumber,
            'completed' => $completed ? 1 : 0,
            'completed_at' => $completed ? date('Y-m-d H:i:s') : null,
        ]);
    }

    public function allForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT e.*, s.code AS subject_code FROM enrollments e
             JOIN subjects s ON s.id = e.subject_id
             WHERE e.user_id = :uid'
        );
        $stmt->execute(['uid' => $userId]);
        return $this->hydrateMany($userId, $stmt->fetchAll());
    }

    public function findHydrated(int $userId, string $subjectCode): ?array
    {
        $row = $this->find($userId, $subjectCode);
        if (!$row) {
            return null;
        }
        return $this->hydrateMany($userId, [$row])[0];
    }

    // Hidrata N inscripciones con una cantidad fija de queries (esquemas, parciales,
    // finales, checklist y recursadas, cada uno en un solo SELECT ... IN), en vez de
    // 5 queries por inscripción. Importa poco con la base en la misma máquina, pero
    // mucho en cuanto haya latencia entre la app y MySQL.
    private function hydrateMany(int $userId, array $rows): array
    {
        if ($rows === []) {
            return [];
        }

        $ids = array_map(static fn(array $row) => (int) $row['id'], $rows);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $schemesById = [];
        foreach ((new EvaluationSchemeRepository($this->pdo))->all() as $scheme) {
            $schemesById[$scheme['id']] = $scheme;
        }
        $retakes = (new SubjectRetakeRepository($this->pdo))->allForUser($userId);

        $partialsByEnrollment = [];
        $stmt = $this->pdo->prepare(
            "SELECT enrollment_id, partial_number, attempt_number, grade FROM enrollment_partials
             WHERE enrollment_id IN ($placeholders)"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $partialsByEnrollment[(int) $row['enrollment_id']][(int) $row['partial_number']][(int) $row['attempt_number']] =
                $row['grade'] !== null ? (int) $row['grade'] : null;
        }

        $finalsByEnrollment = [];
        $stmt = $this->pdo->prepare(
            "SELECT enrollment_id, attempt_number, grade, exam_date FROM enrollment_finals
             WHERE enrollment_id IN ($placeholders) ORDER BY attempt_number"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $finalsByEnrollment[(int) $row['enrollment_id']][(int) $row['attempt_number']] = [
                'attemptNumber' => (int) $row['attempt_number'],
                'grade' => $row['grade'] !== null ? (int) $row['grade'] : null,
                'examDate' => $row['exam_date'],
            ];
        }

        $checklistByEnrollment = [];
        $stmt = $this->pdo->prepare(
            "SELECT enrollment_id, item_type, item_number, completed FROM enrollment_checklist
             WHERE enrollment_id IN ($placeholders)"
        );
        $stmt->execute($ids);
        foreach ($stmt->fetchAll() as $row) {
            $checklistByEnrollment[(int) $row['enrollment_id']][$row['item_type']][(int) $row['item_number']] = (bool) $row['completed'];
        }

        $out = [];
        foreach ($rows as $row) {
            $enrollmentId = (int) $row['id'];
            $scheme = $schemesById[(int) $row['evaluation_scheme_id']] ?? null;
            $partials = $partialsByEnrollment[$enrollmentId] ?? [];
            $finals = $finalsByEnrollment[$enrollmentId] ?? [];
            $checklist = $checklistByEnrollment[$enrollmentId] ?? [];

            $status = StatusCalculator::compute(
                $scheme['config'] ?? [],
                $partials,
                $finals,
                $checklist,
                $row['status_override'] ?: null
            );

            $out[] = [
                'subjectCode' => $row['subject_code'],
                'schemeCode' => $scheme['code'] ?? null,
                'schemeConfig' => $scheme['config'] ?? null,
                'enrollmentYear' => (int) $row['enrollment_year'],
                // Fuente de verdad: subject_retakes, no enrollments.recursed_count (ver
                // comentario en database/migrations/0001_initial_schema.sql) — sobrevive a recursar/dar de baja.
                'recursedCount' => $retakes[$row['subject_code']] ?? 0,
                'statusOverride' => $row['status_override'],
                'status' => $status,
                'clockHoursDone' => isset($row['clock_hours_done']) ? (int) $row['clock_hours_done'] : null,
                'partials' => $partials,
                'finals' => array_values($finals),
                'checklist' => $checklist,
                'updatedAt' => $row['updated_at'],
            ];
        }
        return $out;
    }

    public function importFromSnapshot(int $userId, array $entry): void
    {
        $subjectCode = (string) $entry['subjectCode'];
        $schemeCode = (string) ($entry['schemeCode'] ?? '2-partials');

        $schemes = new EvaluationSchemeRepository($this->pdo);
        $scheme = $schemes->resolve($schemeCode) ?? $schemes->findByCode('2-partials');

        $subjectId = $this->subjectIdByCode($subjectCode);
        if ($subjectId === null) {
            return;
        }

        $existing = $this->find($userId, $subjectCode);
        if ($existing) {
            $enrollmentId = (int) $existing['id'];
            $this->clearResults($enrollmentId);
            $this->pdo->prepare(
                'UPDATE enrollments
                 SET evaluation_scheme_id = :scheme, enrollment_year = :year, status_override = :override
                 WHERE id = :id'
            )->execute([
                'scheme' => $scheme['id'],
                'year' => (int) ($entry['enrollmentYear'] ?? date('Y')),
                'override' => $entry['statusOverride'] ?? null,
                'id' => $enrollmentId,
            ]);
        } else {
            $stmt = $this->pdo->prepare(
                'INSERT INTO enrollments (user_id, subject_id, evaluation_scheme_id, enrollment_year, status_override)
                 VALUES (:uid, :subject, :scheme, :year, :override)'
            );
            $stmt->execute([
                'uid' => $userId,
                'subject' => $subjectId,
                'scheme' => $scheme['id'],
                'year' => (int) ($entry['enrollmentYear'] ?? date('Y')),
                'override' => $entry['statusOverride'] ?? null,
            ]);
            $enrollmentId = (int) $this->pdo->lastInsertId();
        }

        // recursedCount ya no vive en `enrollments` (ver subject_retakes): al importar
        // desde el snapshot de invitado, nunca bajar el conteo remoto que ya hubiera.
        $localRecursedCount = (int) ($entry['recursedCount'] ?? 0);
        if ($localRecursedCount > 0) {
            $retakes = new SubjectRetakeRepository($this->pdo);
            $current = $retakes->getCount($userId, $subjectId);
            if ($localRecursedCount > $current) {
                $retakes->setCount($userId, $subjectId, $localRecursedCount);
            }
        }

        $this->saveResults(
            $enrollmentId,
            $entry['partials'] ?? [],
            $this->indexFinalsByAttempt($entry['finals'] ?? []),
            $entry['checklist'] ?? [],
            false,
            self::toClockHours($entry['clockHoursDone'] ?? null)
        );
    }

    private function indexFinalsByAttempt(array $finals): array
    {
        $indexed = [];
        foreach ($finals as $final) {
            $indexed[(int) ($final['attemptNumber'] ?? 0)] = $final;
        }
        return $indexed;
    }
}
