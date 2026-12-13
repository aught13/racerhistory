<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Game;
use Cake\Http\Client;
use Cake\ORM\Locator\LocatorAwareTrait;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;
use Throwable;

class BaseballSoftballBoxScoreImportService
{
    use LocatorAwareTrait;

    private const MAX_CSV_BYTES = 5242880;
    private const MAX_HTML_BYTES = 10485760;

    private BaseballSoftballBoxScoreParser $parser;

    private BaseballSoftballBoxScoreCsvParser $csvParser;

    private BaseballSoftballStatsAdminService $statsAdminService;

    private SportConfigService $sportConfigService;

    private GameService $gameService;

    private BaseballSoftballStatsFormatter $statsFormatter;

    /**
     * @param \App\Service\BaseballSoftballBoxScoreParser|null $parser HTML parser.
     * @param \App\Service\BaseballSoftballBoxScoreCsvParser|null $csvParser CSV parser.
     * @param \App\Service\BaseballSoftballStatsAdminService|null $statsAdminService Stat writer.
     * @param \App\Service\SportConfigService|null $sportConfigService Sport config.
     * @param \App\Service\GameService|null $gameService Game-result writer.
     * @param \App\Service\BaseballSoftballStatsFormatter|null $statsFormatter Innings formatter.
     */
    public function __construct(
        ?BaseballSoftballBoxScoreParser $parser = null,
        ?BaseballSoftballBoxScoreCsvParser $csvParser = null,
        ?BaseballSoftballStatsAdminService $statsAdminService = null,
        ?SportConfigService $sportConfigService = null,
        ?GameService $gameService = null,
        ?BaseballSoftballStatsFormatter $statsFormatter = null,
    ) {
        $this->parser = $parser ?? new BaseballSoftballBoxScoreParser();
        $this->csvParser = $csvParser ?? new BaseballSoftballBoxScoreCsvParser();
        $this->statsAdminService = $statsAdminService ?? new BaseballSoftballStatsAdminService();
        $this->sportConfigService = $sportConfigService ?? new SportConfigService();
        $this->gameService = $gameService ?? new GameService();
        $this->statsFormatter = $statsFormatter ?? new BaseballSoftballStatsFormatter();
    }

    /**
     * Load the game and current totals for the import screen.
     *
     * @param int $gameId Game ID.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function getAdminImportData(int $gameId, mixed $identity = null): array
    {
        return $this->statsAdminService->getAdminGameTotalsEditData($gameId, $identity)
            + ['inputGroups' => BaseballSoftballStatFields::INPUT_GROUPS];
    }

    /**
     * Return the CSV template for a team/opponent game box score.
     *
     * @return string
     */
    public function getCsvTemplate(): string
    {
        return $this->csvParser->template();
    }

    /**
     * Read a CSV upload without moving it into persistent storage.
     *
     * @param \Psr\Http\Message\UploadedFileInterface $file Uploaded CSV.
     * @return string
     */
    public function extractCsvText(UploadedFileInterface $file): string
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The CSV upload did not complete successfully.');
        }
        $size = $file->getSize();
        if ($size !== null && $size > self::MAX_CSV_BYTES) {
            throw new InvalidArgumentException('The CSV file is too large. Please upload a file smaller than 5 MB.');
        }
        if (!str_ends_with(strtolower((string)$file->getClientFilename()), '.csv')) {
            throw new InvalidArgumentException('Choose a CSV file.');
        }

        $stream = $file->getStream();
        if ($stream->isSeekable()) {
            $stream->rewind();
        }
        $contents = $stream->getContents();
        if (trim($contents) === '') {
            throw new InvalidArgumentException('The CSV file is empty or unreadable.');
        }

        return $contents;
    }

    /**
     * Fetch and preview a public goracers.com/NCAA LiveStats box score.
     *
     * @param int $gameId Game ID.
     * @param string $url Public box-score URL.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function previewUrl(int $gameId, string $url, mixed $identity = null): array
    {
        $html = $this->fetchHtml($url);

        return $this->buildPreview($gameId, $this->parser->parseHtml($html), 'url', $identity);
    }

    /**
     * Parse and preview a structured CSV box score.
     *
     * @param int $gameId Game ID.
     * @param string $contents CSV contents.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function previewCsv(int $gameId, string $contents, mixed $identity = null): array
    {
        return $this->buildPreview($gameId, $this->csvParser->parse($contents), 'csv', $identity);
    }

    /**
     * Save the selected game totals and associated inning scores.
     *
     * @param int $gameId Game ID.
     * @param array<string,mixed> $data Import form data.
     * @param mixed $identity Current authenticated identity.
     * @return array{success:bool,errors:list<string>}
     */
    public function save(int $gameId, array $data, mixed $identity = null): array
    {
        if (!$this->hasStats((array)($data['team'] ?? [])) || !$this->hasStats((array)($data['opponent'] ?? []))) {
            return [
                'success' => false,
                'errors' => ['Both team and opponent totals must be present before importing the box score.'],
            ];
        }

        /** @var \App\Model\Table\GamesTable $gamesTable */
        $gamesTable = $this->fetchTable('Games');
        $connection = $gamesTable->getConnection();
        $connection->begin();

        try {
            $statsResult = $this->statsAdminService->saveAdminGameTotals($gameId, [
                'team' => (array)$data['team'],
                'opponent' => (array)$data['opponent'],
                'apply_to_season_totals' => !empty($data['apply_to_season_totals']),
            ], $identity);
            if (!$statsResult['success']) {
                $connection->rollback();

                return ['success' => false, 'errors' => $statsResult['errors']];
            }

            $errors = $this->saveGameResults(
                $gameId,
                (array)($data['game_results'] ?? []),
                (array)($data['game_results_selected'] ?? []),
                $statsResult['teamStats']->get('R'),
                $statsResult['opponentStats']->get('R'),
            );
            if ($errors !== []) {
                $connection->rollback();

                return ['success' => false, 'errors' => $errors];
            }

            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollback();
            throw $exception;
        }

        return ['success' => true, 'errors' => []];
    }

    /**
     * @param int $gameId Game ID.
     * @param array<string,mixed> $parsed Parsed box score.
     * @param 'url'|'csv' $sourceType Import source.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    private function buildPreview(int $gameId, array $parsed, string $sourceType, mixed $identity): array
    {
        $viewData = $this->getAdminImportData($gameId, $identity);
        $teams = $parsed['teams'] ?? [];
        if (!isset($teams[0], $teams[1])) {
            throw new InvalidArgumentException('The source must contain totals for both teams.');
        }

        $teamIndex = $this->resolveTeamIndex($teams, $viewData['game']);
        $warnings = [];
        if ($teamIndex === null) {
            $teamIndex = 0;
            $warnings[] = 'The source teams could not be matched to this game. '
                . 'Verify the team and opponent rows before saving.';
        }
        $team = $teams[$teamIndex];
        $opponent = $teams[1 - $teamIndex];
        $teamStats = $this->normalizePreviewStats((array)($team['stats'] ?? []), $team['score'] ?? null);
        $opponentStats = $this->normalizePreviewStats(
            (array)($opponent['stats'] ?? []),
            $opponent['score'] ?? null,
        );
        if (!$this->hasStats($teamStats) || !$this->hasStats($opponentStats)) {
            $warnings[] = 'The source is missing team or opponent totals. Add them before saving the import.';
        }

        $regularPeriods = (int)($viewData['game']->get('periods') ?? 0);
        if ($regularPeriods < 1) {
            $regularPeriods = $this->getDefaultPeriods($viewData['game']);
        }
        $gameResults = $this->mapGameResults(
            (array)($parsed['game_results'] ?? []),
            $regularPeriods,
            $teamIndex,
        );

        return array_merge($viewData, [
            'sourceType' => $sourceType,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'teamSourceLabel' => (string)($team['label'] ?? 'Team'),
            'opponentSourceLabel' => (string)($opponent['label'] ?? 'Opponent'),
            'gameResults' => $gameResults,
            'gameResultsSelected' => array_fill_keys(array_keys($gameResults), true),
            'warnings' => array_values(array_unique($warnings)),
        ]);
    }

    /**
     * Fetch only public goracers.com pages; other hosts and redirects are rejected.
     *
     * @param string $url Source URL.
     * @return string HTML document.
     */
    private function fetchHtml(string $url): string
    {
        $url = trim($url);
        $parts = parse_url($url);
        $host = strtolower((string)($parts['host'] ?? ''));
        if (
            !in_array(strtolower((string)($parts['scheme'] ?? '')), ['http', 'https'], true)
            || ($host !== 'goracers.com' && !str_ends_with($host, '.goracers.com'))
            || isset($parts['user'])
            || isset($parts['pass'])
        ) {
            throw new InvalidArgumentException('Enter a valid goracers.com box-score URL.');
        }

        try {
            $response = (new Client(['timeout' => 20]))->get($url);
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('The box-score page could not be loaded.', 0, $exception);
        }
        if ($response->getStatusCode() < 200 || $response->getStatusCode() >= 300) {
            throw new InvalidArgumentException('The box-score page could not be loaded.');
        }

        $html = $response->getStringBody();
        if (strlen($html) > self::MAX_HTML_BYTES) {
            throw new InvalidArgumentException('The box-score page is too large to import.');
        }
        if (trim($html) === '') {
            throw new InvalidArgumentException('The box-score page did not contain readable HTML.');
        }

        return $html;
    }

    /**
     * @param list<array<string,mixed>> $teams Parsed team rows.
     * @param \App\Model\Entity\Game $game Game record.
     * @return int|null Parsed source row that represents the configured team.
     */
    private function resolveTeamIndex(array $teams, Game $game): ?int
    {
        foreach ($teams as $index => $sourceTeam) {
            $label = strtolower(trim((string)($sourceTeam['label'] ?? '')));
            if ($label === 'team') {
                return 0;
            }
            if ($label === 'opponent') {
                return 0;
            }

            $team = $game->team_season->team;
            $opponent = $game->opponent;
            $teamNames = [
                (string)$team->team_name,
                (string)$team->team_nickname,
            ];
            $opponentNames = [
                (string)$opponent->opponent_name,
                (string)$opponent->opponent_short,
                (string)$opponent->opponent_abbr,
            ];
            if ($this->matchesAnyName((string)($sourceTeam['label'] ?? ''), $teamNames)) {
                return $index;
            }
            if ($this->matchesAnyName((string)($sourceTeam['label'] ?? ''), $opponentNames)) {
                return 1 - $index;
            }
        }

        return null;
    }

    /**
     * @param string $source Source team name.
     * @param list<string> $candidates Known names.
     * @return bool
     */
    private function matchesAnyName(string $source, array $candidates): bool
    {
        $source = $this->normalizeName($source);
        if ($source === '') {
            return false;
        }
        foreach ($candidates as $candidate) {
            $candidate = $this->normalizeName($candidate);
            $matches = $source === $candidate
                || str_contains($source, $candidate)
                || str_contains($candidate, $source);
            if ($candidate !== '' && $matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $name Team name.
     * @return string
     */
    private function normalizeName(string $name): string
    {
        $name = preg_replace('/\bst\.?(?=\s|$)/i', 'state', $name) ?? $name;

        return strtolower(preg_replace('/[^a-z0-9]+/i', '', $name) ?? '');
    }

    /**
     * @param array<string,mixed> $stats Parsed stats.
     * @param mixed $score Parsed score.
     * @return array<string,mixed>
     */
    private function normalizePreviewStats(array $stats, mixed $score): array
    {
        if (!array_key_exists('R', $stats) && is_numeric($score)) {
            $stats['R'] = (int)$score;
        }

        foreach (BaseballSoftballStatFields::inputFields() as $field) {
            $stats[$field] ??= null;
        }
        $stats['IP'] = $this->statsFormatter->outsToInnings($stats['IP_OUTS']);

        return $stats;
    }

    /**
     * @param array<string,mixed> $sourceResults Parsed score and game data.
     * @param int $regularPeriods Game regulation period count.
     * @param int $teamIndex Source row for the configured team.
     * @return array<string,string>
     */
    private function mapGameResults(array $sourceResults, int $regularPeriods, int $teamIndex): array
    {
        $results = [];
        if (is_scalar($sourceResults['attendance'] ?? null) && (string)$sourceResults['attendance'] !== '') {
            $results['attendance'] = (string)$sourceResults['attendance'];
        }
        foreach ((array)($sourceResults['officials'] ?? []) as $field => $name) {
            if (preg_match('/^official_[1-4]$/', (string)$field) === 1 && is_scalar($name)) {
                $results[(string)$field] = (string)$name;
            }
        }

        foreach ((array)($sourceResults['period_scores'] ?? []) as $period => $scores) {
            $prefix = $this->periodPrefix((string)$period, $regularPeriods);
            if ($prefix === null || !is_array($scores)) {
                continue;
            }
            $sourceTeamSide = $teamIndex === 0 ? 'team' : 'opponent';
            $sourceOpponentSide = $teamIndex === 0 ? 'opponent' : 'team';
            if (array_key_exists($sourceTeamSide, $scores)) {
                $results[$prefix . '_team'] = (string)$scores[$sourceTeamSide];
            }
            if (array_key_exists($sourceOpponentSide, $scores)) {
                $results[$prefix . '_opponent'] = (string)$scores[$sourceOpponentSide];
            }
        }

        return $results;
    }

    /**
     * @param string $period Source inning identifier.
     * @param int $regularPeriods Number of regular innings.
     * @return string|null
     */
    private function periodPrefix(string $period, int $regularPeriods): ?string
    {
        $period = strtoupper(trim($period));
        if (preg_match('/^\d+$/', $period) === 1) {
            $inning = (int)$period;
            if ($inning <= $regularPeriods) {
                return 'period_' . $inning;
            }

            return 'overtime_' . ($inning - $regularPeriods);
        }
        if (preg_match('/^OT(\d*)$/', $period, $matches) === 1) {
            return 'overtime_' . max(1, (int)$matches[1]);
        }

        return null;
    }

    /**
     * @param array<string,mixed> $stats Submitted totals.
     * @return bool
     */
    private function hasStats(array $stats): bool
    {
        foreach ($stats as $value) {
            if ($value !== null && $value !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Save selected attendance, inning scores, officials, and the final runs.
     *
     * @param int $gameId Game ID.
     * @param array<string,mixed> $results Preview values.
     * @param array<string,mixed> $selected Selected result fields.
     * @param mixed $teamRuns Team runs.
     * @param mixed $opponentRuns Opponent runs.
     * @return list<string>
     */
    private function saveGameResults(
        int $gameId,
        array $results,
        array $selected,
        mixed $teamRuns,
        mixed $opponentRuns,
    ): array {
        $validFields = [];
        $unplayedFields = [];
        foreach ($selected as $field => $shouldImport) {
            $field = (string)$field;
            $isSupportedResultField = preg_match(
                '/^(?:period_\d+_(?:team|opponent)|overtime_\d+_(?:team|opponent)|official_[1-4])$/',
                $field,
            ) === 1;
            if (
                empty($shouldImport)
                || !array_key_exists($field, $results)
                || !is_scalar($results[$field])
                || ($field !== 'attendance' && !$isSupportedResultField)
            ) {
                continue;
            }
            $value = trim((string)$results[$field]);
            if ($value !== '') {
                $isInningScore = preg_match(
                    '/^(?:period_\d+|overtime_\d+)_(?:team|opponent)$/',
                    $field,
                ) === 1;
                if ($isInningScore) {
                    if (strtoupper($value) === 'X') {
                        $unplayedFields[] = $field;
                        continue;
                    }
                    if (preg_match('/^\d+$/', $value) !== 1) {
                        return ['Inning scores must be non-negative whole numbers or X for an unplayed half-inning.'];
                    }
                }
                $validFields[$field] = $value;
            }
        }

        /** @var \App\Model\Table\GamesTable $gamesTable */
        $gamesTable = $this->fetchTable('Games');
        /** @var \App\Model\Entity\Game $game */
        $game = $gamesTable->get($gameId);
        if (array_key_exists('attendance', $validFields)) {
            $game->set('attendance', $validFields['attendance']);
            unset($validFields['attendance']);
        }

        $overtimeCount = max(0, (int)($game->get('ot') ?? 0));
        foreach (array_keys($validFields) as $field) {
            if (preg_match('/^overtime_(\d+)_/', $field, $matches) === 1) {
                $overtimeCount = max($overtimeCount, (int)$matches[1]);
            }
        }
        if ($overtimeCount > 0) {
            $game->set('ot', (string)$overtimeCount);
        }

        $gameData = [];
        if (is_numeric($teamRuns) && is_numeric($opponentRuns)) {
            $gameData = $this->gameService->calculateWinLoss([
                'pts_mur' => (string)(int)$teamRuns,
                'pts_opp' => (string)(int)$opponentRuns,
            ]);
            $game = $gamesTable->patchEntity($game, $gameData);
        }

        if (!$gamesTable->save($game)) {
            return ['The game attendance or score could not be saved.'];
        }
        if ($validFields !== []) {
            try {
                $this->gameService->saveGameEavFromRequest($gameId, $validFields);
            } catch (Throwable) {
                return ['The inning scores or officials could not be saved.'];
            }
            $savedAttributes = $this->fetchTable('GameEav')->getAttributesForGame($gameId);
            foreach ($validFields as $field => $value) {
                if (($savedAttributes[$field] ?? null) !== $value) {
                    return ['The inning scores or officials could not be saved.'];
                }
            }
        }
        if ($unplayedFields !== []) {
            $gameEavTable = $this->fetchTable('GameEav');
            foreach ($unplayedFields as $field) {
                $attribute = $gameEavTable->find()
                    ->where(['game_id' => $gameId, 'key' => $field])
                    ->first();
                if ($attribute !== null && !$gameEavTable->delete($attribute)) {
                    return ['An unplayed inning score could not be cleared.'];
                }
                if ($gameEavTable->exists(['game_id' => $gameId, 'key' => $field])) {
                    return ['An unplayed inning score could not be cleared.'];
                }
            }
        }

        return [];
    }

    /**
     * @param \App\Model\Entity\Game $game Game entity.
     * @return int Sport regulation period count.
     */
    private function getDefaultPeriods(Game $game): int
    {
        $team = $game->team_season?->team;
        if ($team === null) {
            return 2;
        }
        $context = new TeamSportContextService($this->sportConfigService);
        $context->attachSportContextToTeam($team);
        $sportId = $context->resolveSportIdFromTeam($team);
        if ($sportId === null) {
            return 2;
        }

        return (int)$this->sportConfigService->getPeriodConfig($sportId)['default'];
    }
}
