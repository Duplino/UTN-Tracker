<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AdminMailController;
use App\Mail\EmailTemplate;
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
            "Hola {nombre},\n\nEsto es **importante** <script>alert(1)</script>.\nMirá https://utntracker.com.ar/wrapped",
            'Ver mi Wrapped',
            'https://app.utntracker.com.ar/wrapped',
            'Ana María Pérez',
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

    public function testTemplateWithoutNameOrCta(): void
    {
        $mail = EmailTemplate::render('Hola', 'Hola {nombre}, ¿cómo va?', 'Botón', 'javascript:alert(1)', null, null);
        $this->assertStringContainsString('Hola, ¿cómo va?', $mail['text']);
        $this->assertStringNotContainsString('javascript:', $mail['html']);
        $this->assertStringNotContainsString('unsubscribe', $mail['html']);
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
