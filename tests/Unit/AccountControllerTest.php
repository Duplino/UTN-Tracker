<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\AccountController;
use PHPUnit\Framework\TestCase;

final class AccountControllerTest extends TestCase
{
    public function testConfirmsIgnoresCaseAndSpaces(): void
    {
        $this->assertTrue(AccountController::confirms('  Ana@Gmail.com ', 'ana@gmail.com'));
        $this->assertFalse(AccountController::confirms('ana@gmail.co', 'ana@gmail.com'));
        $this->assertFalse(AccountController::confirms('', ''));
        $this->assertFalse(AccountController::confirms('   ', 'ana@gmail.com'));
    }

    public function testFilename(): void
    {
        $this->assertSame('utn-tracker-mis-datos-2026-12-22.json', AccountController::filename('2026-12-22'));
    }
}
