<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Notifications\Concepts;
use App\Notifications\ExamTableMessages;
use App\Notifications\ExamTablePlanner;
use DateTimeImmutable;
use PHPUnit\Framework\TestCase;

final class ExamTablePlannerTest extends TestCase
{
    private const NAMES = ['AM2' => 'Análisis Matemático II', 'FIS2' => 'Física II', 'SSL' => 'Sintaxis y Semántica de los Lenguajes'];

    private static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('2027-02-01 10:00:00');
    }

    private static function table(string $code, string $date, array $extra = []): array
    {
        return $extra + [
            'subjectCode' => $code,
            'date' => $date,
            'startTime' => '18:00',
            'inscriptionType' => 'Regular',
            'location' => 'Sede Medrano',
            'inscriptionStart' => '2027-02-02 07:00:00',
            'inscriptionEnd' => '2027-02-10 19:00:00',
        ];
    }

    public function testOnlyRegularizedSubjects(): void
    {
        $enrollments = [
            ['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []],
            ['subjectCode' => 'FIS2', 'status' => 'Aprobada', 'finals' => []],
            ['subjectCode' => 'SSL', 'status' => 'Faltan notas', 'finals' => []],
        ];
        $tables = [self::table('AM2', '2027-02-12'), self::table('FIS2', '2027-02-12'), self::table('SSL', '2027-02-12')];
        $out = ExamTablePlanner::tables($enrollments, $tables, self::NAMES, self::now());
        $this->assertSame(['mesa:AM2:2027-02-12'], array_column($out, 'ref'));
        $this->assertSame('Análisis Matemático II', $out[0]['subjectName']);
    }

    public function testSkipsLibreClosedPastAndAlreadyPlanned(): void
    {
        $regular = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []]];
        $tables = [
            self::table('AM2', '2027-02-12', ['inscriptionType' => 'Libre']),
            self::table('AM2', '2027-02-05', ['inscriptionEnd' => '2027-02-01 09:00:00']), // cerró hace una hora
            self::table('AM2', '2027-02-01'), // hoy
            self::table('AM2', '2027-03-01'),
        ];
        $this->assertSame(['mesa:AM2:2027-03-01'], array_column(ExamTablePlanner::tables($regular, $tables, self::NAMES, self::now()), 'ref'));

        // Ya cargó un final a futuro: no hace falta avisarle.
        $planned = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => [['attemptNumber' => 1, 'grade' => null, 'examDate' => '2027-02-20']]]];
        $this->assertSame([], ExamTablePlanner::tables($planned, $tables, self::NAMES, self::now()));

        // Un final pasado sin nota no cuenta como "ya eligió fecha".
        $past = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => [['attemptNumber' => 1, 'grade' => 2, 'examDate' => '2026-12-10']]]];
        $this->assertCount(1, ExamTablePlanner::tables($past, $tables, self::NAMES, self::now()));
    }

    public function testSameDayInTwoSedesIsOneTable(): void
    {
        $enrollments = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []]];
        $tables = [
            self::table('AM2', '2027-02-12', ['location' => 'Sede Medrano', 'startTime' => '18:00']),
            self::table('AM2', '2027-02-12', ['location' => 'Sede Campus', 'startTime' => '09:00', 'inscriptionEnd' => '2027-02-11 19:00:00']),
        ];
        $out = ExamTablePlanner::tables($enrollments, $tables, self::NAMES, self::now());
        $this->assertCount(1, $out);
        $this->assertSame('09:00', $out[0]['startTime']);
        $this->assertSame(['Sede Medrano', 'Sede Campus'], $out[0]['locations']);
        $this->assertSame('2027-02-11 19:00:00', $out[0]['inscriptionEnd']);
    }

    public function testMessageForOneTable(): void
    {
        $enrollments = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []]];
        $out = ExamTablePlanner::tables($enrollments, [self::table('AM2', '2027-02-12')], self::NAMES, self::now());
        $m = ExamTableMessages::build($out, self::now(), 'Ana');
        $this->assertSame('Hay mesa de final de Análisis Matemático II el viernes 12/2', $m['subject']);
        $this->assertStringContainsString('Hola Ana,', $m['body']);
        $this->assertStringContainsString('**Análisis Matemático II**: el viernes 12/2 a las 18 (Sede Medrano).', $m['body']);
        $this->assertStringContainsString('Inscripción del martes 2/2 a las 7 al miércoles 10/2 a las 19.', $m['body']);
        $this->assertStringContainsString('la tenés regularizada', $m['body']);
        $this->assertSame('Mesa de final de Análisis Matemático II', $m['pushTitle']);
        $this->assertSame('El viernes 12/2 a las 18. Inscripción del martes 2/2 a las 7 al miércoles 10/2 a las 19.', $m['pushBody']);
    }

    public function testMessageForSeveralTablesWithOpenInscription(): void
    {
        $enrollments = [
            ['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []],
            ['subjectCode' => 'FIS2', 'status' => 'Regularizada', 'finals' => []],
        ];
        $open = ['inscriptionStart' => '2027-01-25 07:00:00'];
        $out = ExamTablePlanner::tables($enrollments, [self::table('AM2', '2027-02-12', $open), self::table('FIS2', '2027-02-15', $open)], self::NAMES, self::now());
        $m = ExamTableMessages::build($out, self::now());
        $this->assertSame('Hay 2 mesas de final para tus materias', $m['subject']);
        $this->assertStringContainsString("- **Física II**: el lunes 15/2 a las 18 (Sede Medrano). Inscripción abierta hasta el miércoles 10/2 a las 19.", $m['body']);
        $this->assertStringContainsString('las tenés regularizadas', $m['body']);
        $this->assertSame('Análisis Matemático II (viernes 12/2) · Física II (lunes 15/2)', $m['pushBody']);
    }

    public function testAWholeTurnOfOneSubjectGoesInOneLine(): void
    {
        $enrollments = [['subjectCode' => 'AM2', 'status' => 'Regularizada', 'finals' => []]];
        $tables = [];
        foreach (['2027-02-12', '2027-02-19', '2027-02-26'] as $d) {
            $tables[] = self::table('AM2', $d, ['inscriptionEnd' => (new DateTimeImmutable($d))->modify('-1 day')->format('Y-m-d') . ' 19:00:00']);
        }
        $out = ExamTablePlanner::tables($enrollments, $tables, self::NAMES, self::now());
        $m = ExamTableMessages::build($out, self::now());
        $this->assertSame('Hay 3 mesas de final de Análisis Matemático II', $m['subject']);
        $this->assertStringContainsString(
            '**Análisis Matemático II**: el viernes 12/2, el viernes 19/2 y el viernes 26/2 a las 18 (Sede Medrano).'
            . "\n\nPara cada una te anotás hasta el día anterior a las 19. Abre el martes 2/2 a las 7.",
            $m['body'],
        );
        $this->assertSame('3 mesas de final de Análisis Matemático II', $m['pushTitle']);
    }

    public function testIsItsOwnCategory(): void
    {
        $this->assertTrue(Concepts::isValid(Concepts::EXAM_TABLES, 'push'));
        $this->assertTrue(Concepts::defaultFor(Concepts::EXAM_TABLES, 'mail'));
        $this->assertNotContains(Concepts::EXAM_TABLES, Concepts::MANUAL);
        $this->assertSame('Mesas de final', Concepts::title(Concepts::EXAM_TABLES));
    }
}
