<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AdminMailController;
use App\Mail\EmailTemplate;
use App\Mail\MailVariables;
use App\Mail\Unsubscribe;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

final class MailTest extends TestCase
{
    public function testTemplateEscapesAndFormatsTheBody(): void
    {
        $mail = EmailTemplate::render(
            'Asunto <x>',
            "Hola Ana,\n\nEsto es **importante** <script>alert(1)</script>.\nMirá https://utntracker.com.ar/wrapped",
            'Ver mi Wrapped',
            'https://app.utntracker.com.ar/wrapped',
            'https://app.utntracker.com.ar/api/mail/unsubscribe?u=1&t=abc',
        );

        $this->assertStringContainsString('Hola Ana,', $mail['html']);
        $this->assertStringContainsString('<strong>importante</strong>', $mail['html']);
        $this->assertStringNotContainsString('<script>', $mail['html']);
        $this->assertStringContainsString('&lt;script&gt;', $mail['html']);
        $this->assertStringContainsString('<br>', $mail['html']);
        $this->assertStringContainsString('href="https://utntracker.com.ar/wrapped"', $mail['html']);
        $this->assertStringContainsString('>Ver mi Wrapped</a>', $mail['html']);
        $this->assertStringContainsString('u=1&amp;t=abc', $mail['html']);
        $this->assertStringContainsString('<title>Asunto &lt;x&gt;</title>', $mail['html']);

        $this->assertStringContainsString('Esto es importante', $mail['text']);
        $this->assertStringContainsString('Ver mi Wrapped: https://app.utntracker.com.ar/wrapped', $mail['text']);
        $this->assertStringContainsString('unsubscribe?u=1&t=abc', $mail['text']);
    }

    public function testTemplateWithoutCta(): void
    {
        $mail = EmailTemplate::render('Hola', 'Hola, ¿cómo va?', 'Botón', 'javascript:alert(1)', null);
        $this->assertStringContainsString('Hola, ¿cómo va?', $mail['text']);
        $this->assertStringNotContainsString('javascript:', $mail['html']);
        $this->assertStringNotContainsString('unsubscribe', $mail['html']);
    }

    public function testBlocks(): void
    {
        $body = "Intro\n- uno **dos**\n- tres\n---\n![Banner <x>](https://img.test/a.png?x=1&y=2)\nCierre\n\n![falso](javascript:alert(1))";
        $this->assertSame([
            ['p', ['Intro']],
            ['ul', ['uno **dos**', 'tres']],
            ['hr', null],
            ['img', ['Banner <x>', 'https://img.test/a.png?x=1&y=2']],
            ['p', ['Cierre']],
            ['p', ['![falso](javascript:alert(1))']],
        ], EmailTemplate::blocks($body));

        $mail = EmailTemplate::render('A', $body, null, null, null);
        $this->assertStringContainsString('<li style="margin:0 0 6px;">uno <strong>dos</strong></li>', $mail['html']);
        $this->assertStringContainsString('<hr ', $mail['html']);
        $this->assertStringContainsString('<img src="https://img.test/a.png?x=1&amp;y=2" alt="Banner &lt;x&gt;"', $mail['html']);
        $this->assertStringNotContainsString('src="javascript', $mail['html']);
        $this->assertStringContainsString("- uno dos\n- tres", $mail['text']);
        $this->assertStringContainsString('[Banner <x>]', $mail['text']);
    }

    public function testVariables(): void
    {
        $values = ['nombre' => 'Ana', 'carrera' => null, 'materias_aprobadas' => '0'];
        $this->assertSame('Hola Ana, vas 0 en tu carrera.', MailVariables::apply('Hola {nombre}, vas {materias_aprobadas} en {carrera|tu carrera}.', $values));
        $this->assertSame('Hola, ¿todo bien?', MailVariables::apply('Hola {nombre}, ¿todo bien?', ['nombre' => null]));
        $this->assertSame(['nombre', 'carrera'], MailVariables::used('{nombre}', 'x {carrera|y}'));
        $this->assertSame(['nombres'], MailVariables::unknown('{nombre} {nombres}', '{anio}'));
        // Llaves que no son variables quedan como están.
        $this->assertSame('{ hola }', MailVariables::apply('{ hola }', []));
    }

    public function testSplitName(): void
    {
        $this->assertSame(['Ana María', 'Pérez'], MailVariables::splitName('Ana María Pérez', 'Ana María', 'Pérez'));
        $this->assertSame(['Ana', 'María Pérez'], MailVariables::splitName('Ana María Pérez', null, null));
        $this->assertSame(['Cher', null], MailVariables::splitName('Cher', null, null));
        $this->assertSame([null, null], MailVariables::splitName(null, '', ''));
    }

    public function testCareerStats(): void
    {
        $curriculum = ['modules' => [
            ['id' => '1', 'electivas' => 1, 'subjects' => [['code' => 'A'], ['code' => 'B'], ['code' => 'I', 'onlyForIntermediate' => true]]],
            ['id' => '2', 'electivas' => 1, 'subjects' => [['code' => 'C']]],
            ['id' => 'electives', 'render' => false, 'subjects' => [['code' => 'E1'], ['code' => 'E2'], ['code' => 'E3']]],
        ]];
        $two = ['partials' => 2];
        $enrollments = [
            ['subjectCode' => 'A', 'status' => 'Promocionada', 'schemeConfig' => $two, 'partials' => [1 => [1 => 8], 2 => [1 => 4, 2 => 9]]],
            ['subjectCode' => 'B', 'status' => 'Aprobada', 'schemeConfig' => $two, 'finals' => [['attemptNumber' => 1, 'grade' => 2], ['attemptNumber' => 2, 'grade' => 7]]],
            ['subjectCode' => 'C', 'status' => 'Regularizada'],
            ['subjectCode' => 'E1', 'status' => 'Promocionada', 'schemeConfig' => $two, 'partials' => [1 => [1 => 10], 2 => [1 => 10]]],
            ['subjectCode' => 'E2', 'status' => 'Promocionada', 'schemeConfig' => $two, 'partials' => [1 => [1 => 6], 2 => [1 => 6]]],
            ['subjectCode' => 'E3', 'status' => 'Aprobada', 'schemeConfig' => $two, 'finals' => [['attemptNumber' => 1, 'grade' => 8]]],
            ['subjectCode' => 'OTRA', 'status' => 'Aprobada'],
        ];
        $stats = MailVariables::careerStats($curriculum, $enrollments);
        // A, B, C + 2 electivas = 5; aprobadas: A, B y 2 electivas (de 3 aprobadas, tope de 2).
        $this->assertSame(5, $stats['total']);
        $this->assertSame(4, $stats['approved']);
        $this->assertSame(1, $stats['regular']);
        // Notas: A 9 (8 y 9), B 7, E1 10, E2 6, E3 8.
        $this->assertEqualsWithDelta(8.0, $stats['average'], 0.001);
    }

    public function testUnsubscribeTokens(): void
    {
        $token = Unsubscribe::token(7, 'secreto');
        $this->assertSame(32, strlen($token));
        $this->assertTrue(Unsubscribe::verify(7, $token, 'secreto'));
        $this->assertFalse(Unsubscribe::verify(8, $token, 'secreto'));
        $this->assertFalse(Unsubscribe::verify(7, $token, 'otro'));
        $this->assertSame(
            'https://example.test/api/mail/unsubscribe?u=7&t=' . $token,
            Unsubscribe::url(7, 'https://example.test/', 'secreto'),
        );
    }

    public function testScheduledAtIsStoredInUtc(): void
    {
        $now = new DateTimeImmutable('2026-12-21 12:00:00', new DateTimeZone('UTC'));
        $this->assertSame('2026-12-21 12:00:00', AdminMailController::scheduledAt(null, $now));
        $this->assertSame('2026-12-21 12:00:00', AdminMailController::scheduledAt('2026-12-01T10:00:00Z', $now));
        $this->assertSame('2026-12-24 13:00:00', AdminMailController::scheduledAt('2026-12-24T10:00:00-03:00', $now));
        $this->assertSame('2026-12-24 10:00:00', AdminMailController::scheduledAt('2026-12-24T10:00:00.000Z', $now));
    }
}
