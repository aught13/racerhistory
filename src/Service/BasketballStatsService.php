<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Game;
use App\Model\Entity\StatBasketGameBox;
use App\Model\Entity\StatBasketGamePerson;
use App\Model\Entity\StatBasketSeasonPerson;
use App\Model\Entity\Team;
use App\Model\Entity\TeamSeason;
use Burzum\CakeServiceLayer\Service\ServiceAwareTrait;
use Cake\Collection\CollectionInterface;
use Cake\ORM\Entity;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * BasketballStatsService
 *
 * Core basketball domain service shared by public views, search/reporting
 * flows, and higher-level basketball services.
 *
 * Human-readable role:
 * This service owns reusable basketball-specific stat loading and stat-total
 * mutation logic. It provides the read-oriented queries used to render game,
 * season, and player basketball pages, along with the lower-level season-total
 * update operations that other services can compose.
 *
 * Agent-friendly guidance:
 * - Use this service for shared basketball domain logic and public/read-heavy
 *   stat retrieval.
 * - Do not add admin controller orchestration here; that belongs in
 *   BasketballStatsAdminService.
 * - Protected helper methods in this class may still support subclasses that
 *   orchestrate basketball-specific workflows.
 */
class BasketballStatsService
{
    use LocatorAwareTrait;
    use ServiceAwareTrait;

    protected TeamSportContextService $teamSportContextService;
    private BasketballAdvancedStatsService $advancedStatsService;

    /**
     * @param \App\Service\TeamSportContextService|null $teamSportContextService Team sport context helper
     * @param \App\Service\BasketballAdvancedStatsService|null $advancedStatsService Advanced basketball stats calculator.
     */
    public function __construct(
        ?TeamSportContextService $teamSportContextService = null,
        ?BasketballAdvancedStatsService $advancedStatsService = null,
    ) {
        $this->teamSportContextService = $teamSportContextService ?? new TeamSportContextService();
        $this->advancedStatsService = $advancedStatsService ?? new BasketballAdvancedStatsService();
    }

    /**
     * Apply the shared public team scope without replacing a report-local team filter.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Stats query.
     * @param array<string,mixed> $filters Search filters.
     * @param string $teamField Team identifier field in the query.
     * @return void
     */
    private function applyPublicTeamScope(SelectQuery $query, array $filters, string $teamField): void
    {
        $teamId = (int)($filters['public_team_id'] ?? 0);
        if ($teamId > 0) {
            $query->where([$teamField => $teamId]);
        }
    }

    /**
     * Get basketball game statistics for display in game view
     *
     * Loads all basketball-specific statistics (box scores, player stats, etc.)
     * for display in the game view template. This centralizes all sport-specific
     * data loading outside of the GamesController.
     *
     * @param int $gameId Game ID
     * @return array|null Array with keys: teamBoxStats, opponentBoxStats, teamPeriodStats,
     *                     opponentPeriodStats, playerStats, opponentPlayerStats,
     *                     teamTeamStats, opponentTeamStats, hasPeriodStats
     *                     Returns null if not a basketball game
     */
    public function getGameStats(int $gameId): ?array
    {
        /** @var \App\Model\Table\GamesTable $gamesTable */
        $gamesTable = $this->fetchTable('Games');

        /** @var \App\Model\Entity\Game $game */
        $game = $gamesTable->find()
            ->contain([
                'TeamSeason' => ['Teams', 'Seasons'],
                'GameTypes',
                'Opponents',
                'Sites' => ['Places'],
                'Places',
            ])
            ->where(['Games.id' => $gameId])
            ->first();

        if (!$game || !$game->team_season || !$game->team_season->team) {
            return null;
        }

        $this->teamSportContextService->attachSportContextToTeam($game->team_season->team);
        $sportName = strtolower((string)$this->teamSportContextService->resolveSportNameFromTeam(
            $game->team_season->team,
        ));
        if ($sportName !== 'basketball') {
            return null;
        }

        // Initialize stat variables
        $teamBoxStats = [];
        $opponentBoxStats = [];
        $teamPeriodStats = [];
        $opponentPeriodStats = [];
        $playerStats = [];
        $opponentPlayerStats = [];
        $teamTeamStats = null;
        $opponentTeamStats = null;
        $hasPeriodStats = false;

        // Load box score stats if available using flexible final markers
        /** @var \App\Model\Table\StatBasketGameBoxTable $boxTable */
        $boxTable = $this->fetchTable('StatBasketGameBox');
        $finalMarkers = ['Z', 'F', 'FINAL'];

        // Load team final stats (any recognized final marker, opponent_id 0)
        $teamBox = $boxTable->find()
            ->where([
                'game_id' => $gameId,
                'opponent_id' => 0,
                'period IN' => $finalMarkers,
            ])
            ->first();
        if (!$teamBox) {
            // Fallback: if data was stored without opponent_id = 0, attempt with actual opponent id
            $teamBox = $boxTable->find()
                ->where([
                    'game_id' => $gameId,
                    'opponent_id' => $game->opponent_id ?? 0,
                    'period IN' => $finalMarkers,
                ])
                ->first();
        }
        if ($teamBox) {
            $teamBoxStats = $teamBox->toArray();
        }

        // Load opponent final stats (recognized final marker, opponent id)
        $opponentId = $game->opponent_id ?? 0;
        $opponentBox = $boxTable->find()
            ->where([
                'game_id' => $gameId,
                'opponent_id' => $opponentId,
                'period IN' => $finalMarkers,
            ])
            ->first();
        if ($opponentBox) {
            $opponentBoxStats = $opponentBox->toArray();
        }

        // Load period stats excluding finals
        $periodStatsData = $boxTable->find()
            ->where([
                'game_id' => $gameId,
                'period NOT IN' => $finalMarkers,
            ])
            ->orderBy(['period' => 'ASC'])
            ->all();

        foreach ($periodStatsData as $periodStat) {
            if (!($periodStat instanceof StatBasketGameBox)) {
                continue;
            }
            if ($periodStat->opponent_id == 0) {
                $teamPeriodStats[$periodStat->period] = $periodStat->toArray();
            } elseif ($periodStat->opponent_id == $opponentId) {
                $opponentPeriodStats[$periodStat->period] = $periodStat->toArray();
            }
        }

        $hasPeriodStats = $periodStatsData->count() > 0;

        // Load player stats (period Z final stats)
        /** @var \App\Model\Table\StatBasketGamePersonTable $personTable */
        $personTable = $this->fetchTable('StatBasketGamePerson');
        $playerStats = $personTable->find()
            ->contain(['TeamSeasonRosters' => ['Persons', 'TeamSeasons']])
            ->where(['StatBasketGamePerson.game_id' => $gameId, 'StatBasketGamePerson.period' => 'Z'])
            ->orderBy(function ($exp, $query) {
                return [
                    $query->newExpr('COALESCE(StatBasketGamePerson.GS, 0) DESC'),
                    $query->newExpr('COALESCE(StatBasketGamePerson.MIN, 0) DESC'),
                    'StatBasketGamePerson.PTS' => 'DESC',
                ];
            })
            ->all();

        // Load opponent player stats (period Z final stats)
        /** @var \App\Model\Table\StatBasketGameOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBasketGameOpponent');
        $opponentPlayerStats = $opponentTable->find()
            ->where(['StatBasketGameOpponent.game_id' => $gameId])
            ->orderBy(['StatBasketGameOpponent.name' => 'ASC'])
            ->all();

        // Load team stats (Dead Ball rebounds, Fouls Drawn, Team Turnovers) for period Z
        /** @var \App\Model\Table\StatBasketGameTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBasketGameTeam');

        $teamTeamStats = $teamTable->find()
            ->where(['StatBasketGameTeam.game_id' => $gameId, 'StatBasketGameTeam.opp' => 0])
            ->first();

        $opponentTeamStats = $teamTable->find()
            ->where(['StatBasketGameTeam.game_id' => $gameId, 'StatBasketGameTeam.opp' => 1])
            ->first();

        $this->advancedStatsService->enrichPlayers($playerStats, $teamBoxStats, $opponentBoxStats);
        $this->advancedStatsService->enrichPlayers($opponentPlayerStats, $opponentBoxStats, $teamBoxStats);
        if ($teamBoxStats !== []) {
            $teamBoxStats['advanced_stats'] = $this->advancedStatsService->calculateTeamSummary(
                $teamBoxStats,
                $opponentBoxStats,
            );
        }
        if ($opponentBoxStats !== []) {
            $opponentBoxStats['advanced_stats'] = $this->advancedStatsService->calculateTeamSummary(
                $opponentBoxStats,
                $teamBoxStats,
            );
        }

        return compact(
            'teamBoxStats',
            'opponentBoxStats',
            'teamPeriodStats',
            'opponentPeriodStats',
            'playerStats',
            'opponentPlayerStats',
            'teamTeamStats',
            'opponentTeamStats',
            'hasPeriodStats',
        );
    }

    /**
     * Get basketball season statistics for display in team season view
     *
     * Loads all basketball-specific statistics for a team season.
     *
     * @param int $teamSeasonId Team Season ID
     * @return array|null Array with keys: playerStats, teamStats, opponentStats
     *                     Returns null if not a basketball season
     */
    public function getSeasonStats(int $teamSeasonId): ?array
    {
        /** @var \App\Model\Table\TeamSeasonsTable $teamSeasonsTable */
        $teamSeasonsTable = $this->fetchTable('TeamSeasons');

        $teamSeason = $teamSeasonsTable->find()
            ->contain(['Teams'])
            ->where(['TeamSeasons.id' => $teamSeasonId])
            ->first();

        if (!($teamSeason instanceof TeamSeason) || !$teamSeason->team) {
            return null;
        }

        $this->teamSportContextService->attachSportContextToTeam($teamSeason->team);
        $sportName = strtolower((string)$this->teamSportContextService->resolveSportNameFromTeam($teamSeason->team));
        if ($sportName !== 'basketball') {
            return null;
        }

        // Load player stats
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $personTable */
        $personTable = $this->fetchTable('StatBasketSeasonPerson');
        $playerStats = $personTable->find()
            ->contain(['TeamSeasonRosters' => ['Persons']])
            ->where(['TeamSeasonRosters.team_season_id' => $teamSeasonId])
            ->all();

        // Load team stats
        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBasketSeasonTeam');
        $teamStats = $teamTable->find()
            ->where(['team_season_id' => $teamSeasonId])
            ->first();

        // Load opponent stats
        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBasketSeasonOpponent');
        $opponentStats = $opponentTable->find()
            ->where(['team_season_id' => $teamSeasonId])
            ->first();

        $this->advancedStatsService->enrichPlayers(
            $playerStats,
            $teamStats ?? [],
            $opponentStats ?? [],
        );
        if ($teamStats instanceof Entity) {
            $teamStats->set(
                'advanced_stats',
                $this->advancedStatsService->calculateTeamSummary($teamStats, $opponentStats ?? []),
            );
        }

        return compact('playerStats', 'teamStats', 'opponentStats');
    }

    /**
     * Determine which season stats columns have data and should be displayed.
     *
     * @param \Cake\Collection\CollectionInterface|array|null $playerStats Player stat rows
     * @param object|null $teamStats Team totals
     * @param object|null $opponentStats Opponent totals
     * @return array<string, string>
     */
    public function getSeasonStatColumns(
        CollectionInterface|array|null $playerStats,
        ?object $teamStats,
        ?object $opponentStats,
    ): array {
        $allColumns = [
            'GP' => 'GP',
            'GS' => 'GS',
            'MIN' => 'MIN',
            'FGM' => 'FGM',
            'FGA' => 'FGA',
            'TPM' => '3PM',
            'TPA' => '3PA',
            'FTM' => 'FTM',
            'FTA' => 'FTA',
            'ORB' => 'ORB',
            'DRB' => 'DRB',
            'RB' => 'RB',
            'AST' => 'AST',
            'STL' => 'STL',
            'BS' => 'BS',
            'TRN' => 'TRN',
            'PF' => 'PF',
            'PTS' => 'PTS',
        ];

        $visible = [];
        foreach ($allColumns as $key => $label) {
            if ($this->columnHasData($key, $playerStats, $teamStats, $opponentStats)) {
                $visible[$key] = $label;
            }
        }

        return $visible;
    }

    /**
     * Determine whether a column has visible data.
     *
     * @param string $key Column key
     * @param \Cake\Collection\CollectionInterface|array|null $playerStats Player stats
     * @param object|null $teamStats Team totals
     * @param object|null $opponentStats Opponent totals
     * @return bool
     */
    protected function columnHasData(
        string $key,
        CollectionInterface|array|null $playerStats,
        ?object $teamStats,
        ?object $opponentStats,
    ): bool {
        if ($playerStats) {
            foreach ($playerStats as $stat) {
                if (!empty($stat->$key)) {
                    return true;
                }
            }
        }

        if ($teamStats && !empty($teamStats->$key)) {
            return true;
        }

        if ($opponentStats && !empty($opponentStats->$key)) {
            return true;
        }

        return false;
    }

    /**
     * Initialize basketball stats array with zero values
     *
     * @param string $type Stat type ('player', 'team', 'opponent')
     * @return array<string, int> Zeroed stats array
     */
    public function initializeStats(string $type = 'player'): array
    {
        // Standard player stat fields
        if ($type === 'player') {
            return [
                'GP' => 0,
                'GS' => 0,
                'MIN' => 0,
                'FGM' => 0,
                'FGA' => 0,
                'TPM' => 0,
                'TPA' => 0,
                'FTM' => 0,
                'FTA' => 0,
                'ORB' => 0,
                'DRB' => 0,
                'RB' => 0,
                'AST' => 0,
                'STL' => 0,
                'BS' => 0,
                'TRN' => 0,
                'PF' => 0,
                'TF' => 0,
                'PTS' => 0,
            ];
        }

        // Team/opponent stats would be similar but might have additional fields
        return [];
    }

    /**
     * Add season stats to career totals
     *
     * Sums all numeric basketball stat fields from season stats into career totals.
     *
     * @param array<string, int> $totals Career totals array (modified by reference)
     * @param \App\Model\Entity\StatBasketSeasonPerson $seasonStats Season stats entity
     * @return void
     */
    public function addSeasonStats(array &$totals, StatBasketSeasonPerson $seasonStats): void
    {
        $fields = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
                   'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS'];

        foreach ($fields as $field) {
            $value = $seasonStats->$field ?? 0;
            $totals[$field] += is_numeric($value) ? (int)$value : 0;
        }
    }

    /**
     * Get a person's basketball season statistics by team season roster id
     *
     * @param int $teamSeasonRosterId Team season roster ID
     * @return \App\Model\Entity\StatBasketSeasonPerson|null
     */
    public function getPersonSeasonStats(int $teamSeasonRosterId): ?StatBasketSeasonPerson
    {
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $personTable */
        $personTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketSeasonPerson|null $row */
        $row = $personTable->find()
            ->contain(['TeamSeasonRosters'])
            ->where(['team_season_roster_id' => $teamSeasonRosterId])
            ->first();
        if (!$row instanceof StatBasketSeasonPerson) {
            return null;
        }

        $teamSeasonId = (int)($row->team_season_roster->team_season_id ?? 0);
        if ($teamSeasonId > 0) {
            /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamTable */
            $teamTable = $this->fetchTable('StatBasketSeasonTeam');
            $teamStats = $teamTable->find()
                ->where(['team_season_id' => $teamSeasonId])
                ->first();

            /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentTable */
            $opponentTable = $this->fetchTable('StatBasketSeasonOpponent');
            $opponentStats = $opponentTable->find()
                ->where(['team_season_id' => $teamSeasonId])
                ->first();

            $this->advancedStatsService->enrichPlayers(
                [$row],
                $teamStats ?? [],
                $opponentStats ?? [],
            );
        }

        return $row;
    }

    /**
     * Calculate advanced stats from player career totals and the seasons' combined team totals.
     *
     * @param array<string,int> $totals Aggregated player stats.
     * @param array<int,int> $teamSeasonIds Team-season IDs in the career.
     * @param array<int,string> $availableFields Player stat fields present in at least one season.
     * @return array<string,float|null>
     */
    public function getPlayerCareerAdvancedStats(
        array $totals,
        array $teamSeasonIds,
        array $availableFields,
    ): array {
        $availableFieldMap = array_fill_keys($availableFields, true);
        $careerPlayerTotals = [];
        foreach ($totals as $field => $value) {
            $careerPlayerTotals[$field] = isset($availableFieldMap[$field]) ? $value : null;
        }

        $teamSeasonIds = array_values(array_unique(array_filter(
            $teamSeasonIds,
            static fn(int $teamSeasonId): bool => $teamSeasonId > 0,
        )));
        if ($teamSeasonIds === []) {
            $careerPlayer = new Entity($careerPlayerTotals);
            $this->advancedStatsService->enrichPlayers([$careerPlayer], [], []);
            $advancedStats = $careerPlayer->get('advanced_stats');

            return is_array($advancedStats) ? $advancedStats : [];
        }

        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBasketSeasonTeam');
        $teamStats = $this->aggregateCareerTeamStats(
            $teamTable->find()->where(['team_season_id IN' => $teamSeasonIds])->all(),
        );

        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBasketSeasonOpponent');
        $opponentStats = $this->aggregateCareerTeamStats(
            $opponentTable->find()->where(['team_season_id IN' => $teamSeasonIds])->all(),
        );

        $careerPlayer = new Entity($careerPlayerTotals);
        $this->advancedStatsService->enrichPlayers([$careerPlayer], $teamStats, $opponentStats);
        $advancedStats = $careerPlayer->get('advanced_stats');

        return is_array($advancedStats) ? $advancedStats : [];
    }

    /**
     * Sum season-level team or opponent totals for career rate calculations.
     *
     * @param iterable<\Cake\Datasource\EntityInterface> $seasonStats Season totals rows.
     * @return array<string,float>
     */
    private function aggregateCareerTeamStats(iterable $seasonStats): array
    {
        $fields = [
            'GP', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA', 'ORB', 'DRB',
            'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF', 'PTS',
        ];
        $totals = [];
        foreach ($seasonStats as $seasonStat) {
            if (!$seasonStat instanceof Entity) {
                continue;
            }
            foreach ($fields as $field) {
                $value = $seasonStat->get($field);
                if (is_numeric($value)) {
                    $totals[$field] = ($totals[$field] ?? 0.0) + (float)$value;
                }
            }
        }

        return $totals;
    }

    /**
     * Get a person's basketball game statistics grouped by game
     *
     * Returns an array of entries with 'game' (Game entity) and 'stats' (array of StatBasketGamePerson rows)
     * similar to the structure expected by the Persons view template.
     *
     * @param int $teamSeasonRosterId Team season roster ID
     * @return array<int, array{game: object, stats: array<int, object>}>
     */
    public function getPersonGameStats(int $teamSeasonRosterId): array
    {
        /** @var \App\Model\Table\StatBasketGamePersonTable $gpTable */
        $gpTable = $this->fetchTable('StatBasketGamePerson');

        $rows = $gpTable->find()
            ->contain(['Games' => ['Opponents']])
            ->where(['StatBasketGamePerson.team_season_roster_id' => $teamSeasonRosterId])
            ->orderBy(['StatBasketGamePerson.game_id' => 'ASC', 'StatBasketGamePerson.period' => 'ASC'])
            ->all();

        $grouped = [];
        foreach ($rows as $row) {
            if (!($row instanceof StatBasketGamePerson)) {
                continue;
            }
            $gameId = (int)$row->game_id;
            if (!isset($grouped[$gameId])) {
                $grouped[$gameId] = [
                    'game' => $row->game,
                    'stats' => [],
                ];
            }
            $grouped[$gameId]['stats'][] = $row;
        }

        /** @var array<int, array{game: object, stats: array<int, object>}> $result */
        $result = array_values($grouped);

        return $result;
    }

    /**
     * Add a single player's final (period Z) game stat into their season totals.
     *
     * @param \App\Model\Entity\StatBasketGamePerson $gameStat
     * @return bool
     */
    public function addGamePersonStatToSeasonTotals(StatBasketGamePerson $gameStat): bool
    {
        if (!$gameStat->team_season_roster_id || (string)$gameStat->period !== 'Z') {
            return false;
        }

        /** @var \App\Model\Table\StatBasketSeasonPersonTable $seasonTable */
        $seasonTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketSeasonPerson|null $seasonStat */
        $seasonStat = $seasonTable->find()
            ->where(['team_season_roster_id' => $gameStat->team_season_roster_id])
            ->first();

        if (!$seasonStat) {
            $seasonStat = $seasonTable->newEmptyEntity();
            $seasonStat->team_season_roster_id = $gameStat->team_season_roster_id;
        }

        $this->addSeasonPersonStatValues($seasonStat, $gameStat);

        return (bool)$seasonTable->save($seasonStat);
    }

    /**
     * Update season totals when a player's final game stat is edited.
     *
     * @param \App\Model\Entity\StatBasketGamePerson $original
     * @param \App\Model\Entity\StatBasketGamePerson $updated
     * @return bool
     */
    public function updateGamePersonStatSeasonTotals(
        StatBasketGamePerson $original,
        StatBasketGamePerson $updated,
    ): bool {
        if (!$updated->team_season_roster_id || (string)$updated->period !== 'Z') {
            return false;
        }

        /** @var \App\Model\Table\StatBasketSeasonPersonTable $seasonTable */
        $seasonTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketSeasonPerson|null $seasonStat */
        $seasonStat = $seasonTable->find()
            ->where(['team_season_roster_id' => $updated->team_season_roster_id])
            ->first();

        if (!$seasonStat) {
            return $this->addGamePersonStatToSeasonTotals($updated);
        }

        $this->subtractSeasonPersonStatValues($seasonStat, $original);
        $this->addSeasonPersonStatValues($seasonStat, $updated);

        return (bool)$seasonTable->save($seasonStat);
    }

    /**
     * Remove a player's game stat from their season totals.
     *
     * Subtracts the game stat values from the season totals record for the
     * given player. Only applies when period is 'Z' (final game stats).
     *
     * @param \App\Model\Entity\StatBasketGamePerson $gameStat The game stat to remove.
     * @return bool True on success, false if no season stat exists or not applicable.
     */
    public function removeGamePersonStatFromSeasonTotals(StatBasketGamePerson $gameStat): bool
    {
        if (!$gameStat->team_season_roster_id || (string)$gameStat->period !== 'Z') {
            return false;
        }

        /** @var \App\Model\Table\StatBasketSeasonPersonTable $seasonTable */
        $seasonTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketSeasonPerson|null $seasonStat */
        $seasonStat = $seasonTable->find()
            ->where(['team_season_roster_id' => $gameStat->team_season_roster_id])
            ->first();

        if (!$seasonStat) {
            return false;
        }

        $this->subtractSeasonPersonStatValues($seasonStat, $gameStat);

        return (bool)$seasonTable->save($seasonStat);
    }

    /**
     * Apply basketball team/opponent final box score (period Z) into season totals.
     *
     * @param \App\Model\Entity\Game $game
     * @param \App\Model\Entity\StatBasketGameBox $teamBox
     * @param \App\Model\Entity\StatBasketGameBox $opponentBox
     * @param \App\Model\Entity\StatBasketGameBox|null $originalTeamBox
     * @param \App\Model\Entity\StatBasketGameBox|null $originalOpponentBox
     * @return bool
     */
    public function applyGameBoxToSeasonTotals(
        Game $game,
        StatBasketGameBox $teamBox,
        StatBasketGameBox $opponentBox,
        ?StatBasketGameBox $originalTeamBox = null,
        ?StatBasketGameBox $originalOpponentBox = null,
    ): bool {
        if (!$game->team_season_id) {
            return false;
        }

        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamSeasonTable */
        $teamSeasonTable = $this->fetchTable('StatBasketSeasonTeam');
        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentSeasonTable */
        $opponentSeasonTable = $this->fetchTable('StatBasketSeasonOpponent');

        $sumFields = [
            'GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS',
            'TF', 'FD', 'BD', 'EB', 'PP', 'FB', 'BN', 'TIED', 'LC',
        ];

        $teamSeasonStat = $teamSeasonTable->find()
            ->where(['team_season_id' => $game->team_season_id])
            ->first();

        if (!$teamSeasonStat) {
            $teamSeasonStat = $teamSeasonTable->newEmptyEntity();
            $teamSeasonStat->team_season_id = $game->team_season_id;
        }

        if ($originalTeamBox) {
            foreach ($sumFields as $field) {
                $current = (int)($teamSeasonStat->get($field) ?? 0);
                $originalValue = (int)($originalTeamBox->get($field) ?? 0);
                if ($originalValue !== 0) {
                    $teamSeasonStat->set($field, max(0, $current - $originalValue));
                }
            }
        }
        foreach ($sumFields as $field) {
            $newValue = (int)($teamBox->get($field) ?? 0);
            if ($newValue !== 0) {
                $current = (int)($teamSeasonStat->get($field) ?? 0);
                $teamSeasonStat->set($field, $current + $newValue);
            }
        }

        $okTeam = (bool)$teamSeasonTable->save($teamSeasonStat);

        $opponentSeasonStat = $opponentSeasonTable->find()
            ->where(['team_season_id' => $game->team_season_id])
            ->first();

        if (!$opponentSeasonStat) {
            $opponentSeasonStat = $opponentSeasonTable->newEmptyEntity();
            $opponentSeasonStat->team_season_id = $game->team_season_id;
        }

        if ($originalOpponentBox) {
            foreach ($sumFields as $field) {
                $current = (int)($opponentSeasonStat->get($field) ?? 0);
                $originalValue = (int)($originalOpponentBox->get($field) ?? 0);
                if ($originalValue !== 0) {
                    $opponentSeasonStat->set($field, max(0, $current - $originalValue));
                }
            }
        }
        foreach ($sumFields as $field) {
            $newValue = (int)($opponentBox->get($field) ?? 0);
            if ($newValue !== 0) {
                $current = (int)($opponentSeasonStat->get($field) ?? 0);
                $opponentSeasonStat->set($field, $current + $newValue);
            }
        }

        $okOpponent = (bool)$opponentSeasonTable->save($opponentSeasonStat);

        return $okTeam && $okOpponent;
    }

    /**
     * Search player season stats with filters.
     *
     * @param array $filters Optional filters: season_id, team_id, sort, direction, limit
     * @return array<int, array{stat: object, person: object, teamSeason: object}>
     */
    public function searchPlayerSeasonStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $table */
        $table = $this->fetchTable('StatBasketSeasonPerson');

        $query = $table->find()
            ->contain([
                'TeamSeasonRosters' => [
                    'Persons',
                    'TeamSeasons' => ['Teams', 'Seasons'],
                ],
            ]);

        if (!empty($filters['season_id'])) {
            $query->where(['TeamSeasons.season_id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['TeamSeasons.team_id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'TeamSeasons.team_id');

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketSeasonPerson.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $roster = $stat->team_season_roster ?? null;
            if (!$roster) {
                continue;
            }
            $results[] = [
                'stat' => $stat,
                'person' => $roster->person ?? null,
                'teamSeason' => $roster->team_season ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichSeasonPlayerResults($results);
        }

        return $results;
    }

    /**
     * Search team season stats with filters.
     *
     * @param array $filters Optional filters: season_id, team_id, sort, direction, limit
     * @return array<int, array{stat: object, teamSeason: object}>
     */
    public function searchTeamSeasonStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketSeasonTeamTable $table */
        $table = $this->fetchTable('StatBasketSeasonTeam');

        $query = $table->find()
            ->contain(['TeamSeasons' => ['Teams', 'Seasons']]);

        if (!empty($filters['season_id'])) {
            $query->where(['TeamSeasons.season_id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['TeamSeasons.team_id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'TeamSeasons.team_id');

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['GP', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketSeasonTeam.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $results[] = [
                'stat' => $stat,
                'teamSeason' => $stat->team_season ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichTeamSeasonResults($results, false);
        }

        return $results;
    }

    /**
     * Search team season opponent stats with filters.
     *
     * @param array $filters Optional filters: season_id, team_id, sort, direction, limit
     * @return array<int, array{stat: object, teamSeason: object}>
     */
    public function searchTeamSeasonOpponentStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $table */
        $table = $this->fetchTable('StatBasketSeasonOpponent');

        $query = $table->find()
            ->contain(['TeamSeasons' => ['Teams', 'Seasons']]);

        if (!empty($filters['season_id'])) {
            $query->where(['TeamSeasons.season_id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['TeamSeasons.team_id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'TeamSeasons.team_id');

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['GP', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketSeasonOpponent.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $results[] = [
                'stat' => $stat,
                'teamSeason' => $stat->team_season ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichTeamSeasonResults($results, true);
        }

        return $results;
    }

    /**
     * Search player game stats with filters.
     *
     * @param array $filters Optional filters: season_id, team_id, game_id, sort, direction, limit
     * @return array<int, array{stat: object, person: object, game: object}>
     */
    public function searchPlayerGameStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketGamePersonTable $table */
        $table = $this->fetchTable('StatBasketGamePerson');

        $query = $table->find()
            ->contain([
                'TeamSeasonRosters' => [
                    'Persons',
                    'TeamSeasons' => ['Teams', 'Seasons'],
                ],
                'Games' => ['Opponents'],
            ])
            ->where(['StatBasketGamePerson.period' => 'Z']);

        if (!empty($filters['season_id'])) {
            $query->where(['TeamSeasons.season_id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['TeamSeasons.team_id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'TeamSeasons.team_id');
        if (!empty($filters['game_id'])) {
            $query->where(['StatBasketGamePerson.game_id' => (int)$filters['game_id']]);
        }

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketGamePerson.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $roster = $stat->team_season_roster ?? null;
            $results[] = [
                'stat' => $stat,
                'person' => $roster->person ?? null,
                'game' => $stat->game ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichGameSearchResults($results, true);
        }

        return $results;
    }

    /**
     * Search opponent player game stats with filters.
     *
     * @param array $filters Optional filters: season_id, team_id, game_id, sort, direction, limit
     * @return array<int, array{stat: object, game: object}>
     */
    public function searchOpponentPlayerGameStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketGameOpponentTable $table */
        $table = $this->fetchTable('StatBasketGameOpponent');

        $query = $table->find()
            ->contain(['Games' => ['Opponents', 'TeamSeason' => ['Teams', 'Seasons']]]);

        if (!empty($filters['season_id'])) {
            $query->where(['Seasons.id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['Teams.id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'Teams.id');
        if (!empty($filters['game_id'])) {
            $query->where(['StatBasketGameOpponent.game_id' => (int)$filters['game_id']]);
        }

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketGameOpponent.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $results[] = [
                'stat' => $stat,
                'game' => $stat->game ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichGameSearchResults($results, true, true);
        }

        return $results;
    }

    /**
     * Search team game box score stats (final totals per game).
     *
     * Returns the team's final box score rows (period in Z/F/FINAL, opponent_id = 0)
     * along with game and opponent info.
     *
     * @param array $filters Optional filters: season_id, team_id, game_id, sort, direction, limit
     * @return array<int, array{stat: object, game: object}>
     */
    public function searchTeamGameStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketGameBoxTable $table */
        $table = $this->fetchTable('StatBasketGameBox');

        $query = $table->find()
            ->contain(['Games' => ['Opponents', 'TeamSeason' => ['Teams', 'Seasons']]])
            ->where([
                'StatBasketGameBox.opponent_id' => 0,
                'StatBasketGameBox.period IN' => ['Z', 'F', 'FINAL'],
            ]);

        if (!empty($filters['season_id'])) {
            $query->where(['Seasons.id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['Teams.id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'Teams.id');
        if (!empty($filters['game_id'])) {
            $query->where(['StatBasketGameBox.game_id' => (int)$filters['game_id']]);
        }

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketGameBox.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $results[] = [
                'stat' => $stat,
                'game' => $stat->game ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichGameSearchResults($results);
        }

        return $results;
    }

    /**
     * Search opponent team game box score stats (final totals per game).
     *
     * Returns the opponent's final box score rows (period in Z/F/FINAL, opponent_id > 0)
     * along with game and opponent info.
     *
     * @param array $filters Optional filters: season_id, team_id, game_id, sort, direction, limit
     * @return array<int, array{stat: object, game: object}>
     */
    public function searchOpponentTeamGameStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketGameBoxTable $table */
        $table = $this->fetchTable('StatBasketGameBox');

        $query = $table->find()
            ->contain(['Games' => ['Opponents', 'TeamSeason' => ['Teams', 'Seasons']]])
            ->where([
                'StatBasketGameBox.opponent_id >' => 0,
                'StatBasketGameBox.period IN' => ['Z', 'F', 'FINAL'],
            ]);

        if (!empty($filters['season_id'])) {
            $query->where(['Seasons.id' => (int)$filters['season_id']]);
        }
        if (!empty($filters['team_id'])) {
            $query->where(['Teams.id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'Teams.id');
        if (!empty($filters['game_id'])) {
            $query->where(['StatBasketGameBox.game_id' => (int)$filters['game_id']]);
        }

        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = ['FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'PTS'];
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }
        $query->orderBy(["StatBasketGameBox.{$sort}" => $direction]);

        $limit = (int)($filters['limit'] ?? 50);
        if ($limit > 0) {
            $query->limit(min($limit, 5000));
        }

        $results = [];
        foreach ($query->all() as $stat) {
            $results[] = [
                'stat' => $stat,
                'game' => $stat->game ?? null,
            ];
        }
        if (!empty($filters['include_advanced'])) {
            $this->enrichGameSearchResults($results);
        }

        return $results;
    }

    /**
     * Build player career stats by aggregating all season records for a person.
     *
     * @param array $filters Optional filters: person_id (required for meaningful results), limit
     * @return array<int, array{person: object, totals: array, seasons: int, teams: array<int,string>, advanced_stats?:array<string,float|null>}>
     */
    public function searchPlayerCareerStats(array $filters = []): array
    {
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $table */
        $table = $this->fetchTable('StatBasketSeasonPerson');

        $query = $table->find()
            ->contain([
                'TeamSeasonRosters' => [
                    'Persons',
                    'TeamSeasons' => ['Teams', 'Seasons'],
                ],
            ])
            ->orderBy(['Seasons.start' => 'ASC']);

        if (!empty($filters['team_id'])) {
            $query->where(['TeamSeasons.team_id' => (int)$filters['team_id']]);
        }
        $this->applyPublicTeamScope($query, $filters, 'TeamSeasons.team_id');

        $rows = $query->all();

        // Group by person_id and aggregate
        $byPerson = [];
        foreach ($rows as $stat) {
            if (!($stat instanceof StatBasketSeasonPerson)) {
                continue;
            }
            $roster = $stat->team_season_roster ?? null;
            if (!$roster || !$roster->person) {
                continue;
            }
            $personId = (int)$roster->person->id;
            if (!isset($byPerson[$personId])) {
                $byPerson[$personId] = [
                    'person' => $roster->person,
                    'totals' => $this->initializeStats('player'),
                    'seasons' => 0,
                    'teamSeasonIds' => [],
                    'teams' => [],
                    'availableFields' => [],
                ];
            }
            $teamSeason = $roster->team_season ?? null;
            $teamSeasonId = (int)($teamSeason->id ?? 0);
            if ($teamSeasonId > 0) {
                $byPerson[$personId]['teamSeasonIds'][$teamSeasonId] = $teamSeasonId;
                $team = $teamSeason->team ?? null;
                $teamId = (int)($team->id ?? 0);
                if ($teamId > 0 && $team instanceof Team) {
                    $byPerson[$personId]['teams'][$teamId] = $team->getTeamDisplayName();
                }
            }
            foreach (array_keys($byPerson[$personId]['totals']) as $field) {
                if (is_numeric($stat->get($field))) {
                    $byPerson[$personId]['availableFields'][$field] = $field;
                }
            }
            $this->addSeasonStats($byPerson[$personId]['totals'], $stat);
            $byPerson[$personId]['seasons']++;
        }

        // Sort by requested stat
        $sort = $filters['sort'] ?? 'PTS';
        $direction = strtoupper($filters['direction'] ?? 'DESC');
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            $direction = 'DESC';
        }
        $allowedSorts = array_keys($this->initializeStats('player'));
        if (!in_array($sort, $allowedSorts, true)) {
            $sort = 'PTS';
        }

        usort($byPerson, function ($a, $b) use ($sort, $direction) {
            $va = $a['totals'][$sort] ?? 0;
            $vb = $b['totals'][$sort] ?? 0;

            return $direction === 'DESC' ? $vb <=> $va : $va <=> $vb;
        });

        $limit = (int)($filters['limit'] ?? 50);
        $results = $limit > 0 ? array_slice($byPerson, 0, min($limit, 5000)) : $byPerson;
        if (!empty($filters['include_advanced'])) {
            $this->enrichCareerResults($results);
        } else {
            foreach ($results as &$result) {
                $result['teams'] = array_values($result['teams']);
                unset($result['teamSeasonIds'], $result['availableFields']);
            }
            unset($result);
        }

        return $results;
    }

    /**
     * Attach advanced player metrics using each player's team-season totals.
     *
     * @param array<int,array<string,mixed>> $results Player-season search rows.
     * @return void
     */
    private function enrichSeasonPlayerResults(array $results): void
    {
        $playerRowsByTeamSeason = [];
        $teamSeasonIds = [];
        foreach ($results as $row) {
            $stat = $row['stat'] ?? null;
            $teamSeason = $row['teamSeason'] ?? null;
            $teamSeasonId = (int)($teamSeason->id ?? 0);
            if (!$stat instanceof Entity || $teamSeasonId <= 0) {
                continue;
            }

            $teamSeasonIds[$teamSeasonId] = $teamSeasonId;
            $playerRowsByTeamSeason[$teamSeasonId][] = $stat;
        }
        if ($teamSeasonIds === []) {
            return;
        }

        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBasketSeasonTeam');
        $teamStats = [];
        foreach ($teamTable->find()->where(['team_season_id IN' => array_values($teamSeasonIds)])->all() as $stat) {
            $teamStats[(int)$stat->get('team_season_id')] = $stat;
        }

        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBasketSeasonOpponent');
        $opponentStats = [];
        foreach ($opponentTable->find()->where(['team_season_id IN' => array_values($teamSeasonIds)])->all() as $stat) {
            $opponentStats[(int)$stat->get('team_season_id')] = $stat;
        }

        foreach ($playerRowsByTeamSeason as $teamSeasonId => $players) {
            $this->advancedStatsService->enrichPlayers(
                $players,
                $teamStats[$teamSeasonId] ?? [],
                $opponentStats[$teamSeasonId] ?? [],
            );
        }
    }

    /**
     * Attach advanced team summaries using matching season totals.
     *
     * @param array<int,array<string,mixed>> $results Team-season search rows.
     * @param bool $isOpponentRows Whether each result contains opponent totals.
     * @return void
     */
    private function enrichTeamSeasonResults(array $results, bool $isOpponentRows): void
    {
        $teamSeasonIds = [];
        foreach ($results as $row) {
            $teamSeason = $row['teamSeason'] ?? null;
            $teamSeasonId = is_object($teamSeason) ? (int)($teamSeason->id ?? 0) : 0;
            if ($teamSeasonId > 0) {
                $teamSeasonIds[$teamSeasonId] = $teamSeasonId;
            }
        }
        if ($teamSeasonIds === []) {
            return;
        }

        if ($isOpponentRows) {
            /** @var \App\Model\Table\StatBasketSeasonTeamTable $otherTable */
            $otherTable = $this->fetchTable('StatBasketSeasonTeam');
        } else {
            /** @var \App\Model\Table\StatBasketSeasonOpponentTable $otherTable */
            $otherTable = $this->fetchTable('StatBasketSeasonOpponent');
        }
        $otherStatsByTeamSeason = [];
        foreach (
            $otherTable->find()
                ->where(['team_season_id IN' => array_values($teamSeasonIds)])
                ->all() as $otherStat
        ) {
            $otherStatsByTeamSeason[(int)$otherStat->get('team_season_id')] = $otherStat;
        }

        foreach ($results as $row) {
            $stat = $row['stat'] ?? null;
            $teamSeason = $row['teamSeason'] ?? null;
            $teamSeasonId = is_object($teamSeason) ? (int)($teamSeason->id ?? 0) : 0;
            if (!$stat instanceof Entity || $teamSeasonId <= 0) {
                continue;
            }

            $teamStats = $isOpponentRows ? $otherStatsByTeamSeason[$teamSeasonId] ?? [] : $stat;
            $opponentStats = $isOpponentRows ? $stat : $otherStatsByTeamSeason[$teamSeasonId] ?? [];
            $stat->set(
                'advanced_stats',
                $this->advancedStatsService->calculateTeamSummary($teamStats, $opponentStats),
            );
        }
    }

    /**
     * Attach advanced player and team metrics using final game box scores.
     *
     * @param array<int,array<string,mixed>> $results Game-stat search rows.
     * @param bool $playerRows Whether result rows contain individual players.
     * @param bool $opponentPlayerRows Whether players are on the opponent side.
     * @return void
     */
    private function enrichGameSearchResults(
        array $results,
        bool $playerRows = false,
        bool $opponentPlayerRows = false,
    ): void {
        $gameIds = [];
        $playersByGame = [];
        foreach ($results as $row) {
            $game = $row['game'] ?? null;
            $gameId = is_object($game) ? (int)($game->id ?? 0) : 0;
            if ($gameId <= 0) {
                continue;
            }
            $gameIds[$gameId] = $gameId;
            $stat = $row['stat'] ?? null;
            if ($playerRows && $stat instanceof Entity) {
                $playersByGame[$gameId][] = $stat;
            }
        }
        if ($gameIds === []) {
            return;
        }

        $gameBoxStats = $this->getFinalGameBoxStats(array_values($gameIds));
        if ($playerRows) {
            foreach ($playersByGame as $gameId => $players) {
                $boxes = $gameBoxStats[$gameId] ?? ['team' => [], 'opponent' => []];
                $team = $opponentPlayerRows ? $boxes['opponent'] : $boxes['team'];
                $opponent = $opponentPlayerRows ? $boxes['team'] : $boxes['opponent'];
                $this->advancedStatsService->enrichPlayers($players, $team, $opponent);
            }

            return;
        }

        foreach ($results as $row) {
            $stat = $row['stat'] ?? null;
            $game = $row['game'] ?? null;
            $gameId = is_object($game) ? (int)($game->id ?? 0) : 0;
            if (!$stat instanceof Entity || $gameId <= 0) {
                continue;
            }

            $boxes = $gameBoxStats[$gameId] ?? ['team' => [], 'opponent' => []];
            $isOpponent = (int)$stat->get('opponent_id') > 0;
            $team = $isOpponent ? $boxes['opponent'] : $boxes['team'];
            $opponent = $isOpponent ? $boxes['team'] : $boxes['opponent'];
            $teamStats = $team instanceof Entity ? $team->toArray() : $team;
            $opponentStats = $opponent instanceof Entity ? $opponent->toArray() : $opponent;
            if (!is_numeric($teamStats['GP'] ?? null)) {
                $teamStats['GP'] = 1;
            }
            if (!is_numeric($opponentStats['GP'] ?? null)) {
                $opponentStats['GP'] = 1;
            }
            $stat->set(
                'advanced_stats',
                $this->advancedStatsService->calculateTeamSummary($teamStats, $opponentStats),
            );
        }
    }

    /**
     * Load and orient final game box scores by game and side.
     *
     * @param array<int,int> $gameIds Game IDs.
     * @return array<int,array{team:array<string,mixed>|\App\Model\Entity\StatBasketGameBox,opponent:array<string,mixed>|\App\Model\Entity\StatBasketGameBox}>
     */
    private function getFinalGameBoxStats(array $gameIds): array
    {
        /** @var \App\Model\Table\StatBasketGameBoxTable $boxTable */
        $boxTable = $this->fetchTable('StatBasketGameBox');
        $boxes = [];
        $priorities = [];
        foreach (
            $boxTable->find()
                ->where([
                    'game_id IN' => $gameIds,
                    'period IN' => ['Z', 'F', 'FINAL'],
                ])
                ->orderByAsc('id')
                ->all() as $stat
        ) {
            $gameId = (int)$stat->get('game_id');
            $side = (int)$stat->get('opponent_id') > 0 ? 'opponent' : 'team';
            $period = strtoupper((string)$stat->get('period'));
            $priority = match ($period) {
                'Z' => 0,
                'F' => 1,
                default => 2,
            };
            if (isset($priorities[$gameId][$side]) && $priorities[$gameId][$side] <= $priority) {
                continue;
            }

            $boxes[$gameId] ??= ['team' => [], 'opponent' => []];
            $boxes[$gameId][$side] = $stat;
            $priorities[$gameId][$side] = $priority;
        }

        return $boxes;
    }

    /**
     * Calculate advanced stats for aggregated career rows with shared season queries.
     *
     * @param array<int,array<string,mixed>> $results Career result rows.
     * @return void
     */
    private function enrichCareerResults(array &$results): void
    {
        $teamSeasonIds = [];
        foreach ($results as $row) {
            foreach ($row['teamSeasonIds'] ?? [] as $teamSeasonId) {
                $teamSeasonIds[(int)$teamSeasonId] = (int)$teamSeasonId;
            }
        }
        if ($teamSeasonIds === []) {
            foreach ($results as &$row) {
                $row['advanced_stats'] = [];
                $row['teams'] = array_values($row['teams'] ?? []);
                unset($row['teamSeasonIds'], $row['availableFields']);
            }
            unset($row);

            return;
        }

        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBasketSeasonTeam');
        $teamStatsBySeason = [];
        foreach ($teamTable->find()->where(['team_season_id IN' => array_values($teamSeasonIds)])->all() as $stat) {
            $teamStatsBySeason[(int)$stat->get('team_season_id')] = $stat;
        }

        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBasketSeasonOpponent');
        $opponentStatsBySeason = [];
        foreach ($opponentTable->find()->where(['team_season_id IN' => array_values($teamSeasonIds)])->all() as $stat) {
            $opponentStatsBySeason[(int)$stat->get('team_season_id')] = $stat;
        }

        foreach ($results as &$row) {
            $seasonIds = array_values($row['teamSeasonIds'] ?? []);
            $teamStats = $this->aggregateCareerTeamStats(array_filter(
                array_intersect_key($teamStatsBySeason, array_fill_keys($seasonIds, true)),
                static fn(mixed $stat): bool => $stat instanceof Entity,
            ));
            $opponentStats = $this->aggregateCareerTeamStats(array_filter(
                array_intersect_key($opponentStatsBySeason, array_fill_keys($seasonIds, true)),
                static fn(mixed $stat): bool => $stat instanceof Entity,
            ));
            $playerStats = $row['totals'];
            $availableFields = array_fill_keys($row['availableFields'] ?? [], true);
            foreach ($playerStats as $field => $value) {
                if (!isset($availableFields[$field])) {
                    $playerStats[$field] = null;
                }
            }

            $careerPlayer = new Entity($playerStats);
            $this->advancedStatsService->enrichPlayers([$careerPlayer], $teamStats, $opponentStats);
            $advancedStats = $careerPlayer->get('advanced_stats');
            $row['advanced_stats'] = is_array($advancedStats) ? $advancedStats : [];
            $row['teams'] = array_values($row['teams'] ?? []);
            unset($row['teamSeasonIds'], $row['availableFields']);
        }
        unset($row);
    }

    /**
     * Get filter options for basketball stats (seasons and teams).
     *
     * @return array{seasons: array, teams: array}
     */
    public function getFilterOptions(): array
    {
        $seasonsTable = $this->fetchTable('Seasons');
        $seasons = $seasonsTable->find()
            ->orderBy(['Seasons.start' => 'DESC'])
            ->all()
            ->combine('id', function ($s) {
                return ($s->start ?? '') . '-' . ($s->end ?? '');
            })
            ->toArray();

        $teamsTable = $this->fetchTable('Teams');
        $teamRows = $teamsTable->find()
            ->where($this->teamSportContextService->buildSportFilterConditions('basketball'))
            ->orderBy(['Teams.team_name' => 'ASC'])
            ->all()
            ->toArray();
        $teams = [];
        foreach ($teamRows as $team) {
            if ($team instanceof Team) {
                $teams[(int)$team->id] = $team->getTeamDisplayName();
            }
        }

        return compact('seasons', 'teams');
    }

    /**
     * Return ordered DataTables cell values for a player season stat record.
     *
     * @param object $stat
     * @return array<int, int>
     */
    public function getPlayerSeasonStatCells(object $stat): array
    {
        return [
            (int)($stat->GP ?? 0),
            (int)($stat->GS ?? 0),
            (int)($stat->MIN ?? 0),
            (int)($stat->FGM ?? 0),
            (int)($stat->FGA ?? 0),
            (int)($stat->TPM ?? 0),
            (int)($stat->TPA ?? 0),
            (int)($stat->FTM ?? 0),
            (int)($stat->FTA ?? 0),
            (int)($stat->ORB ?? 0),
            (int)($stat->DRB ?? 0),
            (int)($stat->RB ?? 0),
            (int)($stat->AST ?? 0),
            (int)($stat->STL ?? 0),
            (int)($stat->BS ?? 0),
            (int)($stat->TRN ?? 0),
            (int)($stat->PF ?? 0),
            (int)($stat->PTS ?? 0),
        ];
    }

    /**
     * Return ordered DataTables cell values for a team season stat record.
     *
     * @param object $stat
     * @return array<int, int>
     */
    public function getTeamSeasonStatCells(object $stat): array
    {
        return [
            (int)($stat->GP ?? 0),
            (int)($stat->MIN ?? 0),
            (int)($stat->FGM ?? 0),
            (int)($stat->FGA ?? 0),
            (int)($stat->TPM ?? 0),
            (int)($stat->TPA ?? 0),
            (int)($stat->FTM ?? 0),
            (int)($stat->FTA ?? 0),
            (int)($stat->ORB ?? 0),
            (int)($stat->DRB ?? 0),
            (int)($stat->RB ?? 0),
            (int)($stat->AST ?? 0),
            (int)($stat->STL ?? 0),
            (int)($stat->BS ?? 0),
            (int)($stat->TRN ?? 0),
            (int)($stat->PF ?? 0),
            (int)($stat->PTS ?? 0),
        ];
    }

    /**
     * Return ordered DataTables cell values for a player career totals array.
     *
     * @param array<string, int> $totals
     * @return array<int, int>
     */
    public function getPlayerCareerStatCells(array $totals): array
    {
        return [
            (int)($totals['GP'] ?? 0),
            (int)($totals['GS'] ?? 0),
            (int)($totals['MIN'] ?? 0),
            (int)($totals['FGM'] ?? 0),
            (int)($totals['FGA'] ?? 0),
            (int)($totals['TPM'] ?? 0),
            (int)($totals['TPA'] ?? 0),
            (int)($totals['FTM'] ?? 0),
            (int)($totals['FTA'] ?? 0),
            (int)($totals['ORB'] ?? 0),
            (int)($totals['DRB'] ?? 0),
            (int)($totals['RB'] ?? 0),
            (int)($totals['AST'] ?? 0),
            (int)($totals['STL'] ?? 0),
            (int)($totals['BS'] ?? 0),
            (int)($totals['TRN'] ?? 0),
            (int)($totals['PF'] ?? 0),
            (int)($totals['PTS'] ?? 0),
        ];
    }

    /**
     * Return ordered DataTables cell values for a player game stat record.
     *
     * @param object $stat
     * @return array<int, int>
     */
    public function getPlayerGameStatCells(object $stat): array
    {
        return $this->getPlayerSeasonStatCells($stat);
    }

    /**
     * Return ordered DataTables cell values for a team game box score stat.
     *
     * @param object $stat
     * @return array<int, int>
     */
    public function getTeamGameStatCells(object $stat): array
    {
        return [
            (int)($stat->FGM ?? 0),
            (int)($stat->FGA ?? 0),
            (int)($stat->TPM ?? 0),
            (int)($stat->TPA ?? 0),
            (int)($stat->FTM ?? 0),
            (int)($stat->FTA ?? 0),
            (int)($stat->ORB ?? 0),
            (int)($stat->DRB ?? 0),
            (int)($stat->RB ?? 0),
            (int)($stat->AST ?? 0),
            (int)($stat->STL ?? 0),
            (int)($stat->BS ?? 0),
            (int)($stat->TRN ?? 0),
            (int)($stat->PF ?? 0),
            (int)($stat->PTS ?? 0),
        ];
    }

    /**
     * Return the opponent player name from an opponent game stat record.
     *
     * @param object $stat
     * @return string Raw (unescaped) name or empty string if absent.
     */
    public function getOpponentPlayerName(object $stat): string
    {
        return (string)($stat->name ?? '');
    }

    /**
     * Return ordered DataTables cell values for an opponent game stat record.
     *
     * @param object $stat
     * @return array<int, int>
     */
    public function getOpponentPlayerGameStatCells(object $stat): array
    {
        return [
            (int)($stat->MIN ?? 0),
            (int)($stat->FGM ?? 0),
            (int)($stat->FGA ?? 0),
            (int)($stat->TPM ?? 0),
            (int)($stat->TPA ?? 0),
            (int)($stat->FTM ?? 0),
            (int)($stat->FTA ?? 0),
            (int)($stat->ORB ?? 0),
            (int)($stat->DRB ?? 0),
            (int)($stat->RB ?? 0),
            (int)($stat->AST ?? 0),
            (int)($stat->STL ?? 0),
            (int)($stat->BS ?? 0),
            (int)($stat->TRN ?? 0),
            (int)($stat->PF ?? 0),
            (int)($stat->PTS ?? 0),
        ];
    }

    /**
     * Get player season stats for the legacy season view.
     *
     * Returns an array of StatBasketSeasonPerson entities each exposing
     * a virtual `person` property for template compatibility.
     *
     * @param int $teamSeasonId
     * @return array
     */
    public function getSeasonPlayerStatsList(int $teamSeasonId): array
    {
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $table */
        $table = $this->fetchTable('StatBasketSeasonPerson');

        $stats = $table->find()
            ->contain(['TeamSeasonRosters' => ['Persons']])
            ->matching('TeamSeasonRosters.TeamSeasons', function ($q) use ($teamSeasonId) {
                return $q->where(['TeamSeasons.id' => $teamSeasonId]);
            })
            ->orderByDesc('StatBasketSeasonPerson.PTS')
            ->all()
            ->toArray();

        foreach ($stats as $stat) {
            if (!($stat instanceof StatBasketSeasonPerson)) {
                continue;
            }
            if ($stat->team_season_roster) {
                $stat->set('person', $stat->team_season_roster->person);
            }
        }

        return $stats;
    }

    /**
     * Add stat values from a game stat into a season stat entity.
     *
     * @param \App\Model\Entity\StatBasketSeasonPerson $seasonStat
     * @param \App\Model\Entity\StatBasketGamePerson $gameStat
     */
    private function addSeasonPersonStatValues(
        StatBasketSeasonPerson $seasonStat,
        StatBasketGamePerson $gameStat,
    ): void {
        $fields = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF'];

        foreach ($fields as $field) {
            $current = (int)($seasonStat->$field ?? 0);
            $add = (int)($gameStat->$field ?? 0);
            $seasonStat->$field = (string)($current + $add);
        }

        $currentPts = (int)($seasonStat->PTS ?? 0);
        $addPts = (int)($gameStat->PTS ?? 0);
        $seasonStat->PTS = $currentPts + $addPts;
    }

    /**
     * Subtract stat values from a season stat entity.
     *
     * @param \App\Model\Entity\StatBasketSeasonPerson $seasonStat
     * @param \App\Model\Entity\StatBasketGamePerson $gameStat
     * @return void
     */
    private function subtractSeasonPersonStatValues(
        StatBasketSeasonPerson $seasonStat,
        StatBasketGamePerson $gameStat,
    ): void {
        $fields = ['GP', 'GS', 'MIN', 'FGM', 'FGA', 'TPM', 'TPA', 'FTM', 'FTA',
            'ORB', 'DRB', 'RB', 'AST', 'STL', 'BS', 'TRN', 'PF', 'TF'];

        foreach ($fields as $field) {
            $current = (int)($seasonStat->$field ?? 0);
            $subtract = (int)($gameStat->$field ?? 0);
            $seasonStat->$field = (string)max(0, $current - $subtract);
        }

        $currentPts = (int)($seasonStat->PTS ?? 0);
        $subtractPts = (int)($gameStat->PTS ?? 0);
        $seasonStat->PTS = max(0, $currentPts - $subtractPts);
    }
}
