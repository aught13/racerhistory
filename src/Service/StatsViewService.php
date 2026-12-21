<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Team;
use Cake\I18n\Date;
use Cake\Routing\Router;
use DateTimeInterface;

class StatsViewService
{
    private const PLAYER_ADVANCED_KEYS = [
        'PPG', '2PM', '2PA', 'FG%', '2P%', '3P%', 'FT%', 'FT/FGA', 'TS%', 'eFG%', '3PAr', 'FTr',
        'ORB%', 'DRB%', 'TRB%', 'AST%', 'STL%', 'BLK%', 'TOV%', 'USG%', 'PProd',
    ];

    private const TEAM_ADVANCED_KEYS = [
        'PPG', '2PM', '2PA', 'FG%', '2P%', '3P%', 'FT%', 'FT/FGA', 'TS%', 'eFG%', '3PAr', 'FTr',
        'ORB%', 'DRB%', 'TRB%', 'AST%', 'STL%', 'BLK%', 'TOV%', 'USG%',
    ];

    /**
     * Create the service with its statistics provider.
     *
     * @param \App\Service\StatsService $statsService The statistics service.
     */
    public function __construct(private StatsService $statsService)
    {
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function playerSeasonRows(
        array $results,
        int $sportId,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $stat = $row['stat'];
            $person = $row['person'] ?? null;
            $teamSeason = $row['teamSeason'] ?? null;
            $playerCell = $person
                ? $this->link(
                    $person->display ?? $person->label,
                    ['controller' => 'People', 'action' => 'view', $person->id],
                )
                : '-';
            $team = is_object($teamSeason) ? ($teamSeason->team ?? null) : null;

            $identity = [$playerCell];
            if ($includeTeam) {
                $identity[] = h($this->formatTeamDisplayName($team));
            }
            $identity[] = h(($teamSeason->season->start ?? '') . '-' . ($teamSeason->season->end ?? ''));
            $cells = $this->statsService->getPlayerSeasonStatCells($sportId, $stat);

            $rows[] = array_merge($identity, $this->playerCells($stat, $cells, $view));
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function teamSeasonRows(
        array $results,
        int $sportId,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $stat = $row['stat'];
            $teamSeason = $row['teamSeason'] ?? null;
            $seasonCell = $teamSeason
                ? $this->link(
                    ($teamSeason->season->start ?? '') . '-' . ($teamSeason->season->end ?? ''),
                    ['controller' => 'Seasons', 'action' => 'view', $teamSeason->id],
                )
                : '-';
            $team = is_object($teamSeason) ? ($teamSeason->team ?? null) : null;

            $identity = [];
            if ($includeTeam) {
                $identity[] = h($this->formatTeamDisplayName($team));
            }
            $identity[] = $seasonCell;
            $cells = $this->statsService->getTeamSeasonStatCells($sportId, $stat);

            $rows[] = array_merge($identity, $this->teamSeasonCells($stat, $cells, $view));
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function playerCareerRows(
        array $results,
        int $sportId,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $person = $row['person'] ?? null;
            $totals = $row['totals'];
            $seasons = $row['seasons'];
            $playerCell = $person
                ? $this->link(
                    $person->display ?? $person->label,
                    ['controller' => 'People', 'action' => 'view', $person->id],
                )
                : '-';
            $identity = [$playerCell];
            if ($includeTeam) {
                $teams = $row['teams'] ?? [];
                $identity[] = h(is_array($teams) && $teams !== [] ? implode(', ', $teams) : '-');
            }
            $identity[] = (int)$seasons;
            $cells = $this->statsService->getPlayerCareerStatCells($sportId, $totals);

            $rows[] = array_merge(
                $identity,
                $this->playerCareerCells($totals, $cells, $row['advanced_stats'] ?? [], $view),
            );
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function playerGameRows(
        array $results,
        int $sportId,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $stat = $row['stat'];
            $person = $row['person'] ?? null;
            $game = $row['game'] ?? null;
            $playerCell = $person
                ? $this->link(
                    $person->display ?? $person->label,
                    ['controller' => 'People', 'action' => 'view', $person->id],
                )
                : '-';
            $opponentCell = $game
                ? $this->link(
                    $game->opponent?->getDisplayName() ?? 'vs ???',
                    ['controller' => 'Games', 'action' => 'view', $game->id],
                )
                : '-';
            $identity = [$playerCell];
            if ($includeTeam) {
                $team = $game->team_season->team ?? null;
                $identity[] = h($this->formatTeamDisplayName($team));
            }
            $identity[] = $opponentCell;
            $identity[] = $this->gameDateCell($game->game_date ?? null);
            $cells = $this->statsService->getPlayerGameStatCells($sportId, $stat);

            $rows[] = array_merge($identity, $this->playerCells($stat, $cells, $view, true));
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $statType The requested team stat type.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function teamGameRows(
        array $results,
        int $sportId,
        string $statType,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $stat = $row['stat'];
            $game = $row['game'] ?? null;

            if ($statType === 'team-game') {
                $opponentText = ($game->team_season->team->abbr ?? '???') . ' Vs '
                    . ($game->opponent?->getDisplayName() ?? '???');
            } else {
                $opponentText = ($game->opponent?->getDisplayName() ?? '???') . ' Vs '
                    . ($game->team_season->team->abbr ?? '???');
            }

            $opponentCell = $game
                ? $this->link($opponentText, ['controller' => 'Games', 'action' => 'view', $game->id])
                : '-';
            $identity = [];
            if ($includeTeam) {
                $team = $game->team_season->team ?? null;
                $identity[] = h($this->formatTeamDisplayName($team));
            }
            $identity[] = $opponentCell;
            $identity[] = $this->gameDateCell($game->game_date ?? null);
            $cells = $this->statsService->getTeamGameStatCells($sportId, $stat);

            $rows[] = array_merge($identity, $this->teamGameCells($stat, $cells, $view));
        }

        return $rows;
    }

    /**
     * @param array<int,array<string,mixed>> $results
     * @param int $sportId The sport ID used to select stat fields.
     * @param string $view Stats view (totals, per_game, or advanced).
     * @param bool $includeTeam Whether to include the Team column.
     * @return array<int,array<int,mixed>>
     */
    public function opponentPlayerGameRows(
        array $results,
        int $sportId,
        string $view = 'totals',
        bool $includeTeam = true,
    ): array {
        $rows = [];
        foreach ($results as $row) {
            $stat = $row['stat'];
            $game = $row['game'] ?? null;
            $nameCell = h($this->statsService->getOpponentPlayerName($sportId, $stat)) ?: '-';
            $opponentCell = $game
                ? $this->link(
                    $game->opponent?->getDisplayName() ?? 'vs ???',
                    ['controller' => 'Games', 'action' => 'view', $game->id],
                )
                : '-';
            $identity = [$nameCell];
            if ($includeTeam) {
                $team = $game->team_season->team ?? null;
                $identity[] = h($this->formatTeamDisplayName($team));
            }
            $identity[] = $opponentCell;
            $identity[] = $this->gameDateCell($game->game_date ?? null);
            $cells = $this->statsService->getOpponentPlayerGameStatCells($sportId, $stat);

            $rows[] = array_merge($identity, $this->playerCells($stat, $cells, $view, true));
        }

        return $rows;
    }

    /**
     * Project player-stat cells for the requested totals, per-game, or advanced tab.
     *
     * @param object $stat Player stat entity.
     * @param array<int,int> $cells Existing totals cells.
     * @param string $view Selected view.
     * @param bool $singleGame Whether the source row is already one game's stats.
     * @return array<int,mixed>
     */
    private function playerCells(object $stat, array $cells, string $view, bool $singleGame = false): array
    {
        if ($view === 'per_game') {
            return $singleGame ? $cells : $this->perGameCells($cells);
        }
        if ($view !== 'advanced') {
            return $cells;
        }

        return array_merge(
            [
                $this->numericValue($stat, 'GP'),
                $this->numericValue($stat, 'GS'),
                $this->numericValue($stat, 'MIN'),
            ],
            $this->advancedStatCells($this->advancedStats($stat), self::PLAYER_ADVANCED_KEYS),
        );
    }

    /**
     * Project career player-stat cells for the requested view.
     *
     * @param array<string,int> $totals Career totals.
     * @param array<int,int> $cells Existing totals cells.
     * @param mixed $advancedStats Calculated advanced stats.
     * @param string $view Selected view.
     * @return array<int,mixed>
     */
    private function playerCareerCells(array $totals, array $cells, mixed $advancedStats, string $view): array
    {
        if ($view === 'per_game') {
            return $this->perGameCells($cells);
        }
        if ($view !== 'advanced') {
            return $cells;
        }

        $advanced = is_array($advancedStats) ? $advancedStats : [];

        return array_merge(
            [
                $this->numericValue($totals, 'GP'),
                $this->numericValue($totals, 'GS'),
                $this->numericValue($totals, 'MIN'),
            ],
            $this->advancedStatCells($advanced, self::PLAYER_ADVANCED_KEYS),
        );
    }

    /**
     * Project team-season cells for the requested view.
     *
     * @param object $stat Team or opponent season totals.
     * @param array<int,int> $cells Existing totals cells.
     * @param string $view Selected view.
     * @return array<int,mixed>
     */
    private function teamSeasonCells(object $stat, array $cells, string $view): array
    {
        if ($view === 'per_game') {
            return $this->perGameCells($cells);
        }
        if ($view !== 'advanced') {
            return $cells;
        }

        return array_merge(
            [
                $this->numericValue($stat, 'GP'),
                $this->numericValue($stat, 'MIN'),
            ],
            $this->advancedStatCells($this->advancedStats($stat), self::TEAM_ADVANCED_KEYS),
        );
    }

    /**
     * Project team-game cells for the requested view.
     *
     * @param object $stat Team or opponent game totals.
     * @param array<int,int> $cells Existing game cells.
     * @param string $view Selected view.
     * @return array<int,mixed>
     */
    private function teamGameCells(object $stat, array $cells, string $view): array
    {
        if ($view !== 'advanced') {
            return $cells;
        }

        return array_merge(
            [$this->numericValue($stat, 'MIN')],
            $this->advancedStatCells($this->advancedStats($stat), self::TEAM_ADVANCED_KEYS),
        );
    }

    /**
     * Divide per-game count and minutes cells by games played.
     *
     * @param array<int,int> $cells Totals cells with GP at index zero.
     * @return array<int,mixed>
     */
    private function perGameCells(array $cells): array
    {
        $games = $cells[0] ?? null;
        if (!is_numeric($games) || (float)$games <= 0) {
            return array_map(
                static fn(mixed $value, int $index): mixed => $index === 0 ? $value : null,
                $cells,
                array_keys($cells),
            );
        }

        return array_map(
            static fn(mixed $value, int $index): mixed => $index === 0
                ? $value
                : (is_numeric($value) ? round((float)$value / (float)$games, 1) : null),
            $cells,
            array_keys($cells),
        );
    }

    /**
     * Read advanced values and normalize display units.
     *
     * @param array<string,mixed> $advancedStats Calculated advanced stats.
     * @param list<string> $keys Ordered metric keys.
     * @return array<int,float|int|null>
     */
    private function advancedStatCells(array $advancedStats, array $keys): array
    {
        $cells = [];
        foreach ($keys as $key) {
            $value = $advancedStats[$key] ?? null;
            if (!is_numeric($value)) {
                $cells[] = null;
                continue;
            }

            $number = (float)$value;
            if (str_ends_with($key, '%')) {
                $cells[] = round($number * 100, 1);
            } elseif (in_array($key, ['PPG', 'PProd'], true)) {
                $cells[] = round($number, 1);
            } elseif (in_array($key, ['2PM', '2PA'], true)) {
                $cells[] = (int)round($number);
            } else {
                $cells[] = round($number, 3);
            }
        }

        return $cells;
    }

    /**
     * Read a numeric stat from an entity or totals array.
     *
     * @param object|array<string, mixed> $stats Stat source.
     * @param string $key Stat field.
     * @return float|null
     */
    private function numericValue(array|object $stats, string $key): ?float
    {
        if (is_array($stats)) {
            $value = $stats[$key] ?? null;
        } elseif (method_exists($stats, 'get')) {
            $value = $stats->get($key);
        } else {
            $value = $stats->{$key} ?? null;
        }

        return is_numeric($value) ? (float)$value : null;
    }

    /**
     * Read calculated advanced statistics from an entity or array.
     *
     * @param object|array<string, mixed> $stats Stat source.
     * @return array<string,mixed>
     */
    private function advancedStats(array|object $stats): array
    {
        if (is_array($stats)) {
            $advancedStats = $stats['advanced_stats'] ?? [];
        } elseif (method_exists($stats, 'get')) {
            $advancedStats = $stats->get('advanced_stats');
        } else {
            $advancedStats = $stats->advanced_stats ?? [];
        }

        return is_array($advancedStats) ? $advancedStats : [];
    }

    /**
     * Format the display name for a team-like value.
     *
     * @param mixed $team The team or team-like value.
     * @return string
     */
    private function formatTeamDisplayName(mixed $team): string
    {
        if ($team instanceof Team) {
            return $team->getTeamDisplayName();
        }

        return is_object($team) ? (string)($team->team_name ?? '-') : '-';
    }

    /**
     * Format a game date for display while preserving an ISO sort value.
     *
     * @param mixed $date The game date.
     * @return string
     */
    private function gameDateCell(mixed $date): string
    {
        if ($date instanceof Date || $date instanceof DateTimeInterface) {
            return '<time class="rh-game-date" datetime="' . h($date->format('Y-m-d')) . '">'
                . h($date->format('n/j/Y')) . '</time>';
        }

        return h((string)($date ?? '-'));
    }

    /**
     * Build an escaped HTML link for a view cell.
     *
     * @param string $text The link text.
     * @param array<int|string,mixed> $url The CakePHP URL parameters.
     * @return string
     */
    private function link(string $text, array $url): string
    {
        return '<a href="' . h(Router::url($url)) . '">' . h($text) . '</a>';
    }
}
