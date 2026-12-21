<?php

declare(strict_types=1);

// Manda los envíos a todos que se armaron en el panel de admin (email_campaigns),
// cuando les llega la hora. Es el proceso del servicio `mailer` de docker-compose.yml:
// queda vivo, se fija cada 30 segundos si hay algo para mandar, y lo reinicia Docker
// si se cae. Si se corta a la mitad de un envío, al volver retoma donde quedó sin
// repetirle el mail a nadie (ver email_deliveries).
//
//   php bin/mail-worker.php           queda corriendo
//   php bin/mail-worker.php --once    manda lo que esté pendiente y termina
//
// Logs: docker compose logs mailer

require __DIR__ . '/../vendor/autoload.php';

use App\Config\Database;
use App\Config\Env;
use App\Mail\CampaignSender;
use App\Mail\Mailer;
use App\Mail\MailVariables;
use App\Repositories\EmailRepository;

const POLL_SECONDS = 30;

Env::load(__DIR__ . '/../.env');
$tz = new DateTimeZone('America/Argentina/Buenos_Aires');
$log = static fn (string $msg) => fwrite(STDOUT, '[' . (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s') . "] mailer: {$msg}\n");
$once = in_array('--once', $argv, true);

$mailer = Mailer::fromEnv();
$log($mailer->isEnabled()
    ? "arranca (SMTP " . Env::get('MAIL_HOST', '?') . ', desde ' . $mailer->fromAddress() . ')'
    : 'arranca con MAIL_ENABLED apagado: los envíos se dan por mandados sin salir');

while (true) {
    try {
        $pdo = Database::connection();
        $repo = new EmailRepository($pdo);
        $sender = new CampaignSender($repo, $mailer, new MailVariables($pdo));
        while (($campaign = $repo->claimDue()) !== null) {
            $sender->runBroadcast($campaign, $log);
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
