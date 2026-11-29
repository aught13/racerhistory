<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballBoxScoreCsvParser;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class BaseballSoftballBoxScoreCsvParserTest extends TestCase
{
    private BaseballSoftballBoxScoreCsvParser $parser;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new BaseballSoftballBoxScoreCsvParser();
    }

    /**
     * The template accepts totals, innings, unplayed X scores, and game details.
     *
     * @return void
     */
    public function testTemplateParsesTeamTotalsInningsAndGameDetails(): void
    {
        $headers = str_getcsv(strtok($this->parser->template(), "\n"), ',', '"', '\\');
        $team = $this->row($headers, [
            'row_type' => 'totals',
            'side' => 'team',
            'AB' => '30',
            'R' => '5',
            'H' => '9',
            '2B' => '1',
            'IP' => '7.0',
        ]);
        $opponent = $this->row($headers, ['row_type' => 'totals', 'side' => 'opponent', 'AB' => '23', 'R' => '2', 'H' => '2', 'IP' => '2.1']);
        $played = $this->row($headers, ['row_type' => 'period', 'side' => 'team', 'period' => '1', 'score' => '3']);
        $unplayed = $this->row($headers, ['row_type' => 'period', 'side' => 'opponent', 'period' => '7', 'score' => 'X']);
        $attendance = $this->row($headers, [
            'row_type' => 'game',
            'side' => 'game',
            'field' => 'attendance',
            'value' => '1,250',
        ]);
        $parsed = $this->parser->parse($this->csv($headers, [$team, $opponent, $played, $unplayed, $attendance]));

        $this->assertSame(30, $parsed['teams'][0]['stats']['AB']);
        $this->assertSame(1, $parsed['teams'][0]['stats']['B2']);
        $this->assertSame(5, $parsed['teams'][0]['score']);
        $this->assertSame(21, $parsed['teams'][0]['stats']['IP_OUTS']);
        $this->assertSame(7, $parsed['teams'][1]['stats']['IP_OUTS']);
        $this->assertSame(3, $parsed['game_results']['period_scores']['1']['team']);
        $this->assertSame('X', $parsed['game_results']['period_scores']['7']['opponent']);
        $this->assertSame('1250', $parsed['game_results']['attendance']);
    }

    /**
     * Invalid innings and duplicate totals rows are rejected.
     *
     * @return void
     */
    public function testInvalidInningsAndDuplicateTotalsAreRejected(): void
    {
        $headers = str_getcsv(strtok($this->parser->template(), "\n"), ',', '"', '\\');
        $badInnings = $this->row($headers, ['row_type' => 'totals', 'side' => 'team', 'AB' => '1', 'IP' => '2.3']);
        $opponent = $this->row($headers, ['row_type' => 'totals', 'side' => 'opponent', 'AB' => '1']);
        try {
            $this->parser->parse($this->csv($headers, [$badInnings, $opponent]));
            $this->fail('Invalid innings values must be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('invalid IP', $exception->getMessage());
        }

        $first = $this->row($headers, ['row_type' => 'totals', 'side' => 'team', 'AB' => '1']);
        $second = $this->row($headers, ['row_type' => 'totals', 'side' => 'team', 'AB' => '2']);
        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse($this->csv($headers, [$first, $second]));
    }

    /**
     * Blank template rows do not count as import data.
     *
     * @return void
     */
    public function testRowsWithNoImportableValuesAreRejected(): void
    {
        $headers = str_getcsv(strtok($this->parser->template(), "\n"), ',', '"', '\\');
        $placeholder = $this->row($headers, ['row_type' => 'totals', 'side' => 'team']);

        $this->expectException(InvalidArgumentException::class);
        $this->parser->parse($this->csv($headers, [$placeholder]));
    }

    /**
     * @param list<string> $headers
     * @param array<string,string> $values
     * @return list<string>
     */
    private function row(array $headers, array $values): array
    {
        $row = array_fill_keys($headers, '');
        foreach ($values as $key => $value) {
            $row[$key] = $value;
        }

        return array_values($row);
    }

    /**
     * @param list<string> $headers
     * @param list<list<string>> $rows
     * @return string
     */
    private function csv(array $headers, array $rows): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, $headers, ',', '"', '');
        foreach ($rows as $row) {
            fputcsv($stream, $row, ',', '"', '');
        }
        rewind($stream);
        $contents = stream_get_contents($stream);
        fclose($stream);

        return $contents === false ? '' : $contents;
    }
}
