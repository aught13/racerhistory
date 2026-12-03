<?php
declare(strict_types=1);

namespace App\Service;

use DOMElement;
use InvalidArgumentException;
use Symfony\Component\DomCrawler\Crawler;

final class BaseballSoftballBoxScoreParser
{
    private BaseballSoftballStatsFormatter $formatter;

    /**
     * @param \App\Service\BaseballSoftballStatsFormatter|null $formatter Innings formatter.
     */
    public function __construct(?BaseballSoftballStatsFormatter $formatter = null)
    {
        $this->formatter = $formatter ?? new BaseballSoftballStatsFormatter();
    }

    /**
     * Parse Sidearm-style live stats tables into two team totals and inning scores.
     *
     * @param string $html Fetched box-score HTML.
     * @return array{
     *   date:null,
     *   teams:list<array{label:string,score:int|null,stats:array<string,int|null>}>,
     *   game_results:array{attendance:null,officials:array<string,string>,period_scores:array<string,array<string,int|string>>}
     * }
     */
    public function parseHtml(string $html): array
    {
        if (trim($html) === '') {
            throw new InvalidArgumentException('The box-score page is empty.');
        }

        $crawler = new Crawler($html);
        $tables = $crawler->filterXPath('//table');
        if ($tables->count() === 0) {
            throw new InvalidArgumentException('The box-score page does not contain readable stat tables.');
        }

        $teamRows = [];
        $periodScores = [];
        $sideStats = [[], []];
        $groupTableIndexes = ['batting' => 0, 'pitching' => 0, 'fielding' => 0];

        foreach ($tables as $tableNode) {
            $table = new Crawler($tableNode);
            $rows = $this->getRows($table);
            $headerIndex = $this->findHeaderRow($rows);
            if ($headerIndex === null) {
                continue;
            }

            $headers = $this->mapHeaders($rows[$headerIndex]);
            $periodColumns = array_filter(
                $headers,
                static fn(array $column): bool => $column['type'] === 'period',
            );
            $runColumn = $this->findHeaderIndex($headers, 'R');
            if (count($periodColumns) >= 3 && $runColumn !== null) {
                [$teamRows, $periodScores] = $this->parseScoreboard(
                    $rows,
                    $headerIndex,
                    $headers,
                    $periodColumns,
                    $runColumn,
                );
                continue;
            }

            $group = $this->resolveStatGroup($headers);
            if ($group === null) {
                continue;
            }

            $totals = $this->findTotalsRow($rows, $headerIndex);
            if ($totals === null) {
                continue;
            }

            $side = $this->resolveSide(
                $table,
                $rows[$headerIndex],
                $teamRows,
                $groupTableIndexes[$group],
            );
            $groupTableIndexes[$group]++;
            $sideStats[$side] = array_replace(
                $sideStats[$side],
                $this->parseStatTotals($totals, $headers, $group),
            );
        }

        if (count($teamRows) < 2) {
            throw new InvalidArgumentException('The page does not contain a recognizable two-team inning score table.');
        }

        $teams = [];
        foreach ([0, 1] as $side) {
            $stats = $sideStats[$side];
            if (isset($teamRows[$side]['score'])) {
                $stats['R'] = $stats['R'] ?? $teamRows[$side]['score'];
            }
            $teams[] = [
                'label' => $teamRows[$side]['label'],
                'score' => $teamRows[$side]['score'],
                'stats' => $stats,
            ];
        }

        return [
            'date' => null,
            'teams' => $teams,
            'game_results' => [
                'attendance' => null,
                'officials' => [],
                'period_scores' => $periodScores,
            ],
        ];
    }

    /**
     * @param \Symfony\Component\DomCrawler\Crawler $table Table node.
     * @return list<list<string>>
     */
    private function getRows(Crawler $table): array
    {
        return $table->filterXPath('.//tr')->each(
            static fn(Crawler $row): array => $row->filterXPath('.//th|.//td')->each(
                static fn(Crawler $cell): string => trim(str_replace(
                    "\xC2\xA0",
                    ' ',
                    $cell->text(null, true),
                )),
            ),
        );
    }

    /**
     * @param list<list<string>> $rows Table rows.
     * @return int|null
     */
    private function findHeaderRow(array $rows): ?int
    {
        foreach ($rows as $index => $row) {
            $mapped = $this->mapHeaders($row);
            $statColumns = count(array_filter(
                $mapped,
                static fn(array $column): bool => $column['type'] === 'stat',
            ));
            $periodColumns = count(array_filter(
                $mapped,
                static fn(array $column): bool => $column['type'] === 'period',
            ));
            if ($statColumns >= 3 || $periodColumns >= 3) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<string> $row Header row.
     * @return array<int,array{type:'stat'|'period'|'label',key:string}>
     */
    private function mapHeaders(array $row): array
    {
        $headers = [];
        foreach ($row as $index => $label) {
            $period = $this->periodHeader($label);
            if ($period !== null) {
                $headers[$index] = ['type' => 'period', 'key' => $period];
                continue;
            }

            $field = $this->canonicalHeader($label);
            $headers[$index] = $field !== null
                ? ['type' => 'stat', 'key' => $field]
                : ['type' => 'label', 'key' => ''];
        }

        return $headers;
    }

    /**
     * @param string $label Header label.
     * @return string|null
     */
    private function periodHeader(string $label): ?string
    {
        $normalized = strtolower(trim($label));
        if (
            preg_match(
                '/^(\d+)(?:st|nd|rd|th)?(?:\s+inn(?:n)?ing(?:\s+\d+)?)?$/i',
                $normalized,
                $matches,
            ) === 1
        ) {
            return (string)(int)$matches[1];
        }
        if (preg_match('/^ot\s*(\d*)$/', $normalized, $matches) === 1) {
            $overtime = (int)$matches[1];

            return $overtime > 1 ? 'OT' . $overtime : 'OT';
        }

        return null;
    }

    /**
     * @param string $label Header label.
     * @return string|null
     */
    private function canonicalHeader(string $label): ?string
    {
        $normalized = strtolower(trim($label));
        $normalized = preg_replace('/[^a-z0-9%\/-]+/', '', $normalized) ?? '';

        return match ($normalized) {
            'ab', 'atbats' => 'AB',
            'r', 'runs', 'runsr' => 'R',
            'h', 'hits', 'hitsh' => 'H',
            '2b', 'doubles' => '2B',
            '3b', 'triples' => '3B',
            'hr', 'homeruns' => 'HR',
            'rbi', 'runsbattedin' => 'RBI',
            'bb', 'walks' => 'BB',
            'hbp', 'hitbypitch' => 'HBP',
            'so', 'k', 'strikeouts' => 'SO',
            'gdp', 'groundedintodoubleplays' => 'GDP',
            'sf', 'sacrificeflies' => 'SF',
            'sh', 'sacrificehits', 'sac' => 'SH',
            'sb', 'stolenbases' => 'SB',
            'cs', 'caughtstealing' => 'CS',
            'sb-att', 'sb/att', 'sbatt' => 'SB-ATT',
            'lob', 'leftonbase', 'leftonbases' => 'LOB',
            'ibb', 'intentionalwalks' => 'IBB',
            'dp', 'doubleplays' => 'DP',
            'e', 'errors', 'errorse' => 'E',
            'po', 'putouts' => 'PO',
            'a', 'assists' => 'A',
            'pb', 'passedballs' => 'PB',
            'ci', 'catcherinterference' => 'CI',
            'sba', 'stolenbasesallowed' => 'SBA',
            'csb', 'runnerscaughtstealing' => 'CSB',
            'app', 'appearances' => 'APP',
            'gs', 'gamesstarted' => 'GS',
            'cg', 'completegames' => 'CG',
            'sho', 'shutouts' => 'SHO',
            'sv', 'saves' => 'SV',
            'w-l', 'w/l', 'wl' => 'W-L',
            'ip', 'inningspitched' => 'IP',
            'er', 'earnedruns' => 'ER',
            'wp', 'wildpitches' => 'WP',
            'bk', 'balks' => 'BK',
            'bf', 'battersfaced' => 'BF',
            'fo', 'flyouts' => 'FO',
            'go', 'groundouts' => 'GO',
            'np', 'pitches', 'pitchcount' => 'NP',
            'oba', 'b/avg', 'battingaverageagainst' => 'B_AVG',
            'sfa' => 'SFA',
            'sha' => 'SHA',
            default => null,
        };
    }

    /**
     * @param array<int,array{type:'stat'|'period'|'label',key:string}> $headers Mapped headers.
     * @param string $key Canonical field.
     * @return int|null
     */
    private function findHeaderIndex(array $headers, string $key): ?int
    {
        foreach ($headers as $index => $header) {
            if ($header['type'] === 'stat' && $header['key'] === $key) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @param list<list<string>> $rows Table rows.
     * @param int $headerIndex Header row index.
     * @param array<int,array{type:'stat'|'period'|'label',key:string}> $headers Mapped columns.
     * @param array<int,array{type:'period',key:string}> $periodColumns Inning columns.
     * @param int $runColumn Runs column.
     * @return array{list<array{label:string,score:int|null}>,array<string,array<string,int|string>>}
     */
    private function parseScoreboard(
        array $rows,
        int $headerIndex,
        array $headers,
        array $periodColumns,
        int $runColumn,
    ): array {
        $teamRows = [];
        $periodScores = [];
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            $label = $this->cleanRepeatedTeamLabel((string)($row[0] ?? ''));
            if ($label === '' || $this->isSummaryLabel($label)) {
                continue;
            }

            $score = $this->parseIntegerCell($row[$runColumn] ?? '');
            $side = count($teamRows) === 0 ? 'team' : 'opponent';
            $teamRows[] = ['label' => $label, 'score' => $score];

            foreach ($periodColumns as $columnIndex => $column) {
                $value = strtoupper(trim((string)($row[$columnIndex] ?? '')));
                if ($value === '') {
                    continue;
                }
                if ($value === 'X') {
                    $periodScores[$column['key']][$side] = 'X';
                    continue;
                }
                $runs = $this->parseIntegerCell($value);
                if ($runs !== null) {
                    $periodScores[$column['key']][$side] = $runs;
                }
            }
            if (count($teamRows) === 2) {
                break;
            }
        }

        return [$teamRows, $periodScores];
    }

    /**
     * @param array<int,array{type:'stat'|'period'|'label',key:string}> $headers Mapped columns.
     * @return string|null
     */
    private function resolveStatGroup(array $headers): ?string
    {
        $fields = array_column(
            array_filter($headers, static fn(array $column): bool => $column['type'] === 'stat'),
            'key',
        );
        if (in_array('IP', $fields, true) || in_array('ER', $fields, true) || in_array('APP', $fields, true)) {
            return 'pitching';
        }
        if (in_array('AB', $fields, true) || in_array('RBI', $fields, true)) {
            return 'batting';
        }
        if (in_array('PO', $fields, true) || in_array('CSB', $fields, true)) {
            return 'fielding';
        }

        return null;
    }

    /**
     * @param list<list<string>> $rows Table rows.
     * @param int $headerIndex Header row index.
     * @return list<string>|null
     */
    private function findTotalsRow(array $rows, int $headerIndex): ?array
    {
        foreach (array_slice($rows, $headerIndex + 1) as $row) {
            if ($this->isSummaryLabel((string)($row[0] ?? ''))) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param \Symfony\Component\DomCrawler\Crawler $table Stats table.
     * @param list<string> $headerRow Header text.
     * @param list<array{label:string,score:int|null}> $teamRows Scoreboard teams.
     * @param int $fallbackSide Side index based on table order.
     * @return int
     */
    private function resolveSide(
        Crawler $table,
        array $headerRow,
        array $teamRows,
        int $fallbackSide,
    ): int {
        $context = implode(' ', $headerRow);
        $caption = $table->filterXPath('.//caption');
        if ($caption->count() > 0) {
            $context .= ' ' . $caption->text(null, true);
        }

        $node = $table->getNode(0);
        $previous = $node?->previousSibling;
        while ($previous !== null) {
            if ($previous instanceof DOMElement && in_array(strtolower($previous->tagName), ['h2', 'h3', 'h4'], true)) {
                $context .= ' ' . trim($previous->textContent);
                break;
            }
            $previous = $previous->previousSibling;
        }

        foreach ($teamRows as $index => $team) {
            if ($this->namesMatch($context, $team['label'])) {
                return $index;
            }
        }

        $teamCount = count($teamRows);

        return $teamCount > 0 ? $fallbackSide % $teamCount : 0;
    }

    /**
     * @param string $left Candidate text.
     * @param string $right Team label.
     * @return bool
     */
    private function namesMatch(string $left, string $right): bool
    {
        $left = $this->normalizeName($left);
        $right = $this->normalizeName($right);
        if ($left === '' || $right === '') {
            return false;
        }

        return $left === $right || str_contains($left, $right) || str_contains($right, $left);
    }

    /**
     * @param string $name Team name.
     * @return string
     */
    private function normalizeName(string $name): string
    {
        $name = $this->cleanRepeatedTeamLabel($name);
        $name = preg_replace('/\bst\.?(?=\s|$)/i', 'state', $name) ?? $name;

        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? '');
    }

    /**
     * Remove duplicate team names emitted by linked logo/name cells.
     *
     * @param string $label Team label.
     * @return string
     */
    private function cleanRepeatedTeamLabel(string $label): string
    {
        $label = trim($label);
        if (preg_match('/^(.+?)\s*\1$/iu', $label, $matches) === 1) {
            return trim($matches[1]);
        }

        return $label;
    }

    /**
     * @param list<string> $row Totals row.
     * @param array<int,array{type:'stat'|'period'|'label',key:string}> $headers Mapped headers.
     * @param string $group Stats group.
     * @return array<string,int|null>
     */
    private function parseStatTotals(array $row, array $headers, string $group): array
    {
        $stats = [];
        foreach ($headers as $index => $header) {
            if ($header['type'] !== 'stat') {
                continue;
            }

            $value = trim((string)($row[$index] ?? ''));
            $value = str_replace(["\xE2\x80\x94", "\xE2\x80\x93"], '-', $value);
            if ($value === '' || $value === '-' || $value === '--') {
                continue;
            }
            $this->storeStatValue($stats, $header['key'], $value, $group);
        }

        return $stats;
    }

    /**
     * @param array<string,int|null> $stats Parsed stats.
     * @param string $field Canonical source field.
     * @param string $value Source cell.
     * @param string $group Table group.
     * @return void
     */
    private function storeStatValue(array &$stats, string $field, string $value, string $group): void
    {
        if ($field === 'W-L') {
            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $value, $matches) === 1) {
                $stats['W'] = (int)$matches[1];
                $stats['L'] = (int)$matches[2];
            }

            return;
        }
        if ($field === 'SB-ATT') {
            if (preg_match('/^(\d+)\s*-\s*(\d+)$/', $value, $matches) === 1) {
                if ($group === 'fielding') {
                    $stats['SBA'] = (int)$matches[1];
                    $stats['CSB'] = max(0, (int)$matches[2] - (int)$matches[1]);
                } else {
                    $stats['SB'] = (int)$matches[1];
                    $stats['CS'] = max(0, (int)$matches[2] - (int)$matches[1]);
                }
            }

            return;
        }
        if ($field === 'IP') {
            $stats['IP_OUTS'] = $this->formatter->inningsToOuts($value);

            return;
        }

        $targetField = match (true) {
            $group === 'pitching' && $field === 'AB' => 'P_AB',
            $group === 'pitching' && $field === 'R' => 'P_R',
            $group === 'pitching' && $field === 'H' => 'P_H',
            $group === 'pitching' && $field === 'BB' => 'P_BB',
            $group === 'pitching' && $field === 'SO' => 'P_SO',
            $group === 'pitching' && $field === 'HBP' => 'P_HBP',
            $group === 'pitching' && $field === 'IBB' => 'P_IBB',
            $group === 'pitching' && $field === '2B' => 'P_2B',
            $group === 'pitching' && $field === '3B' => 'P_3B',
            $group === 'pitching' && $field === 'HR' => 'P_HR',
            $group === 'pitching' && $field === 'SF' => 'SFA',
            $group === 'pitching' && $field === 'SH' => 'SHA',
            $field === '2B' => 'B2',
            $field === '3B' => 'B3',
            default => $field,
        };

        $number = $this->parseIntegerCell($value);
        if ($number !== null) {
            $stats[$targetField] = $number;
        }
    }

    /**
     * @param string $value Source cell.
     * @return int|null
     */
    private function parseIntegerCell(string $value): ?int
    {
        $value = trim(str_replace(',', '', $value));
        if (preg_match('/^\d+$/', $value) !== 1) {
            return null;
        }

        return (int)$value;
    }

    /**
     * @param string $label Row label.
     * @return bool
     */
    private function isSummaryLabel(string $label): bool
    {
        return preg_match('/\btotal(?:s)?\b/i', trim($label)) === 1;
    }
}
