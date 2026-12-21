<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\Superadmin;
use App\Repositories\AdminMetricsRepository;
use PHPUnit\Framework\TestCase;

final class SuperadminTest extends TestCase
{
    public function testAllowsOnlyListedSubs(): void
    {
        $this->assertTrue(Superadmin::allows('123', '123', false));
        $this->assertTrue(Superadmin::allows('456', ' 123 , 456 ', false));
        $this->assertFalse(Superadmin::allows('789', '123,456', false));
        $this->assertFalse(Superadmin::allows('12', '123', false));
    }

    public function testEmptyListOrSubAllowsNobody(): void
    {
        $this->assertFalse(Superadmin::allows('123', '', false));
        $this->assertFalse(Superadmin::allows('', '', false));
        $this->assertFalse(Superadmin::allows('', ',,', false));
    }

    public function testMockUserNeedsExplicitFlag(): void
    {
        $this->assertFalse(Superadmin::allows(Superadmin::MOCK_SUB, Superadmin::MOCK_SUB, false));
        $this->assertTrue(Superadmin::allows(Superadmin::MOCK_SUB, Superadmin::MOCK_SUB, true));
        $this->assertFalse(Superadmin::allows(Superadmin::MOCK_SUB, '123', true));
    }

    public function testNullUserIsNotAdmin(): void
    {
        $this->assertFalse(Superadmin::isSuperadmin(null));
        $this->assertFalse(Superadmin::isSuperadmin(['id' => 1]));
    }

    public function testDeviceKind(): void
    {
        $this->assertSame('mobile', AdminMetricsRepository::deviceKind('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36'));
        $this->assertSame('mobile', AdminMetricsRepository::deviceKind('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X)'));
        $this->assertSame('desktop', AdminMetricsRepository::deviceKind('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/120.0'));
        $this->assertSame('desktop', AdminMetricsRepository::deviceKind(''));
    }
}
