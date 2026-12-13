<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Game;
use App\Model\Entity\TeamSeason;
use Burzum\CakeServiceLayer\Service\ServiceAwareTrait;
use Cake\Collection\CollectionInterface;
use Cake\Datasource\EntityInterface;
use Cake\ORM\Locator\LocatorAwareTrait;

class BaseballSoftballStatsService
{
    use LocatorAwareTrait;
    use ServiceAwareTrait;

    protected TeamSportContextService $teamSportContextService;

    private SportConfigService $sportConfigService;

    private BaseballSoftballStatsFormatter $formatter;

    /**
     * @param \App\Service\TeamSportContextService|null $teamSportContextService Team sport context.
     * @param \App\Service\SportConfigService|null $sportConfigService Sport configuration.
     * @param \App\Service\BaseballSoftballStatsFormatter|null $formatter Stat formatter.
     */
    public function __construct(
        ?TeamSportContextService $teamSportContextService = null,
        ?SportConfigService $sportConfigService = null,
        ?BaseballSoftballStatsFormatter $formatter = null,
    ) {
        $this->sportConfigService = $sportConfigService ?? new SportConfigService();
        $this->teamSportContextService = $teamSportContextService
            ?? new TeamSportContextService($this->sportConfigService);
        $this->formatter = $formatter ?? new BaseballSoftballStatsFormatter();
    }

    /**
     * Load baseball or softball team totals for a game.
     *
     * @param int $gameId Game ID.
     * @return array<string,mixed>|null
     */
    public function getGameStats(int $gameId): ?array
    {
        $context = $this->getGameContext($gameId);
        if ($context === null) {
            return null;
        }

        /** @var \App\Model\Table\StatBaseballGameTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBaseballGameTeam');
        /** @var \App\Model\Table\StatBaseballGameOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBaseballGameOpponent');
        $teamStats = $teamTable->find()->where(['game_id' => $gameId])->first();
        $opponentStats = $opponentTable->find()->where(['game_id' => $gameId])->first();
        $this->addCalculatedValues($teamStats, $context['regulationInnings']);
        $this->addCalculatedValues($opponentStats, $context['regulationInnings']);

        return [
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'teamTeamStats' => $teamStats,
            'opponentTeamStats' => $opponentStats,
            'teamBoxStats' => [],
            'opponentBoxStats' => [],
            'teamPeriodStats' => [],
            'opponentPeriodStats' => [],
            'playerStats' => [],
            'opponentPlayerStats' => [],
            'hasPeriodStats' => false,
        ];
    }

    /**
     * Load baseball or softball season team and opponent totals.
     *
     * @param int $teamSeasonId Team season ID.
     * @return array{playerStats:array<int,mixed>,teamStats:object|null,opponentStats:object|null}|null
     */
    public function getSeasonStats(int $teamSeasonId): ?array
    {
        $context = $this->getTeamSeasonContext($teamSeasonId);
        if ($context === null) {
            return null;
        }

        /** @var \App\Model\Table\StatBaseballSeasonTeamTable $teamTable */
        $teamTable = $this->fetchTable('StatBaseballSeasonTeam');
        /** @var \App\Model\Table\StatBaseballSeasonOpponentTable $opponentTable */
        $opponentTable = $this->fetchTable('StatBaseballSeasonOpponent');
        $teamStats = $teamTable->find()->where(['team_season_id' => $teamSeasonId])->first();
        $opponentStats = $opponentTable->find()->where(['team_season_id' => $teamSeasonId])->first();
        $this->addCalculatedValues($teamStats, $context['regulationInnings']);
        $this->addCalculatedValues($opponentStats, $context['regulationInnings']);

        return compact('teamStats', 'opponentStats') + ['playerStats' => []];
    }

    /**
     * Return populated season columns, including derived baseball rates.
     *
     * @param \Cake\Collection\CollectionInterface|array|null $playerStats Unused player rows.
     * @param object|null $teamStats Team totals.
     * @param object|null $opponentStats Opponent totals.
     * @return array<string,string>
     */
    public function getSeasonStatColumns(
        CollectionInterface|array|null $playerStats,
        ?object $teamStats,
        ?object $opponentStats,
    ): array {
        $columns = [];
        foreach (BaseballSoftballStatFields::DISPLAY_GROUPS as $group) {
            foreach ($group as $field => $label) {
                if ($this->hasValue($teamStats, $field) || $this->hasValue($opponentStats, $field)) {
                    $columns[$field] = $label;
                }
            }
        }

        return $columns;
    }

    /**
     * @param int $gameId Game ID.
     * @return array{game:\App\Model\Entity\Game,sportId:int,regulationInnings:int}|null
     */
    protected function getGameContext(int $gameId): ?array
    {
        /** @var \App\Model\Table\GamesTable $gamesTable */
        $gamesTable = $this->fetchTable('Games');
        $game = $gamesTable->find()
            ->contain(['TeamSeason' => ['Teams'], 'Opponents'])
            ->where(['Games.id' => $gameId])
            ->first();

        if (!($game instanceof Game) || !($game->team_season instanceof TeamSeason) || !$game->team_season->team) {
            return null;
        }

        $this->teamSportContextService->attachSportContextToTeam($game->team_season->team);
        $sportId = $this->teamSportContextService->resolveSportIdFromTeam($game->team_season->team);
        if ($sportId === null || !$this->isSupportedSport($sportId)) {
            return null;
        }

        return [
            'game' => $game,
            'sportId' => $sportId,
            'regulationInnings' => $this->getRegulationInnings($sportId),
        ];
    }

    /**
     * @param int $teamSeasonId Team season ID.
     * @return array{sportId:int,regulationInnings:int}|null
     */
    protected function getTeamSeasonContext(int $teamSeasonId): ?array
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
        $sportId = $this->teamSportContextService->resolveSportIdFromTeam($teamSeason->team);
        if ($sportId === null || !$this->isSupportedSport($sportId)) {
            return null;
        }

        return [
            'sportId' => $sportId,
            'regulationInnings' => $this->getRegulationInnings($sportId),
        ];
    }

    /**
     * @param int $sportId Sport ID.
     * @return bool
     */
    protected function isSupportedSport(int $sportId): bool
    {
        return in_array($this->sportConfigService->getSportName($sportId), ['baseball', 'softball'], true);
    }

    /**
     * @param int $sportId Sport ID.
     * @return int
     */
    protected function getRegulationInnings(int $sportId): int
    {
        $periodConfig = $this->sportConfigService->getPeriodConfig($sportId);

        return max(1, (int)($periodConfig['default'] ?? 9));
    }

    /**
     * @param \Cake\Datasource\EntityInterface|null $stat Stats row.
     * @param int $regulationInnings Sport regulation length.
     * @return void
     */
    protected function addCalculatedValues(?EntityInterface $stat, int $regulationInnings): void
    {
        if ($stat === null) {
            return;
        }

        foreach ($this->formatter->withCalculatedValues($stat->toArray(), $regulationInnings) as $field => $value) {
            if (!array_key_exists($field, $stat->toArray()) || $field === 'IP') {
                $stat->set($field, $value);
            }
        }
    }

    /**
     * @param object|null $stat Stats row.
     * @param string $field Field name.
     * @return bool
     */
    private function hasValue(?object $stat, string $field): bool
    {
        if ($stat === null) {
            return false;
        }

        $value = $stat instanceof EntityInterface ? $stat->get($field) : ($stat->$field ?? null);

        return $value !== null && $value !== '';
    }
}
