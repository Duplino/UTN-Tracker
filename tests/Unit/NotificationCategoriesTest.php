<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Mail\CampaignSender;
use App\Notifications\Concepts;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class NotificationCategoriesTest extends TestCase
{
    public function testEnabledSqlUsesTheDefaultOfEachCategory(): void
    {
        // Prendida por defecto: alcanza con que no la haya apagado.
        $this->assertStringStartsWith('NOT EXISTS', Concepts::enabledSql(Concepts::ACADEMIC_DATES, 'push'));
        $this->assertStringContainsString("ns.concept = 'academic_dates' AND ns.channel = 'push'", Concepts::enabledSql(Concepts::ACADEMIC_DATES, 'push'));
        // Sugerencias por push arranca apagada: tiene que haberla prendido.
        $this->assertStringStartsWith('EXISTS', Concepts::enabledSql(Concepts::SUGGESTIONS, 'push'));
        $this->assertStringContainsString('ns.enabled = 1', Concepts::enabledSql(Concepts::SUGGESTIONS, 'push'));
        // El mail de novedades es la baja de siempre.
        $this->assertStringContainsString('email_unsubscribes', Concepts::enabledSql(Concepts::NEWS, 'mail'));
    }

    public function testEnabledSqlRejectsUnknownValues(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Concepts::enabledSql("news' OR 1=1 --", 'mail');
    }

    public function testManualCategories(): void
    {
        $this->assertSame([Concepts::ACADEMIC_DATES, Concepts::SUGGESTIONS, Concepts::NEWS], Concepts::MANUAL);
        $this->assertFalse(Concepts::defaultFor(Concepts::SUGGESTIONS, 'push'));
        $this->assertTrue(Concepts::defaultFor(Concepts::SUGGESTIONS, 'mail'));
    }

    public function testPushLinksStayInsideTheApp(): void
    {
        $base = 'https://app.utntracker.com.ar';
        $this->assertSame('/#agenda', CampaignSender::pushPath('/#agenda', $base));
        $this->assertSame('/wrapped', CampaignSender::pushPath('https://app.utntracker.com.ar/wrapped', $base));
        $this->assertSame('/', CampaignSender::pushPath('https://evil.test/x', $base));
        $this->assertSame('/', CampaignSender::pushPath('//evil.test/x', $base));
        $this->assertSame('/', CampaignSender::pushPath(null, $base));

        $this->assertTrue(CampaignSender::isPushLink('/#configuracion/notificaciones', $base));
        $this->assertTrue(CampaignSender::isPushLink('https://app.utntracker.com.ar/wrapped', $base));
        $this->assertFalse(CampaignSender::isPushLink('https://app.utntracker.com.ar.evil.test/', $base));
        $this->assertFalse(CampaignSender::isPushLink('//evil.test', $base));
        $this->assertFalse(CampaignSender::isPushLink('javascript:alert(1)', $base));
    }
}
