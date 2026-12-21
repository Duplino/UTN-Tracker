<?php

declare(strict_types=1);

// Trae las mesas de final publicadas en el SIU Guaraní (autogestión > Fechas de
// examen) para cada carrera de App\Guarani\ExamDateScraper::CAREERS y las guarda en
// guarani_exam_dates, de donde la app las ofrece como sugerencia al cargar un final.
//
//   php bin/fetch-exam-dates.php             trae y reemplaza las mesas guardadas
//   php bin/fetch-exam-dates.php --dry-run   solo muestra lo que encontró, no guarda
//
// Lo corre solo el servicio `scheduler` (bin/exam-dates-scheduler.php) los lunes, y
// también se puede disparar desde el panel de superadmin. A mano, en el servidor:
//
//   docker compose exec -T app php bin/fetch-exam-dates.php
//
// La corrida en sí está en App\Guarani\ExamDateFetcher (queda registrada en
// guarani_fetch_runs). Si Guaraní no responde o la página cambió de forma, sale con 1
// sin tocar lo guardado.

require __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;
use App\Config\Env;
use App\Guarani\ExamDateFetcher;
use App\Guarani\ExamDateScraper;

Env::load(__DIR__ . '/../.env');

$dryRun = in_array('--dry-run', $argv, true);
// El scheduler pasa --scheduler, para distinguir sus corridas de las hechas a mano.
$triggeredBy = in_array('--scheduler', $argv, true) ? 'scheduler' : 'cli';
$log = static fn (string $msg) => fwrite(STDOUT, '[' . date('Y-m-d H:i:s') . "] {$msg}\n");

if ($dryRun) {
    foreach (ExamDateScraper::CAREERS as $career => $ids) {
        try {
            $rows = ExamDateScraper::parse(ExamDateScraper::fetch($ids['carrera'], $ids['plan']));
        } catch (\Throwable $e) {
            fwrite(STDERR, "{$career}: {$e->getMessage()}\n");
            exit(1);
        }
        $log("{$career}: " . count(array_unique(array_column($rows, 'subjectId'))) . ' materias, ' . count($rows) . ' mesas');
        foreach ($rows as $r) {
            fwrite(STDOUT, sprintf(
                "%06d  %s  %s  %-8s  %-12s  %s\n",
                $r['subjectId'], $r['date'], $r['startTime'] ?? '--:--', $r['inscriptionType'], $r['location'], $r['subjectName']
            ));
        }
    }
    exit(0);
}

$result = (new ExamDateFetcher(Database::connection(), $log))->run($triggeredBy);
if (!$result['ok']) {
    fwrite(STDERR, $result['message'] . "\n");
    exit(1);
}
