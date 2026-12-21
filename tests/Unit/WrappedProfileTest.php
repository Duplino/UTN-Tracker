<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Wrapped\WrappedProfile;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

// Mismos casos que tests/js/wrapped.test.mjs (tests/fixtures/wrapped-profile-cases.json):
// si el perfil del admin y el del wrapped se desincronizan, falla uno de los dos.
final class WrappedProfileTest extends TestCase
{
    public static function cases(): array
    {
        $raw = json_decode((string) file_get_contents(__DIR__ . '/../fixtures/wrapped-profile-cases.json'), true, 512, JSON_THROW_ON_ERROR);
        $out = [];
        foreach ($raw as $case) {
            $out[$case['name']] = [$case];
        }
        return $out;
    }

    #[DataProvider('cases')]
    public function testMatchesWrappedProfile(array $case): void
    {
        $this->assertSame($case['expected'], WrappedProfile::compute($case['enrollments'], 2026));
    }

    public function testOldThresholdStillCountsHalf(): void
    {
        $p = ['status' => 'Promocionada', 'enrollmentYear' => 2026, 'partials' => [1 => [1 => 9], 2 => [1 => 9]]];
        $r = ['status' => 'Regularizada', 'enrollmentYear' => 2026];
        $this->assertSame('Promoción serial', WrappedProfile::compute([$p, $p, $r, $r], 2026, 0.5));
        $this->assertNotSame('Promoción serial', WrappedProfile::compute([$p, $p, $r, $r], 2026, 0.75));
    }

    public function testYearRunsUntilFebruary(): void
    {
        $this->assertSame(2026, WrappedProfile::year(new \DateTimeImmutable('2027-02-15')));
        $this->assertSame(2027, WrappedProfile::year(new \DateTimeImmutable('2027-03-01')));
    }
}
