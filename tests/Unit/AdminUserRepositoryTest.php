<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Repositories\AdminUserRepository;
use PHPUnit\Framework\TestCase;

final class AdminUserRepositoryTest extends TestCase
{
    public function testDescribesCommonUserAgents(): void
    {
        $cases = [
            'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'
                => ['mobile', 'Safari', 'iOS'],
            'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36'
                => ['mobile', 'Chrome', 'Android'],
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0'
                => ['desktop', 'Edge', 'Windows'],
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.7; rv:133.0) Gecko/20100101 Firefox/133.0'
                => ['desktop', 'Firefox', 'macOS'],
            'Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36'
                => ['mobile', 'Samsung Internet', 'Android'],
            '' => ['desktop', null, null],
        ];
        foreach ($cases as $ua => [$device, $browser, $os]) {
            $this->assertSame(['device' => $device, 'browser' => $browser, 'os' => $os], AdminUserRepository::describeUserAgent($ua), $ua);
        }
    }
}
