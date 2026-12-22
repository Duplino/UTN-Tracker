<?php

declare(strict_types=1);

// Manda los envíos a todos (mail o push) que se armaron en el panel de admin (email_campaigns),
// cuando les llega la hora. Además, una vez por día a partir de las 9 (hora de Buenos
// Aires), los recordatorios de parciales y finales por mail y push, y los lunes el
// resumen de la semana; y cada hora de día, los avisos de mesas de final nuevas (ver
// src/Notifications/ReminderRunner.php). Es el proceso del servicio `mailer` de docker-compose.yml:
// queda vivo, se fija cada 30 segundos si hay algo para mandar, y lo reinicia Docker
// si se cae. Si se corta a la mitad de un envío, al volver retoma donde quedó sin
// repetirle el mail a nadie (ver email_deliveries).
//
//   php bin/mail-worker.php           queda corriendo
//   php bin/mail-worker.php --once    manda lo que esté pendiente y termina
//   php bin/mail-worker.php --reminders-now   manda los recordatorios de hoy ya, aunque
//                                    no sean las 9, y termina (no repite lo ya mandado)
//
// Logs: docker compose logs mailer

require __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;
use App\Config\Env;
use App\Mail\CampaignSender;
use App\Mail\Mailer;
use App\Mail\MailVariables;
use App\Notifications\PushSender;
use App\Notifications\ReminderRunner;
use App\Repositories\EmailRepository;
use App\Repositories\NotificationRepository;

const POLL_SECONDS = 30;
const REMINDERS_TIME = '09:00';
// Mesas de final nuevas: cada hora, solo de día (nada de push a la madrugada).
const EXAM_TABLES_EVERY = 3600;
const EXAM_TABLES_FROM = '09:00';
const EXAM_TABLES_UNTIL = '21:00';

Env::load(__DIR__ . '/../.env');
$tz = new DateTimeZone('America/Argentina/Buenos_Aires');
$log = static fn (string $msg) => fwrite(STDOUT, '[' . (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s') . "] mailer: {$msg}\n");
$once = in_array('--once', $argv, true);
$remindersNow = in_array('--reminders-now', $argv, true);
// Día de la última corrida de recordatorios en este proceso. Si el worker se reinicia,
// vuelve a correr y notification_log evita repetir lo que ya salió.
$remindersDoneFor = null;
$examTablesCheckedAt = 0;

$mailer = Mailer::fromEnv();
$log($mailer->isEnabled()
    ? "arranca (SMTP " . Env::get('MAIL_HOST', '?') . ', desde ' . $mailer->fromAddress() . ')'
    : 'arranca con MAIL_ENABLED apagado: los envíos se dan por mandados sin salir');

while (true) {
    try {
        $pdo = Database::connection();
        $repo = new EmailRepository($pdo);
        $notifications = new NotificationRepository($pdo);
        $sender = new CampaignSender($repo, $mailer, new MailVariables($pdo), PushSender::fromEnv($notifications));
        while (($campaign = $repo->claimDue()) !== null) {
            $sender->runBroadcast($campaign, $log);
        }

        $now = new DateTimeImmutable('now', $tz);
        $today = $now->format('Y-m-d');
        if ($remindersNow || ($remindersDoneFor !== $today && $now->format('H:i') >= REMINDERS_TIME)) {
            $runner = new ReminderRunner($pdo, $notifications, $mailer, PushSender::fromEnv($notifications));
            $stats = $runner->run($now->setTime(0, 0), $log);
            $log("recordatorios del {$today}: {$stats['users']} personas con fechas, {$stats['mails']} mails, {$stats['pushes']} push");
            $remindersDoneFor = $today;
        }

        $hm = $now->format('H:i');
        if ($remindersNow || (time() - $examTablesCheckedAt >= EXAM_TABLES_EVERY && $hm >= EXAM_TABLES_FROM && $hm < EXAM_TABLES_UNTIL)) {
            $runner = new ReminderRunner($pdo, $notifications, $mailer, PushSender::fromEnv($notifications));
            $stats = $runner->runExamTables($now, $log);
            if ($stats['mails'] + $stats['pushes'] > 0 || $remindersNow) {
                $log("mesas de final: {$stats['users']} personas con mesas, {$stats['mails']} mails, {$stats['pushes']} push");
            }
            $examTablesCheckedAt = time();
        }
        if ($remindersNow) {
            break;
        }
    } catch (Throwable $e) {
        // Base caída o todavía sin migrar: se reintenta en la próxima vuelta.
        $log('error: ' . $e->getMessage());
        Database::reset();
    }
    if ($once) {
        break;
    }
    sleep(POLL_SECONDS);
}
