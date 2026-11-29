<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballBoxScoreParser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BaseballSoftballBoxScoreParserTest extends TestCase
{
    /**
     * Sidearm-style tables yield team totals and inning scores.
     *
     * @return void
     */
    public function testParsesInningScoresAndTeamTotalsFromHtmlTables(): void
    {
        $html = <<<'HTML'
<html><body>
<table>
<thead><tr><th>Team</th><th>1</th><th>2</th><th>3</th><th>R</th><th>H</th><th>E</th></tr></thead>
<tbody>
<tr><td>Murray St.</td><td>2</td><td>0</td><td>3</td><td>5</td><td>9</td><td>0</td></tr>
<tr><td>Nicholls St.</td><td>1</td><td>0</td><td>X</td><td>1</td><td>2</td><td>1</td></tr>
</tbody>
</table>
<table>
<caption>Murray St. Batting</caption>
<thead><tr><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>BB</th><th>SO</th><th>LOB</th></tr></thead>
<tbody><tr><td>Totals</td><td>30</td><td>5</td><td>9</td><td>4</td><td>3</td><td>4</td><td>9</td></tr></tbody>
</table>
<table>
<caption>Nicholls St. Batting</caption>
<thead><tr><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>BB</th><th>SO</th><th>LOB</th></tr></thead>
<tbody><tr><td>Totals</td><td>23</td><td>1</td><td>2</td><td>1</td><td>1</td><td>7</td><td>5</td></tr></tbody>
</table>
<table>
<caption>Murray St. Pitching</caption>
<thead><tr><th>Pitcher</th><th>IP</th><th>H</th><th>R</th><th>ER</th><th>BB</th><th>SO</th><th>WP</th><th>AB</th><th>BF</th></tr></thead>
<tbody><tr><td>Totals</td><td>7.0</td><td>2</td><td>1</td><td>1</td><td>1</td><td>7</td><td>1</td><td>23</td><td>28</td></tr></tbody>
</table>
</body></html>
HTML;
        $parsed = (new BaseballSoftballBoxScoreParser())->parseHtml($html);

        $this->assertSame('Murray St.', $parsed['teams'][0]['label']);
        $this->assertSame(5, $parsed['teams'][0]['score']);
        $this->assertSame(30, $parsed['teams'][0]['stats']['AB']);
        $this->assertSame(21, $parsed['teams'][0]['stats']['IP_OUTS']);
        $this->assertSame('X', $parsed['game_results']['period_scores']['3']['opponent']);
        $this->assertSame(3, $parsed['game_results']['period_scores']['3']['team']);
    }

    /**
     * HTML without a score table is rejected.
     *
     * @return void
     */
    public function testRejectsHtmlWithoutARecognizableScoreboard(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BaseballSoftballBoxScoreParser())->parseHtml('<html><body><p>No box score</p></body></html>');
    }
}
