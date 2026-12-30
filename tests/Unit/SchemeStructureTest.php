<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Domain\SchemeStructure;
use PHPUnit\Framework\TestCase;

// Mismos criterios que tests/js/schemeStructure.test.mjs.
final class SchemeStructureTest extends TestCase
{
    public function testCustomCodeRoundTrip(): void
    {
        foreach ([
            ['partials' => 0],
            ['partials' => 1, 'tp' => 1],
            ['partials' => 2, 'tp' => 3, 'tpFor' => 'promotion', 'labs' => 4, 'labsFor' => 'both'],
            ['partials' => 3, 'labs' => 10, 'labsFor' => 'promotion'],
        ] as $s) {
            $code = SchemeStructure::customCode($s);
            $this->assertSame(SchemeStructure::normalize($s), SchemeStructure::fromCode($code), $code);
            $this->assertSame(SchemeStructure::normalize($s), SchemeStructure::ofConfig(SchemeStructure::toConfig($s)), $code);
        }
    }

    public function testCodeMatchesJs(): void
    {
        $this->assertSame('custom-p3-tp2p-lab0', SchemeStructure::customCode(['partials' => 3, 'tp' => 2, 'tpFor' => 'promotion']));
        $this->assertSame(
            ['partials' => 3, 'tp' => 2, 'labs' => 0, 'tp_required_for' => ['promotion'], 'labs_required_for' => []],
            SchemeStructure::toConfig(SchemeStructure::fromCode('custom-p3-tp2p-lab0'))
        );
    }

    public function testRejectsInvalidCodes(): void
    {
        foreach (['custom-p4-tp0-lab0', 'custom-p2-tp0r-lab0', 'custom-p2-tp1-lab0', 'custom-p2-tp01r-lab0', 'custom-p0-tp1r-lab0', 'custom-p2-tp11r-lab0', '2-partials', ''] as $code) {
            $this->assertNull(SchemeStructure::fromCode($code), $code);
        }
    }

    public function testDescribe(): void
    {
        $this->assertSame('Libre (solo final)', SchemeStructure::describe(['partials' => 0]));
        $this->assertSame('1 parcial + 1 TP', SchemeStructure::describe(['partials' => 1, 'tp' => 1]));
        $this->assertSame(
            '2 parciales + 2 TP (solo para promocionar) + 4 laboratorios',
            SchemeStructure::describe(['partials' => 2, 'tp' => 2, 'tpFor' => 'promotion', 'labs' => 4])
        );
    }
}
