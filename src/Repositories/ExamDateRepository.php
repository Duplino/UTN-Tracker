<?php

declare(strict_types=1);

namespace App\Repositories;

use PDO;

// Fechas de parciales de la agenda por (usuario, materia). Ver
// database/migrations/0009_exam_dates.sql para el significado de cada columna.
// Las fechas de final no van acá: son las mesas de la inscripción
// (enrollment_finals.exam_date), las mismas que se cargan en el modal de la
// materia (ver 0016_final_dates_in_enrollments.sql). Las filas 'final' que quedan
// son de materias sin inscripción y no se muestran.
final class ExamDateRepository
{
    public const MAX_PARTIALS = 10;
    public const MAX_ATTEMPTS = 3;

    public function __construct(private PDO $pdo)
    {
    }

    public function allForUser(int $userId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ed.id, s.code AS subject_code, ed.kind, ed.partial_number, ed.attempt_number, ed.exam_date
             FROM exam_dates ed
             JOIN subjects s ON s.id = ed.subject_id
             WHERE ed.user_id = :uid AND ed.kind = \'parcial\'
             ORDER BY ed.exam_date, ed.id'
        );
        $stmt->execute(['uid' => $userId]);
        return array_map([$this, 'hydrate'], $stmt->fetchAll());
    }

    public function find(int $userId, int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT ed.id, s.code AS subject_code, ed.kind, ed.partial_number, ed.attempt_number, ed.exam_date
             FROM exam_dates ed
             JOIN subjects s ON s.id = ed.subject_id
             WHERE ed.user_id = :uid AND ed.id = :id AND ed.kind = \'parcial\''
        );
        $stmt->execute(['uid' => $userId, 'id' => $id]);
        $row = $stmt->fetch();
        return $row ? $this->hydrate($row) : null;
    }

    // Un parcial tiene una sola fecha por instancia: si ya existe se pisa la fecha.
    public function save(int $userId, int $subjectId, int $partialNumber, int $attemptNumber, string $date): int
    {
        $this->pdo->prepare(
            "INSERT INTO exam_dates (user_id, subject_id, kind, partial_number, attempt_number, exam_date)
             VALUES (:uid, :sid, 'parcial', :p, :a, :date)
             ON DUPLICATE KEY UPDATE exam_date = VALUES(exam_date), id = LAST_INSERT_ID(id)"
        )->execute(['uid' => $userId, 'sid' => $subjectId, 'p' => $partialNumber, 'a' => $attemptNumber, 'date' => $date]);
        return (int) $this->pdo->lastInsertId();
    }

    public function delete(int $userId, int $id): bool
    {
        $stmt = $this->pdo->prepare("DELETE FROM exam_dates WHERE user_id = :uid AND id = :id AND kind = 'parcial'");
        $stmt->execute(['uid' => $userId, 'id' => $id]);
        return $stmt->rowCount() > 0;
    }

    private function hydrate(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'subjectCode' => $row['subject_code'],
            'kind' => $row['kind'],
            'partialNumber' => $row['partial_number'] !== null ? (int) $row['partial_number'] : null,
            'attemptNumber' => $row['attempt_number'] !== null ? (int) $row['attempt_number'] : null,
            'date' => $row['exam_date'],
        ];
    }
}
