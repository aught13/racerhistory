<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballStatsFormatter;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BaseballSoftballStatsFormatterTest extends TestCase
{
    private BaseballSoftballStatsFormatter $formatter;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->formatter = new BaseballSoftballStatsFormatter();
    }

    /**
     * Stored outs and NCAA innings notation convert losslessly.
     *
     * @return void
     */
    public function testInningsNotationConvertsToAndFromOuts(): void
    {
        $this->assertSame(7, $this->formatter->inningsToOuts('2.1'));
        $this->assertSame(8, $this->formatter->inningsToOuts('2.2'));
        $this->assertSame(6, $this->formatter->inningsToOuts('2.0'));
        $this->assertSame('2.1', $this->formatter->outsToInnings(7));
        $this->assertSame('2.0', $this->formatter->outsToInnings(6));
        $this->assertNull($this->formatter->inningsToOuts(null));
        $this->assertNull($this->formatter->outsToInnings(null));
    }

    /**
     * Invalid innings notation is rejected.
     *
     * @return void
     */
    public function testInvalidInningsNotationIsRejected(): void
    {
        foreach (['2.3', '-1', '1.25', 'one'] as $value) {
            try {
                $this->formatter->inningsToOuts($value);
                $this->fail('Invalid innings notation should be rejected.');
            } catch (InvalidArgumentException) {
                $this->assertTrue(true);
            }
        }

        $this->expectException(InvalidArgumentException::class);
        $this->formatter->outsToInnings(1.5);
    }

    /**
     * Raw team totals produce derived batting, pitching and fielding metrics.
     *
     * @return void
     */
    public function testCalculatedBattingPitchingAndFieldingValues(): void
    {
        $stats = $this->formatter->withCalculatedValues([
            'AB' => 10,
            'H' => 4,
            'B2' => 1,
            'B3' => 1,
            'HR' => 1,
            'BB' => 2,
            'HBP' => 1,
            'SF' => 1,
            'PO' => 2,
            'A' => 3,
            'E' => 1,
            'SB' => 2,
            'CS' => 1,
            'SBA' => 5,
            'CSB' => 2,
            'IP_OUTS' => 9,
            'ER' => 2,
            'P_H' => 4,
            'P_AB' => 10,
            'W' => 4,
            'L' => 2,
        ], 9);

        $this->assertSame('3.0', $stats['IP']);
        $this->assertSame('0.400', $stats['AVG']);
        $this->assertSame(10.0, $stats['TB']);
        $this->assertSame('1.000', $stats['SLG']);
        $this->assertSame('0.500', $stats['OBP']);
        $this->assertSame(6.0, $stats['C']);
        $this->assertSame('0.833', $stats['FLD']);
        $this->assertSame(3.0, $stats['SB_ATT']);
        $this->assertSame(7.0, $stats['SBA_ATT']);
        $this->assertSame('0.714', $stats['SBA_PCT']);
        $this->assertSame('0.400', $stats['B_AVG']);
        $this->assertSame('6.00', $stats['ERA']);
        $this->assertSame('4-2', $stats['W_L']);
    }

    /**
     * Rates with no denominator remain unavailable.
     *
     * @return void
     */
    public function testDerivedRatesRemainUnavailableWhenTheirDenominatorsAreMissing(): void
    {
        $stats = $this->formatter->withCalculatedValues([
            'AB' => 0,
            'IP_OUTS' => 0,
            'ER' => 2,
        ], 7);

        $this->assertNull($stats['AVG']);
        $this->assertNull($stats['SLG']);
        $this->assertNull($stats['OBP']);
        $this->assertNull($stats['FLD']);
        $this->assertNull($stats['ERA']);
        $this->assertNull($stats['C']);
    }
}
