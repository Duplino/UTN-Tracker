<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Mail\EmailTemplate;
use App\Mail\Mailer;
use App\Mail\MailVariables;
use App\Mail\Unsubscribe;
use App\Repositories\EnrollmentRepository;
use App\Repositories\ExamDateRepository;
use App\Repositories\GuaraniExamDateRepository;
use App\Repositories\NotificationRepository;
use DateTimeImmutable;
use PDO;
use RuntimeException;
use Throwable;

// Manda los recordatorios del día y, los lunes, el resumen de la semana. Lo corre
// bin/mail-worker.php una vez por día después de las 9 (hora de Buenos Aires).
// runExamTables() avisa las mesas de final nuevas de Guaraní: el worker lo corre cada
// hora de día, así una mesa que entra con el scrape de los lunes se avisa enseguida.
//
// Es seguro correrlo más de una vez el mismo día: cada aviso queda en
// notification_log por persona, fecha y canal, y lo que ya salió no se repite.
final class ReminderRunner
{
    public function __construct(
        private PDO $pdo,
        private NotificationRepository $repo,
        private Mailer $mailer,
        private PushSender $push,
    ) {
    }

    /**
     * @param callable(string): void $log
     * @return array{users: int, mails: int, pushes: int}
     */
    public function run(DateTimeImmutable $today, callable $log): array
    {
        $isMonday = $today->format('N') === '1';
        $from = $isMonday ? $today->modify('-' . ReminderPlanner::PENDING_GRADE_DAYS . ' days') : $today->modify('+1 day');
        $to = $today->modify('+7 days');
        $userIds = $this->repo->usersWithDatesBetween($from->format('Y-m-d'), $to->format('Y-m-d'));

        $names = $this->repo->subjectNames();
        $stats = ['users' => count($userIds), 'mails' => 0, 'pushes' => 0];
        foreach ($userIds as $userId) {
            try {
                $this->runForUser($userId, $today, $isMonday, $names, $stats, $log);
            } catch (Throwable $e) {
                $log("recordatorios: falló el usuario {$userId}: " . $e->getMessage());
            }
        }
        $this->repo->pruneLog();
        return $stats;
    }

    /**
     * Mesas de final nuevas para materias regularizadas (ver ExamTablePlanner).
     *
     * @param DateTimeImmutable $now hora de Buenos Aires
     * @param callable(string): void $log
     * @return array{users: int, mails: int, pushes: int}
     */
    public function runExamTables(DateTimeImmutable $now, callable $log): array
    {
        $tables = (new GuaraniExamDateRepository($this->pdo))->upcoming($now->format('Y-m-d'));
        $userIds = $tables === [] ? [] : $this->repo->usersWithExamTablesAfter($now->format('Y-m-d'));
        $names = $userIds === [] ? [] : $this->repo->subjectNames();
        $stats = ['users' => 0, 'mails' => 0, 'pushes' => 0];
        foreach ($userIds as $userId) {
            try {
                $user = $this->repo->user($userId);
                if ($user === null) {
                    continue;
                }
                $mine = ExamTablePlanner::tables((new EnrollmentRepository($this->pdo))->allForUser($userId), $tables, $names, $now);
                if ($mine === []) {
                    continue;
                }
                $stats['users']++;
                $firstName = self::firstName($user);
                $this->deliver($user, Concepts::EXAM_TABLES, $this->repo->settings($userId), array_column($mine, 'ref'),
                    static function (array $refs) use ($mine, $now, $firstName) {
                        $pending = array_values(array_filter($mine, static fn (array $t) => in_array($t['ref'], $refs, true)));
                        return ExamTableMessages::build($pending, $now, $firstName);
                    }, $stats, $log);
            } catch (Throwable $e) {
                $log("mesas: falló el usuario {$userId}: " . $e->getMessage());
            }
        }
        return $stats;
    }

    private function runForUser(int $userId, DateTimeImmutable $today, bool $isMonday, array $names, array &$stats, callable $log): void
    {
        $user = $this->repo->user($userId);
        if ($user === null) {
            return;
        }
        $settings = $this->repo->settings($userId);
        $entries = ReminderPlanner::entries(
            (new ExamDateRepository($this->pdo))->allForUser($userId),
            (new EnrollmentRepository($this->pdo))->allForUser($userId),
            $names,
        );
        $firstName = self::firstName($user);

        $reminders = ReminderPlanner::reminders($entries, $today);
        if ($reminders !== []) {
            $this->deliver($user, Concepts::EXAM_REMINDERS, $settings, array_column($reminders, 'ref'),
                static function (array $refs) use ($reminders, $firstName) {
                    $pending = array_values(array_filter($reminders, static fn (array $r) => in_array($r['ref'], $refs, true)));
                    return ReminderMessages::reminders($pending, $firstName);
                }, $stats, $log);
        }

        if ($isMonday) {
            $digest = ReminderPlanner::digest($entries, $today);
            if ($digest !== null) {
                $this->deliver($user, Concepts::WEEKLY_DIGEST, $settings, ['digest:' . $today->format('Y-m-d')],
                    static fn () => ReminderMessages::digest($digest, $firstName), $stats, $log);
            }
        }
    }

    /**
     * Manda por cada canal prendido lo que todavía no salió por ese canal.
     *
     * @param list<string> $refs
     * @param callable(list<string>): array{subject: string, body: string, pushTitle: string, pushBody: string} $message
     */
    private function deliver(array $user, string $concept, array $settings, array $refs, callable $message, array &$stats, callable $log): void
    {
        $userId = (int) $user['id'];

        if ($settings[$concept]['mail'] && empty($user['suppressed'])) {
            $pending = array_values(array_diff($refs, $this->repo->alreadySent($userId, $concept, 'mail', $refs)));
            if ($pending !== []) {
                $m = $message($pending);
                $ok = $this->sendMail($user, $concept, $m);
                if ($ok) {
                    $stats['mails']++;
                } else {
                    $log("recordatorios: falló el mail a {$user['email']}");
                }
                $this->repo->logSent($userId, $concept, 'mail', $pending, $ok);
            }
        }

        if ($settings[$concept]['push'] && $this->push->isEnabled()) {
            $pending = array_values(array_diff($refs, $this->repo->alreadySent($userId, $concept, 'push', $refs)));
            if ($pending !== [] && $this->repo->pushDeviceCount($userId) > 0) {
                $m = $message($pending);
                $sent = $this->push->sendToUser($userId, [
                    'title' => $m['pushTitle'],
                    'body' => $m['pushBody'],
                    'url' => '/#agenda',
                    'tag' => $concept . ':' . $pending[0],
                ], $log);
                $stats['pushes'] += $sent;
                $this->repo->logSent($userId, $concept, 'push', $pending, $sent > 0);
            }
        }
    }

    private function sendMail(array $user, string $concept, array $m): bool
    {
        $userId = (int) $user['id'];
        $unsubscribeUrl = Unsubscribe::url($userId, null, null, $concept);
        $content = EmailTemplate::render(
            $m['subject'],
            $m['body'],
            'Abrir la agenda',
            rtrim(Unsubscribe::baseUrl(), '/') . '/#agenda',
            $unsubscribeUrl,
        );
        try {
            $this->mailer->send((string) $user['email'], $user['display_name'] ?? null, $m['subject'], $content, $unsubscribeUrl);
            return true;
        } catch (RuntimeException) {
            return false;
        }
    }

    private static function firstName(array $user): string
    {
        [$given] = MailVariables::splitName($user['display_name'] ?? null, $user['given_name'] ?? null, null);
        return (string) $given;
    }
}
