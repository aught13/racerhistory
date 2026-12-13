<?php
declare(strict_types=1);

namespace App\Service;

use InvalidArgumentException;

final class BaseballSoftballBoxScoreCsvParser
{
    /**
     * @return list<string>
     */
    private function headers(): array
    {
        return array_merge(
            ['row_type', 'side', 'period', 'score', 'field', 'value'],
            array_map(
                static fn(string $field): string => match ($field) {
                    'IP_OUTS' => 'IP',
                    'B2' => '2B',
                    'B3' => '3B',
                    default => $field,
                },
                BaseballSoftballStatFields::inputFields(),
            ),
        );
    }

    /**
     * Build an editable totals-and-inning-scores CSV template.
     *
     * @return string
     */
    public function template(): string
    {
        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new InvalidArgumentException('The CSV template could not be created.');
        }

        try {
            $headers = $this->headers();
            fputcsv($stream, $headers, ',', '"', '');
            foreach (['team', 'opponent'] as $side) {
                $row = array_fill_keys($headers, '');
                $row['row_type'] = 'totals';
                $row['side'] = $side;
                fputcsv($stream, array_values($row), ',', '"', '');
            }
            for ($inning = 1; $inning <= 9; $inning++) {
                foreach (['team', 'opponent'] as $side) {
                    $row = array_fill_keys($headers, '');
                    $row['row_type'] = 'period';
                    $row['side'] = $side;
                    $row['period'] = (string)$inning;
                    fputcsv($stream, array_values($row), ',', '"', '');
                }
            }
            foreach (['attendance', 'official_1', 'official_2', 'official_3', 'official_4'] as $field) {
                $row = array_fill_keys($headers, '');
                $row['row_type'] = 'game';
                $row['side'] = 'game';
                $row['field'] = $field;
                fputcsv($stream, array_values($row), ',', '"', '');
            }

            rewind($stream);
            $contents = stream_get_contents($stream);
        } finally {
            fclose($stream);
        }

        if ($contents === false) {
            throw new InvalidArgumentException('The CSV template could not be read.');
        }

        return $contents;
    }

    /**
     * Parse one team/opponent totals CSV with optional score-by-inning rows.
     *
     * @param string $contents CSV document.
     * @return array{
     *   date:null,
     *   teams:list<array{label:string,score:int|null,stats:array<string,int|null>}>,
     *   game_results:array{attendance:string|null,officials:array<string,string>,period_scores:array<string,array<string,int|string>>}
     * }
     */
    public function parse(string $contents): array
    {
        if (trim($contents) === '') {
            throw new InvalidArgumentException('The CSV file is empty.');
        }

        $stream = fopen('php://temp', 'r+');
        if ($stream === false || fwrite($stream, $contents) === false) {
            throw new InvalidArgumentException('The CSV file could not be read.');
        }

        $teams = [
            'team' => ['label' => 'Team', 'score' => null, 'stats' => []],
            'opponent' => ['label' => 'Opponent', 'score' => null, 'stats' => []],
        ];
        $gameResults = ['attendance' => null, 'officials' => [], 'period_scores' => []];
        $totalsSeen = [];
        $hasData = false;

        try {
            rewind($stream);
            $headers = fgetcsv($stream, null, ',', '"', '');
            if (!is_array($headers)) {
                throw new InvalidArgumentException('The CSV file must begin with a header row.');
            }
            $headers = array_map(
                static fn(mixed $header): string => trim(str_replace("\xEF\xBB\xBF", '', (string)$header)),
                $headers,
            );
            if (count($headers) !== count(array_unique($headers))) {
                throw new InvalidArgumentException('The CSV file cannot contain duplicate column names.');
            }

            $missingHeaders = array_diff($this->headers(), $headers);
            if ($missingHeaders !== []) {
                throw new InvalidArgumentException(
                    'The CSV file is missing required columns: ' . implode(', ', $missingHeaders) . '.',
                );
            }

            $rowNumber = 1;
            while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
                $rowNumber++;
                if ($this->isBlankRow($row)) {
                    continue;
                }
                if (count($row) > count($headers)) {
                    throw new InvalidArgumentException('CSV row ' . $rowNumber . ' has too many columns.');
                }

                $data = array_combine($headers, array_pad($row, count($headers), ''));
                $rowType = strtolower(trim((string)$data['row_type']));
                $side = strtolower(trim((string)$data['side']));

                if ($rowType === 'totals') {
                    if (!isset($teams[$side])) {
                        throw new InvalidArgumentException(
                            'CSV row ' . $rowNumber . ' must use team or opponent as side.',
                        );
                    }
                    $stats = $this->parseTotals($data, $rowNumber);
                    if (count(array_filter($stats, static fn(?int $value): bool => $value !== null)) === 0) {
                        continue;
                    }
                    if (isset($totalsSeen[$side])) {
                        throw new InvalidArgumentException(
                            'The CSV file may include only one totals row for each side.',
                        );
                    }
                    $totalsSeen[$side] = true;
                    $teams[$side]['stats'] = $stats;
                    $teams[$side]['score'] = $stats['R'] ?? null;
                    $hasData = true;
                    continue;
                }

                if ($rowType === 'period') {
                    if (!isset($teams[$side])) {
                        throw new InvalidArgumentException(
                            'CSV row ' . $rowNumber . ' must use team or opponent as side.',
                        );
                    }
                    $score = strtoupper(trim((string)$data['score']));
                    if ($score === '') {
                        continue;
                    }
                    $period = $this->normalizePeriod((string)$data['period'], $rowNumber);
                    if ($score === 'X') {
                        $gameResults['period_scores'][$period][$side] = 'X';
                        $hasData = true;
                        continue;
                    }
                    if (preg_match('/^\d+$/', $score) !== 1) {
                        throw new InvalidArgumentException('CSV row ' . $rowNumber . ' has an invalid inning score.');
                    }
                    $gameResults['period_scores'][$period][$side] = (int)$score;
                    $hasData = true;
                    continue;
                }

                if ($rowType === 'game') {
                    if ($side !== 'game') {
                        throw new InvalidArgumentException('CSV game rows must use game as side.');
                    }
                    $field = strtolower(trim((string)$data['field']));
                    $value = trim((string)$data['value']);
                    if ($field === '' || $value === '') {
                        continue;
                    }
                    if ($field === 'attendance') {
                        $gameResults['attendance'] = str_replace(',', '', $value);
                    } elseif (preg_match('/^official_([1-4])$/', $field) === 1) {
                        $gameResults['officials'][$field] = $value;
                    } else {
                        throw new InvalidArgumentException(
                            'CSV row ' . $rowNumber . ' has an unsupported game field.',
                        );
                    }
                    $hasData = true;
                    continue;
                }

                throw new InvalidArgumentException(
                    'CSV row ' . $rowNumber . ' must use totals, period, or game as row_type.',
                );
            }
        } finally {
            fclose($stream);
        }

        if (!$hasData) {
            throw new InvalidArgumentException(
                'The CSV file needs at least one completed totals, period, or game row.',
            );
        }

        return [
            'date' => null,
            'teams' => [$teams['team'], $teams['opponent']],
            'game_results' => $gameResults,
        ];
    }

    /**
     * @param list<string|null> $row CSV row.
     * @return bool
     */
    private function isBlankRow(array $row): bool
    {
        foreach ($row as $value) {
            if (trim((string)$value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<string,string> $data CSV row.
     * @param int $rowNumber CSV line number.
     * @return array<string,int|null>
     */
    private function parseTotals(array $data, int $rowNumber): array
    {
        $stats = [];
        foreach (BaseballSoftballStatFields::inputFields() as $field) {
            $csvField = match ($field) {
                'IP_OUTS' => 'IP',
                'B2' => '2B',
                'B3' => '3B',
                default => $field,
            };
            $value = trim((string)($data[$csvField] ?? ''));
            if ($value === '') {
                $stats[$field] = null;
                continue;
            }

            if ($field === 'IP_OUTS') {
                try {
                    $stats[$field] = (new BaseballSoftballStatsFormatter())->inningsToOuts($value);
                } catch (InvalidArgumentException $exception) {
                    throw new InvalidArgumentException(
                        'CSV row ' . $rowNumber . ' has invalid IP: ' . $exception->getMessage(),
                        0,
                        $exception,
                    );
                }
                continue;
            }
            if (preg_match('/^\d+$/', $value) !== 1) {
                throw new InvalidArgumentException(
                    'CSV row ' . $rowNumber . ' has an invalid ' . $csvField . ' value.',
                );
            }
            $stats[$field] = (int)$value;
        }

        return $stats;
    }

    /**
     * @param string $period Source inning identifier.
     * @param int $rowNumber CSV line number.
     * @return string
     */
    private function normalizePeriod(string $period, int $rowNumber): string
    {
        $period = strtoupper(trim($period));
        if (preg_match('/^[1-9]\d*$/', $period) === 1) {
            return (string)(int)$period;
        }
        if (preg_match('/^OT\s*(\d*)$/', $period, $matches) === 1) {
            $overtime = (int)$matches[1];

            return $overtime > 1 ? 'OT' . $overtime : 'OT';
        }

        throw new InvalidArgumentException('CSV row ' . $rowNumber . ' has an invalid inning.');
    }
}
