<?php

declare(strict_types=1);

namespace App\Guarani;

use App\Repositories\GuaraniExamDateRepository;
use PDO;
use Throwable;

// Una corrida del scraper de mesas de Guaraní: trae las de cada carrera de
// ExamDateScraper::CAREERS y reemplaza las guardadas. La usan bin/fetch-exam-dates.php
// (scheduler de los lunes o a mano) y el botón del panel de superadmin.
//
// Cada corrida queda en guarani_fetch_runs, también las que fallan. Un lock de MySQL
// evita dos corridas a la vez (por ejemplo el botón justo cuando arranca el scheduler).
// Si Guaraní no responde o la página cambió de forma, no se toca lo guardado.
final class ExamDateFetcher
{
    private const LOCK = 'utn_tracker_guarani_fetch';

    /** @var callable(string): void */
    private $log;

    public function __construct(private PDO $pdo, ?callable $log = null)
    {
        $this->log = $log ?? static function (string $msg): void {
        };
    }

    /**
     * @param 'scheduler'|'admin'|'cli' $triggeredBy
     * @return array{ok: bool, busy?: bool, saved: int, message: string, careers: array<string, array{subjects: int, rows: int}>}
     */
    public function run(string $triggeredBy, ?int $adminUserId = null): array
    {
        if ((int) $this->pdo->query("SELECT GET_LOCK('" . self::LOCK . "', 0)")->fetchColumn() !== 1) {
            return ['ok' => false, 'busy' => true, 'saved' => 0, 'message' => 'Ya hay una corrida en curso.', 'careers' => []];
        }

        $runId = $this->startRun($triggeredBy, $adminUserId);
        $careers = [];
        try {
            $all = [];
            foreach (ExamDateScraper::CAREERS as $career => $ids) {
                try {
                    $rows = ExamDateScraper::parse(ExamDateScraper::fetch($ids['carrera'], $ids['plan']));
                } catch (Throwable $e) {
                    return $this->finish($runId, false, 0, "{$career}: {$e->getMessage()}", $careers);
                }
                $careers[$career] = [
                    'subjects' => count(array_unique(array_column($rows, 'subjectId'))),
                    'rows' => count($rows),
                ];
                ($this->log)("{$career}: {$careers[$career]['subjects']} materias, {$careers[$career]['rows']} mesas");
                array_push($all, ...$rows);
            }

            $repo = new GuaraniExamDateRepository($this->pdo);
            $known = array_flip($repo->knownSubjectIds(array_column($all, 'subjectId')));
            $rows = array_values(array_filter($all, static fn (array $r): bool => isset($known[$r['subjectId']])));
            $saved = $repo->replaceAll($rows);
            $ignored = count($all) - count($rows);
            return $this->finish(
                $runId,
                true,
                $saved,
                "Guardadas {$saved} mesas de " . count($known) . " materias del catálogo ({$ignored} de materias que no están en la app, ignoradas).",
                $careers,
            );
        } catch (Throwable $e) {
            return $this->finish($runId, false, 0, $e->getMessage(), $careers);
        } finally {
            $this->pdo->query("SELECT RELEASE_LOCK('" . self::LOCK . "')");
        }
    }

    private function startRun(string $triggeredBy, ?int $adminUserId): ?int
    {
        try {
            $this->pdo->prepare(
                'INSERT INTO guarani_fetch_runs (triggered_by, admin_user_id, started_at) VALUES (:by, :admin, NOW())'
            )->execute(['by' => $triggeredBy, 'admin' => $adminUserId]);
            return (int) $this->pdo->lastInsertId();
        } catch (\PDOException) {
            return null; // base sin la migración 0017: la corrida sigue igual
        }
    }

    private function finish(?int $runId, bool $ok, int $saved, string $message, array $careers): array
    {
        ($this->log)($ok ? $message : "ERROR {$message}");
        if ($runId !== null) {
            $this->pdo->prepare(
                'UPDATE guarani_fetch_runs SET finished_at = NOW(), ok = :ok, saved_count = :saved, message = :msg WHERE id = :id'
            )->execute(['ok' => $ok ? 1 : 0, 'saved' => $saved, 'msg' => mb_substr($message, 0, 500), 'id' => $runId]);
        }
        return ['ok' => $ok, 'saved' => $saved, 'message' => $message, 'careers' => $careers];
    }
}
