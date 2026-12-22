<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\NotificationController;
use App\Mail\Unsubscribe;
use App\Notifications\ReminderMessages;
use App\Notifications\ReminderPlanner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ReminderPlannerTest extends TestCase
{
    private const NAMES = ['AM2' => 'Análisis Matemático II', 'F2' => 'Física II', 'SSL' => 'Sintaxis y Semántica de los Lenguajes'];

    private static function enrollment(string $code, string $status = 'Faltan notas', array $partials = [], array $finals = []): array
    {
        return [
            'subjectCode' => $code,
            'status' => $status,
            'schemeConfig' => ['partials' => 2, 'regularization' => ['min_note' => 6]],
            'partials' => $partials,
            'finals' => $finals,
        ];
    }

    private static function partial(string $code, int $p, int $a, string $date): array
    {
        return ['subjectCode' => $code, 'partialNumber' => $p, 'attemptNumber' => $a, 'date' => $date];
    }

    private static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-04-13'); // martes
    }

    public function testRemindsSevenDaysAndOneDayBefore(): void
    {
        $entries = ReminderPlanner::entries(
            [self::partial('AM2', 1, 1, '2027-04-20'), self::partial('F2', 1, 1, '2027-04-14'), self::partial('SSL', 1, 1, '2027-04-16')],
            [self::enrollment('AM2'), self::enrollment('F2'), self::enrollment('SSL')],
            self::NAMES,
        );
        $reminders = ReminderPlanner::reminders($entries, self::today());

        $this->assertSame(['F2', 'AM2'], array_column($reminders, 'subjectCode'));
        $this->assertSame([1, 7], array_column($reminders, 'days'));
        $this->assertSame('parcial:AM2:1:1:2027-04-20:d7', $reminders[1]['ref']);
    }

    public function testFinalsComeFromTheEnrollment(): void
    {
        $entries = ReminderPlanner::entries([], [
            self::enrollment('F2', 'Regularizada', [], [['attemptNumber' => 2, 'grade' => null, 'examDate' => '2027-04-14']]),
        ], self::NAMES);
        $reminders = ReminderPlanner::reminders($entries, self::today());

        $this->assertCount(1, $reminders);
        $this->assertSame('final', $reminders[0]['kind']);
        $this->assertSame('final:F2:2:2027-04-14:d1', $reminders[0]['ref']);
    }

    public function testSkipsWhatNoLongerNeedsToBeTaken(): void
    {
        $entries = ReminderPlanner::entries(
            [
                self::partial('AM2', 1, 1, '2027-04-14'),  // ya tiene nota
                self::partial('F2', 1, 2, '2027-04-14'),   // recuperatorio de un parcial aprobado
                self::partial('SSL', 1, 1, '2027-04-14'),  // materia aprobada
            ],
            [
                self::enrollment('AM2', 'Faltan notas', [1 => [1 => 7]]),
                self::enrollment('F2', 'Faltan notas', [1 => [1 => 8]]),
                self::enrollment('SSL', 'Aprobada'),
            ],
            self::NAMES,
        );
        $this->assertSame([], ReminderPlanner::reminders($entries, self::today()));
    }

    public function testRemindsARecoveryWhenThePartialWasFailedOrHasNoGrade(): void
    {
        $entries = ReminderPlanner::entries(
            [self::partial('AM2', 1, 2, '2027-04-14'), self::partial('F2', 1, 2, '2027-04-14')],
            [self::enrollment('AM2', 'Faltan notas', [1 => [1 => 4]]), self::enrollment('F2')],
            self::NAMES,
        );
        $this->assertCount(2, ReminderPlanner::reminders($entries, self::today()));
    }

    public function testDigestListsTheWeekAndPendingGrades(): void
    {
        $monday = new DateTimeImmutable('2027-04-12');
        $entries = ReminderPlanner::entries(
            [
                self::partial('AM2', 1, 1, '2027-04-12'), // hoy
                self::partial('F2', 1, 1, '2027-04-18'),  // domingo
                self::partial('SSL', 1, 1, '2027-04-19'), // lunes siguiente: no entra
                self::partial('AM2', 2, 1, '2027-04-05'), // pasado sin nota
            ],
            [self::enrollment('AM2'), self::enrollment('F2'), self::enrollment('SSL')],
            self::NAMES,
        );
        $digest = ReminderPlanner::digest($entries, $monday);

        $this->assertNotNull($digest);
        $this->assertSame(['AM2', 'F2'], array_column($digest['upcoming'], 'subjectCode'));
        $this->assertSame(['AM2'], array_column($digest['pendingGrades'], 'subjectCode'));
        $this->assertNull(ReminderPlanner::digest([], $monday));
    }

    public function testMessages(): void
    {
        $one = ReminderMessages::reminders([[
            'kind' => 'parcial', 'subjectName' => 'Física II', 'partialNumber' => 1, 'attemptNumber' => 2,
            'date' => '2027-04-14', 'days' => 1,
        ]], 'Ana');
        $this->assertSame('Mañana: Parcial 1 (1er recuperatorio) de Física II', $one['subject']);
        $this->assertStringContainsString('Hola Ana,', $one['body']);
        $this->assertStringContainsString('miércoles 14/4', $one['body']);
        $this->assertSame('Miércoles 14/4. ¡Éxitos!', $one['pushBody']);

        $two = ReminderMessages::reminders([
            ['kind' => 'final', 'subjectName' => 'Física II', 'finalAttempt' => 1, 'date' => '2027-04-14', 'days' => 1],
            ['kind' => 'parcial', 'subjectName' => 'Análisis Matemático II', 'partialNumber' => 2, 'attemptNumber' => 1, 'date' => '2027-04-20', 'days' => 7],
        ]);
        $this->assertSame('Tenés 2 exámenes cerca', $two['subject']);
        $this->assertStringContainsString('- Mañana (miércoles 14/4): **Final** de Física II', $two['body']);
        $this->assertStringContainsString('- En una semana (martes 20/4): **Parcial 2** de Análisis Matemático II', $two['body']);

        $digest = ReminderMessages::digest(['upcoming' => [], 'pendingGrades' => [
            ['kind' => 'final', 'subjectName' => 'Física II', 'finalAttempt' => 1, 'date' => '2027-04-05'],
        ]]);
        $this->assertSame('Tu semana: notas para cargar', $digest['subject']);
        $this->assertSame('1 nota sin cargar.', $digest['pushBody']);
    }

    public function testUnsubscribeTokensAreScopedByConcept(): void
    {
        $news = Unsubscribe::token(7, 'secreto');
        $reminders = Unsubscribe::token(7, 'secreto', 'exam_reminders');

        $this->assertNotSame($news, $reminders);
        $this->assertTrue(Unsubscribe::verify(7, $reminders, 'secreto', 'exam_reminders'));
        $this->assertFalse(Unsubscribe::verify(7, $reminders, 'secreto'));
        $this->assertFalse(Unsubscribe::verify(7, $reminders, 'secreto', 'weekly_digest'));
        $this->assertSame(
            'https://example.test/api/mail/unsubscribe?u=7&t=' . $reminders . '&c=exam_reminders',
            Unsubscribe::url(7, 'https://example.test/', 'secreto', 'exam_reminders'),
        );
    }

    public function testOnlyBrowserPushServicesAreAccepted(): void
    {
        $this->assertTrue(NotificationController::isPushEndpoint('https://fcm.googleapis.com/fcm/send/abc:def'));
        $this->assertTrue(NotificationController::isPushEndpoint('https://updates.push.services.mozilla.com/wpush/v2/gAAA'));
        $this->assertTrue(NotificationController::isPushEndpoint('https://web.push.apple.com/QGx'));
        $this->assertTrue(NotificationController::isPushEndpoint('https://wns2-par02p.notify.windows.com/w/?token=x'));

        $this->assertFalse(NotificationController::isPushEndpoint('http://fcm.googleapis.com/fcm/send/abc'));
        $this->assertFalse(NotificationController::isPushEndpoint('https://localhost/fcm'));
        $this->assertFalse(NotificationController::isPushEndpoint('https://fcm.googleapis.com.evil.test/x'));
        $this->assertFalse(NotificationController::isPushEndpoint('https://fcm.googleapis.com:8443/x'));
        $this->assertFalse(NotificationController::isPushEndpoint('https://evil.test/?h=push.apple.com'));
    }
}
