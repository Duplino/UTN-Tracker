<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\FeedbackController;
use PHPUnit\Framework\TestCase;

final class FeedbackControllerTest extends TestCase
{
    public function testCleanMessageKeepsNewlinesAndDropsControlChars(): void
    {
        $this->assertSame("Hola\nmundo\tok", FeedbackController::cleanMessage("  Hola\r\nmundo\tok\x00\x07  "));
        $this->assertSame('Física ñandú 🚀', FeedbackController::cleanMessage('Física ñandú 🚀'));
    }

    public function testGithubIssueUrl(): void
    {
        $this->assertTrue(FeedbackController::isGithubIssueUrl('https://github.com/Duplino/UTN-Tracker/issues/12'));
        $this->assertTrue(FeedbackController::isGithubIssueUrl('https://github.com/Duplino/UTN-Tracker/pull/90/'));
        $this->assertFalse(FeedbackController::isGithubIssueUrl('http://github.com/Duplino/UTN-Tracker/issues/12'));
        $this->assertFalse(FeedbackController::isGithubIssueUrl('https://evil.com/Duplino/UTN-Tracker/issues/12'));
        $this->assertFalse(FeedbackController::isGithubIssueUrl('javascript:alert(1)//https://github.com/a/b/issues/1'));
        $this->assertFalse(FeedbackController::isGithubIssueUrl('https://github.com/Duplino/UTN-Tracker/issues/12?x=1'));
    }
}
