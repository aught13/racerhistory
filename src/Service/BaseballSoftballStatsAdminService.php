<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\Table;
use DomainException;
use InvalidArgumentException;
use Throwable;

class BaseballSoftballStatsAdminService extends BaseballSoftballStatsService
{
    private AdminDataScopeService $adminDataScopeService;

    private BaseballSoftballStatsFormatter $statsFormatter;

    /**
     * @param \App\Service\TeamSportContextService|null $teamSportContextService Team sport context.
     * @param \App\Service\SportConfigService|null $sportConfigService Sport configuration.
     * @param \App\Service\BaseballSoftballStatsFormatter|null $formatter Stat formatter.
     * @param \App\Service\AdminDataScopeService|null $adminDataScopeService Admin record scope.
     */
    public function __construct(
        ?TeamSportContextService $teamSportContextService = null,
        ?SportConfigService $sportConfigService = null,
        ?BaseballSoftballStatsFormatter $formatter = null,
        ?AdminDataScopeService $adminDataScopeService = null,
    ) {
        parent::__construct($teamSportContextService, $sportConfigService, $formatter);
        $this->statsFormatter = $formatter ?? new BaseballSoftballStatsFormatter();
        $this->adminDataScopeService = $adminDataScopeService ?? new AdminDataScopeService();
    }

    /**
     * Prepare game team/opponent totals for the admin edit form.
     *
     * @param int $gameId Game ID.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function getAdminGameTotalsEditData(int $gameId, mixed $identity = null): array
    {
        $this->assertCanAccessGame($identity, $gameId);
        $context = $this->getGameContext($gameId);
        if ($context === null) {
            throw new RecordNotFoundException('Game not found.');
        }

        [$teamStats, $opponentStats] = $this->getOrCreateGameStats($gameId);
        $this->addCalculatedValues($teamStats, $context['regulationInnings']);
        $this->addCalculatedValues($opponentStats, $context['regulationInnings']);

        return [
            'game' => $context['game'],
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'applyToSeasonTotals' => (bool)$teamStats->get('season_totals_applied')
                && (bool)$opponentStats->get('season_totals_applied'),
            'inputGroups' => BaseballSoftballStatFields::INPUT_GROUPS,
        ];
    }

    /**
     * Save game totals and optionally apply their contribution to season totals.
     *
     * @param int $gameId Game ID.
     * @param array<string,mixed> $data Submitted team/opponent totals.
     * @param mixed $identity Current authenticated identity.
     * @return array{success:bool,teamStats:\Cake\Datasource\EntityInterface,opponentStats:\Cake\Datasource\EntityInterface,errors:list<string>}
     */
    public function saveAdminGameTotals(int $gameId, array $data, mixed $identity = null): array
    {
        $this->assertCanAccessGame($identity, $gameId);
        $context = $this->getGameContext($gameId);
        if ($context === null) {
            throw new RecordNotFoundException('Game not found.');
        }

        try {
            $teamValues = $this->normalizeStatData((array)($data['team'] ?? []));
            $opponentValues = $this->normalizeStatData((array)($data['opponent'] ?? []));
        } catch (InvalidArgumentException $exception) {
            [$teamStats, $opponentStats] = $this->getOrCreateGameStats($gameId);

            return [
                'success' => false,
                'teamStats' => $teamStats,
                'opponentStats' => $opponentStats,
                'errors' => [$exception->getMessage()],
            ];
        }

        [$teamStats, $opponentStats] = $this->getOrCreateGameStats($gameId);
        $teamOriginal = $this->statSnapshot($teamStats);
        $opponentOriginal = $this->statSnapshot($opponentStats);
        $teamWasApplied = (bool)$teamStats->get('season_totals_applied');
        $opponentWasApplied = (bool)$opponentStats->get('season_totals_applied');
        $applyToSeasonTotals = !empty($data['apply_to_season_totals']);

        $teamStats = $this->patchGameStat($teamStats, $gameId, $teamValues, $applyToSeasonTotals);
        $opponentStats = $this->patchGameStat($opponentStats, $gameId, $opponentValues, $applyToSeasonTotals);

        $teamTable = $this->fetchTable('StatBaseballGameTeam');
        $opponentTable = $this->fetchTable('StatBaseballGameOpponent');
        $teamSeasonTable = $this->fetchTable('StatBaseballSeasonTeam');
        $opponentSeasonTable = $this->fetchTable('StatBaseballSeasonOpponent');
        $connection = $teamTable->getConnection();
        $connection->begin();

        try {
            if ($applyToSeasonTotals || $teamWasApplied || $opponentWasApplied) {
                $teamSeasonStats = $this->getOrCreateSeasonStat(
                    $teamSeasonTable,
                    (int)$context['game']->team_season_id,
                );
                $opponentSeasonStats = $this->getOrCreateSeasonStat(
                    $opponentSeasonTable,
                    (int)$context['game']->team_season_id,
                );
                $this->applySeasonContribution(
                    $teamSeasonStats,
                    $teamOriginal,
                    $this->statSnapshot($teamStats),
                    $teamWasApplied,
                    $applyToSeasonTotals,
                );
                $this->applySeasonContribution(
                    $opponentSeasonStats,
                    $opponentOriginal,
                    $this->statSnapshot($opponentStats),
                    $opponentWasApplied,
                    $applyToSeasonTotals,
                );

                if (!$teamSeasonTable->save($teamSeasonStats)) {
                    $connection->rollback();

                    return $this->failedSaveResult(
                        $teamStats,
                        $opponentStats,
                        'Team season totals could not be saved.',
                        $teamSeasonStats,
                    );
                }
                if (!$opponentSeasonTable->save($opponentSeasonStats)) {
                    $connection->rollback();

                    return $this->failedSaveResult(
                        $teamStats,
                        $opponentStats,
                        'Opponent season totals could not be saved.',
                        $opponentSeasonStats,
                    );
                }
            }

            if (!$teamTable->save($teamStats)) {
                $connection->rollback();

                return $this->failedSaveResult(
                    $teamStats,
                    $opponentStats,
                    'Team game totals could not be saved.',
                    $teamStats,
                );
            }
            if (!$opponentTable->save($opponentStats)) {
                $connection->rollback();

                return $this->failedSaveResult(
                    $teamStats,
                    $opponentStats,
                    'Opponent game totals could not be saved.',
                    $opponentStats,
                );
            }

            $connection->commit();
        } catch (DomainException $exception) {
            $connection->rollback();

            return [
                'success' => false,
                'teamStats' => $teamStats,
                'opponentStats' => $opponentStats,
                'errors' => [$exception->getMessage()],
            ];
        } catch (Throwable $exception) {
            $connection->rollback();
            throw $exception;
        }

        $this->addCalculatedValues($teamStats, $context['regulationInnings']);
        $this->addCalculatedValues($opponentStats, $context['regulationInnings']);

        return [
            'success' => true,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'errors' => [],
        ];
    }

    /**
     * Prepare manually managed season totals for editing.
     *
     * @param int $teamSeasonId Team season ID.
     * @param mixed $identity Current authenticated identity.
     * @return array<string,mixed>
     */
    public function getAdminSeasonTotalsEditData(int $teamSeasonId, mixed $identity = null): array
    {
        $this->assertCanAccessTeamSeason($identity, $teamSeasonId);
        $context = $this->getTeamSeasonContext($teamSeasonId);
        if ($context === null) {
            throw new RecordNotFoundException('Team season not found.');
        }

        /** @var \App\Model\Table\TeamSeasonsTable $teamSeasonsTable */
        $teamSeasonsTable = $this->fetchTable('TeamSeasons');
        /** @var \App\Model\Entity\TeamSeason $teamSeason */
        $teamSeason = $teamSeasonsTable->get($teamSeasonId, contain: ['Teams', 'Seasons']);
        $teamStats = $this->getOrCreateSeasonStat(
            $this->fetchTable('StatBaseballSeasonTeam'),
            $teamSeasonId,
        );
        $opponentStats = $this->getOrCreateSeasonStat(
            $this->fetchTable('StatBaseballSeasonOpponent'),
            $teamSeasonId,
        );
        $this->addCalculatedValues($teamStats, $context['regulationInnings']);
        $this->addCalculatedValues($opponentStats, $context['regulationInnings']);

        return [
            'teamSeason' => $teamSeason,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'inputGroups' => BaseballSoftballStatFields::seasonInputGroups(),
        ];
    }

    /**
     * Save manually entered team and opponent season totals.
     *
     * @param int $teamSeasonId Team season ID.
     * @param array<string,mixed> $data Submitted team/opponent totals.
     * @param mixed $identity Current authenticated identity.
     * @return array{success:bool,teamStats:\Cake\Datasource\EntityInterface,opponentStats:\Cake\Datasource\EntityInterface,errors:list<string>}
     */
    public function saveAdminSeasonTotals(int $teamSeasonId, array $data, mixed $identity = null): array
    {
        $this->assertCanAccessTeamSeason($identity, $teamSeasonId);
        if ($this->getTeamSeasonContext($teamSeasonId) === null) {
            throw new RecordNotFoundException('Team season not found.');
        }

        try {
            $teamValues = $this->normalizeStatData((array)($data['team'] ?? []), true);
            $opponentValues = $this->normalizeStatData((array)($data['opponent'] ?? []), true);
        } catch (InvalidArgumentException $exception) {
            return [
                'success' => false,
                'teamStats' => $this->getOrCreateSeasonStat(
                    $this->fetchTable('StatBaseballSeasonTeam'),
                    $teamSeasonId,
                ),
                'opponentStats' => $this->getOrCreateSeasonStat(
                    $this->fetchTable('StatBaseballSeasonOpponent'),
                    $teamSeasonId,
                ),
                'errors' => [$exception->getMessage()],
            ];
        }

        $teamTable = $this->fetchTable('StatBaseballSeasonTeam');
        $opponentTable = $this->fetchTable('StatBaseballSeasonOpponent');
        $teamStats = $this->getOrCreateSeasonStat($teamTable, $teamSeasonId);
        $opponentStats = $this->getOrCreateSeasonStat($opponentTable, $teamSeasonId);
        foreach ($teamValues as $field => $value) {
            $teamStats->set($field, $value);
        }
        foreach ($opponentValues as $field => $value) {
            $opponentStats->set($field, $value);
        }

        $connection = $teamTable->getConnection();
        $connection->begin();
        try {
            if (!$teamTable->save($teamStats)) {
                $connection->rollback();

                return $this->failedSaveResult(
                    $teamStats,
                    $opponentStats,
                    'Team season totals could not be saved.',
                    $teamStats,
                );
            }
            if (!$opponentTable->save($opponentStats)) {
                $connection->rollback();

                return $this->failedSaveResult(
                    $teamStats,
                    $opponentStats,
                    'Opponent season totals could not be saved.',
                    $opponentStats,
                );
            }
            $connection->commit();
        } catch (Throwable $exception) {
            $connection->rollback();
            throw $exception;
        }

        return [
            'success' => true,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'errors' => [],
        ];
    }

    /**
     * @param int $gameId Game ID.
     * @return array{\Cake\Datasource\EntityInterface,\Cake\Datasource\EntityInterface}
     */
    private function getOrCreateGameStats(int $gameId): array
    {
        $teamTable = $this->fetchTable('StatBaseballGameTeam');
        $opponentTable = $this->fetchTable('StatBaseballGameOpponent');
        $teamStats = $teamTable->find()->where(['game_id' => $gameId])->first();
        $opponentStats = $opponentTable->find()->where(['game_id' => $gameId])->first();

        if ($teamStats === null) {
            $teamStats = $teamTable->newEmptyEntity();
            $teamStats->set('game_id', $gameId);
            $teamStats->set('season_totals_applied', false);
            $teamStats->set('GP', 1);
        }
        if ($opponentStats === null) {
            $opponentStats = $opponentTable->newEmptyEntity();
            $opponentStats->set('game_id', $gameId);
            $opponentStats->set('season_totals_applied', false);
            $opponentStats->set('GP', 1);
        }

        return [$teamStats, $opponentStats];
    }

    /**
     * @param \Cake\ORM\Table $table Season table.
     * @param int $teamSeasonId Team season ID.
     * @return \Cake\Datasource\EntityInterface
     */
    private function getOrCreateSeasonStat(Table $table, int $teamSeasonId): EntityInterface
    {
        $stat = $table->find()->where(['team_season_id' => $teamSeasonId])->first();
        if ($stat !== null) {
            return $stat;
        }

        $stat = $table->newEmptyEntity();
        $stat->set('team_season_id', $teamSeasonId);

        return $stat;
    }

    /**
     * @param \Cake\Datasource\EntityInterface $stat Game stats row.
     * @param int $gameId Game ID.
     * @param array<string,mixed> $values Normalized submitted stats.
     * @param bool $applyToSeasonTotals Whether this game's contribution is applied.
     * @return \Cake\Datasource\EntityInterface
     */
    private function patchGameStat(
        EntityInterface $stat,
        int $gameId,
        array $values,
        bool $applyToSeasonTotals,
    ): EntityInterface {
        $stat->set('game_id', $gameId);
        $stat->set('GP', 1);
        $stat->set('season_totals_applied', $applyToSeasonTotals);
        foreach ($values as $field => $value) {
            $stat->set($field, $value);
        }

        return $stat;
    }

    /**
     * @param array<string,mixed> $data Posted fields.
     * @param bool $includeGamesPlayed Whether GP is accepted for manual season totals.
     * @return array<string,int|null>
     */
    private function normalizeStatData(array $data, bool $includeGamesPlayed = false): array
    {
        $values = [];
        foreach (BaseballSoftballStatFields::COLUMNS as $field) {
            if ($field === 'GP' && !$includeGamesPlayed) {
                continue;
            }

            $inputField = $field === 'IP_OUTS' ? 'IP' : $field;
            if (!array_key_exists($inputField, $data) && !array_key_exists($field, $data)) {
                continue;
            }
            $rawValue = $data[$inputField] ?? $data[$field] ?? null;

            if ($field === 'IP_OUTS') {
                $values[$field] = $this->statsFormatter->inningsToOuts($rawValue);
                continue;
            }
            if ($rawValue === null || trim((string)$rawValue) === '') {
                $values[$field] = null;
                continue;
            }
            if (preg_match('/^\d+$/', trim((string)$rawValue)) !== 1) {
                throw new InvalidArgumentException($field . ' must be a non-negative whole number.');
            }

            $values[$field] = (int)$rawValue;
        }

        return $values;
    }

    /**
     * Apply the difference between a game's old and new values to one season row.
     *
     * @param \Cake\Datasource\EntityInterface $seasonStats Season totals.
     * @param array<string,mixed> $oldStats Previous game values.
     * @param array<string,mixed> $newStats Submitted game values.
     * @param bool $oldWasApplied Previous inclusion state.
     * @param bool $newIsApplied New inclusion state.
     * @return void
     */
    private function applySeasonContribution(
        EntityInterface $seasonStats,
        array $oldStats,
        array $newStats,
        bool $oldWasApplied,
        bool $newIsApplied,
    ): void {
        foreach (BaseballSoftballStatFields::additiveFields() as $field) {
            $oldValue = $oldWasApplied ? $this->nullableInteger($oldStats[$field] ?? null) : null;
            $newValue = $newIsApplied ? $this->nullableInteger($newStats[$field] ?? null) : null;
            if ($oldValue === null && $newValue === null) {
                continue;
            }

            $currentValue = $this->nullableInteger($seasonStats->get($field));
            if ($oldValue !== null && ($currentValue === null || $currentValue < $oldValue)) {
                throw new DomainException(
                    'The existing season totals do not contain this game contribution. '
                    . 'Review the season totals before changing this game.',
                );
            }

            $nextValue = ($currentValue ?? 0) - ($oldValue ?? 0) + ($newValue ?? 0);
            if ($nextValue < 0) {
                throw new DomainException('The season totals would become negative for ' . $field . '.');
            }
            $seasonStats->set($field, $nextValue);
        }
    }

    /**
     * @param \Cake\Datasource\EntityInterface $stat Current game row.
     * @return array<string,mixed>
     */
    private function statSnapshot(EntityInterface $stat): array
    {
        $snapshot = [];
        foreach (BaseballSoftballStatFields::COLUMNS as $field) {
            $snapshot[$field] = $stat->get($field);
        }

        return $snapshot;
    }

    /**
     * @param mixed $value Raw integer value.
     * @return int|null
     */
    private function nullableInteger(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return is_numeric($value) ? (int)$value : null;
    }

    /**
     * @param mixed $identity Current authenticated identity.
     * @param int $gameId Game ID.
     * @return void
     */
    private function assertCanAccessGame(mixed $identity, int $gameId): void
    {
        if (!$this->adminDataScopeService->canAccessGame($identity, $gameId)) {
            throw new RecordNotFoundException('Game not found.');
        }
    }

    /**
     * @param mixed $identity Current authenticated identity.
     * @param int $teamSeasonId Team season ID.
     * @return void
     */
    private function assertCanAccessTeamSeason(mixed $identity, int $teamSeasonId): void
    {
        if (!$this->adminDataScopeService->canAccessTeamSeason($identity, $teamSeasonId)) {
            throw new RecordNotFoundException('Team season not found.');
        }
    }

    /**
     * @param \Cake\Datasource\EntityInterface $teamStats Team game or season totals.
     * @param \Cake\Datasource\EntityInterface $opponentStats Opponent totals.
     * @param string $message Error summary.
     * @param \Cake\Datasource\EntityInterface $failedEntity Entity with validation errors.
     * @return array{success:false,teamStats:\Cake\Datasource\EntityInterface,opponentStats:\Cake\Datasource\EntityInterface,errors:list<string>}
     */
    private function failedSaveResult(
        EntityInterface $teamStats,
        EntityInterface $opponentStats,
        string $message,
        EntityInterface $failedEntity,
    ): array {
        $errors = [$message];
        foreach ($failedEntity->getErrors() as $field => $messages) {
            foreach ($messages as $error) {
                $errors[] = $field . ': ' . (string)$error;
            }
        }

        return [
            'success' => false,
            'teamStats' => $teamStats,
            'opponentStats' => $opponentStats,
            'errors' => $errors,
        ];
    }
}
