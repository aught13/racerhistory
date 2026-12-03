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
     * The current goracers.com box-score table uses descriptive headers and linked names.
     *
     * @return void
     */
    public function testParsesGoracersScoreboardAndRepeatedTeamLabels(): void
    {
        $html = <<<'HTML'
<html><body>
<table>
<thead><tr><th>Team</th><th>1st innning 1</th><th>2nd innning 2</th><th>3rd innning 3</th><th>Runs R</th><th>Hits H</th><th>Errors E</th></tr></thead>
<tbody>
<tr><td>OhioOhio</td><td>0</td><td>0</td><td>2</td><td>4</td><td>10</td><td>3</td></tr>
<tr><td>Murray St.Murray St.</td><td>1</td><td>2</td><td>X</td><td>13</td><td>16</td><td>2</td></tr>
</tbody>
</table>
<table>
<thead><tr><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>BB</th><th>SO</th></tr></thead>
<tbody><tr><td>Totals</td><td>37</td><td>4</td><td>10</td><td>4</td><td>4</td><td>8</td></tr></tbody>
</table>
<table>
<thead><tr><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>BB</th><th>SO</th></tr></thead>
<tbody><tr><td>Totals</td><td>40</td><td>13</td><td>16</td><td>13</td><td>8</td><td>7</td></tr></tbody>
</table>
<table>
<thead><tr><th>Pos</th><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>2B</th><th>3B</th><th>HR</th><th>BB</th></tr></thead>
<tbody><tr><td>Totals</td><td></td><td>37</td><td>4</td><td>10</td><td>4</td><td>2</td><td>0</td><td>0</td><td>4</td></tr></tbody>
</table>
<table>
<thead><tr><th>Pos</th><th>Player</th><th>AB</th><th>R</th><th>H</th><th>RBI</th><th>2B</th><th>3B</th><th>HR</th><th>BB</th></tr></thead>
<tbody><tr><td>Totals</td><td></td><td>40</td><td>13</td><td>16</td><td>13</td><td>3</td><td>0</td><td>0</td><td>8</td></tr></tbody>
</table>
</body></html>
HTML;
        $parsed = (new BaseballSoftballBoxScoreParser())->parseHtml($html);

        $this->assertSame('Ohio', $parsed['teams'][0]['label']);
        $this->assertSame('Murray St.', $parsed['teams'][1]['label']);
        $this->assertSame(4, $parsed['teams'][0]['score']);
        $this->assertSame(13, $parsed['teams'][1]['score']);
        $this->assertSame(2, $parsed['game_results']['period_scores']['3']['team']);
        $this->assertSame('X', $parsed['game_results']['period_scores']['3']['opponent']);
        $this->assertSame(2, $parsed['teams'][0]['stats']['B2']);
        $this->assertSame(3, $parsed['teams'][1]['stats']['B2']);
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
