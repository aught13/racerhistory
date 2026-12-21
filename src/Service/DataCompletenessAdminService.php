<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Team;
use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\Table;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use LogicException;

/**
 * Builds admin reports for records missing expected related data.
 *
 * @phpstan-type CheckDefinition array{
 *     key:string,
 *     label:string,
 *     description:string,
 *     permission_model:string,
 *     permission_ability?:string,
 *     record_type:string,
 *     sport_keys:list<string>
 * }
 * @phpstan-type RecordFilters array{
 *     teamSeasonId:int|null,
 *     gameDateFrom:string|null,
 *     gameDateTo:string|null,
 *     includeRedshirted:bool,
 *     sort:string
 * }
 */
class DataCompletenessAdminService
{
    private const PAGE_SIZE = 50;

    /**
     * @var array<string,string>
     */
    private const FILTERABLE_CHECK_TYPES = [
        'past-games-without-final-scores' => 'game',
        'past-games-without-team-game-totals' => 'game',
        'past-games-without-player-game-stats' => 'game',
        'past-games-without-opponent-totals' => 'game',
        'past-games-without-opponent-individual-stats' => 'game',
        'team-seasons-without-rosters' => 'team_season',
        'team-seasons-without-team-totals' => 'team_season',
        'team-seasons-without-opponent-totals' => 'team_season',
        'rosters-without-player-season-totals' => 'roster',
    ];

    /**
     * @param \Cake\ORM\Locator\TableLocator $tableLocator Table locator.
     * @param \App\Service\SportConfigService $sportConfigService Sport configuration.
     * @param \App\Service\StatsService $statsService Supported sport-stat services.
     * @param \App\Service\AdminDataScopeService $adminDataScopeService Team data scope.
     * @param \App\Service\RbacPermissionService $rbacPermissionService Admin read permissions.
     */
    public function __construct(
        private TableLocator $tableLocator,
        private SportConfigService $sportConfigService,
        private StatsService $statsService,
        private AdminDataScopeService $adminDataScopeService,
        private RbacPermissionService $rbacPermissionService,
    ) {
    }

    /**
     * Get counts for every completeness check visible to this identity.
     *
     * @param mixed $identity Current authenticated identity.
     * @return array{checks:list<array{key:string,label:string,description:string,count:int}>,total:int}
     */
    public function getSummary(mixed $identity): array
    {
        $allowedTeamIds = $this->adminDataScopeService->getAllowedTeamIds($identity);
        $checks = [];
        $total = 0;

        foreach ($this->getCheckDefinitions($identity) as $definition) {
            $count = (int)$this->buildQuery($definition, $allowedTeamIds)->count();
            $checks[] = [
                'key' => $definition['key'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'count' => $count,
            ];
            $total += $count;
        }

        return compact('checks', 'total');
    }

    /**
     * Get a paginated list of incomplete records for one visible check.
     *
     * @param string $checkKey Check identifier.
     * @param int $page Requested page.
     * @param mixed $identity Current authenticated identity.
     * @param array<string,mixed> $filters Optional completeness filters.
     * @return array{
     *     check:array{key:string,label:string,description:string,recordType:string},
     *     records:list<array{
     *         id:int,label:string,context:string,controller:string,action:string,
     *         gameDate:string|null,teamSeasonId:int|null
     *     }>,
     *     filterable:bool,
     *     dateFilterable:bool,
     *     filters:RecordFilters,
     *     sortOptions:list<array{value:string,label:string}>,
     *     teamSeasonOptions:list<array{id:int,label:string}>,
     *     page:int,pageSize:int,pageCount:int,total:int,hasPrevious:bool,hasNext:bool
     * }|null
     */
    public function getCheckData(
        string $checkKey,
        int $page,
        mixed $identity,
        array $filters = [],
    ): ?array {
        $definition = null;
        foreach ($this->getCheckDefinitions($identity) as $candidate) {
            if ($candidate['key'] === $checkKey) {
                $definition = $candidate;
                break;
            }
        }

        if ($definition === null) {
            return null;
        }

        $filterType = self::FILTERABLE_CHECK_TYPES[$definition['key']] ?? null;
        $filterable = $filterType !== null;
        $dateFilterable = $filterType === 'game';
        $sortOptions = $filterType !== null ? $this->getSortOptions($filterType) : [];
        $normalizedFilters = $filterType === null
            ? [
                'teamSeasonId' => null,
                'gameDateFrom' => null,
                'gameDateTo' => null,
                'includeRedshirted' => false,
                'sort' => '',
            ]
            : $this->normalizeFilters($filters, $filterType);
        $allowedTeamIds = $this->adminDataScopeService->getAllowedTeamIds($identity);
        $query = $this->buildQuery(
            $definition,
            $allowedTeamIds,
        );
        if ($filterType !== null) {
            $query = $this->applyFilters($query, $filterType, $normalizedFilters);
        }
        $total = (int)$query->count();
        $pageCount = (int)ceil($total / self::PAGE_SIZE);
        $page = min(max($page, 1), max($pageCount, 1));
        if ($filterType !== null) {
            $query = $this->orderQuery($query, $filterType, $normalizedFilters['sort']);
        } else {
            $query->orderByAsc($query->getRepository()->getAlias() . '.id');
        }

        $records = [];
        foreach ($query->limit(self::PAGE_SIZE)->offset(($page - 1) * self::PAGE_SIZE)->all() as $record) {
            if ($record instanceof EntityInterface) {
                $records[] = $this->formatRecord($definition['record_type'], $record);
            }
        }

        return [
            'check' => [
                'key' => $definition['key'],
                'label' => $definition['label'],
                'description' => $definition['description'],
                'recordType' => $definition['record_type'],
            ],
            'records' => $records,
            'filterable' => $filterable,
            'dateFilterable' => $dateFilterable,
            'filters' => $normalizedFilters,
            'sortOptions' => $sortOptions,
            'teamSeasonOptions' => $filterable
                ? $this->getTeamSeasonOptions($definition['sport_keys'] ?: null, $allowedTeamIds)
                : [],
            'page' => $page,
            'pageSize' => self::PAGE_SIZE,
            'pageCount' => $pageCount,
            'total' => $total,
            'hasPrevious' => $page > 1,
            'hasNext' => $page < $pageCount,
        ];
    }

    /**
     * List team seasons available to a game check under the current sport and access scope.
     *
     * @param list<string>|null $sportKeys Null means all sports.
     * @param list<int>|null $allowedTeamIds Null means unrestricted.
     * @return list<array{id:int,label:string}>
     */
    private function getTeamSeasonOptions(?array $sportKeys, ?array $allowedTeamIds): array
    {
        $query = $this->table('TeamSeasons')->find()
            ->where([
                'TeamSeasons.id IN' => $this->teamSeasonIdsQuery($sportKeys, $allowedTeamIds),
            ])
            ->contain(['Teams', 'Seasons'])
            ->orderByAsc('Teams.team_name')
            ->orderByDesc('Seasons.start')
            ->orderByDesc('Seasons.end');

        $options = [];
        foreach ($query->all() as $teamSeason) {
            if ($teamSeason instanceof EntityInterface) {
                $options[] = [
                    'id' => (int)$teamSeason->get('id'),
                    'label' => $this->teamSeasonLabel($teamSeason)
                        . ' [#' . (int)$teamSeason->get('id') . ']',
                ];
            }
        }

        return $options;
    }

    /**
     * @param string $filterType Completeness record type.
     * @return list<array{value:string,label:string}>
     */
    private function getSortOptions(string $filterType): array
    {
        return match ($filterType) {
            'game' => [
                ['value' => 'game_date_desc', 'label' => 'Game date (newest first)'],
                ['value' => 'game_date_asc', 'label' => 'Game date (oldest first)'],
                ['value' => 'team_season_asc', 'label' => 'Team season, then date (ascending)'],
                ['value' => 'team_season_desc', 'label' => 'Team season, then date (descending)'],
            ],
            'team_season' => [
                ['value' => 'team_season_asc', 'label' => 'Team season (ascending)'],
                ['value' => 'team_season_desc', 'label' => 'Team season (descending)'],
            ],
            'roster' => [
                ['value' => 'team_season_asc', 'label' => 'Team season (ascending)'],
                ['value' => 'team_season_desc', 'label' => 'Team season (descending)'],
                ['value' => 'person_asc', 'label' => 'Person name (A-Z)'],
                ['value' => 'person_desc', 'label' => 'Person name (Z-A)'],
            ],
            default => throw new LogicException('Unknown data completeness filter type.'),
        };
    }

    /**
     * Validate query-string filters for a completeness report.
     *
     * @param array<string,mixed> $filters Raw request filters.
     * @param string $filterType Completeness record type.
     * @return RecordFilters
     */
    private function normalizeFilters(array $filters, string $filterType): array
    {
        $teamSeasonId = $filters['team_season_id'] ?? null;
        if ($teamSeasonId === '') {
            $teamSeasonId = null;
        }
        if ($teamSeasonId !== null) {
            if (
                (!is_int($teamSeasonId) && (!is_string($teamSeasonId) || !ctype_digit($teamSeasonId)))
                || (int)$teamSeasonId <= 0
            ) {
                throw new InvalidArgumentException('Choose a valid team season.');
            }
            $teamSeasonId = (int)$teamSeasonId;
        }

        $gameDateFrom = null;
        $gameDateTo = null;
        $rawDateFrom = $filters['game_date_from'] ?? null;
        $rawDateTo = $filters['game_date_to'] ?? null;
        if ($filterType === 'game') {
            $gameDateFrom = $this->normalizeDateFilter($rawDateFrom, 'Start date');
            $gameDateTo = $this->normalizeDateFilter($rawDateTo, 'End date');
        } elseif (
            ($rawDateFrom !== null && $rawDateFrom !== '')
            || ($rawDateTo !== null && $rawDateTo !== '')
        ) {
            throw new InvalidArgumentException('Date filters are only available for game checks.');
        }
        if ($gameDateFrom !== null && $gameDateTo !== null && $gameDateFrom > $gameDateTo) {
            throw new InvalidArgumentException('Start date must be on or before the end date.');
        }

        $includeRedshirted = false;
        $rawIncludeRedshirted = $filters['include_redshirted'] ?? null;
        if ($filterType === 'roster' && $rawIncludeRedshirted !== null && $rawIncludeRedshirted !== '') {
            if (in_array($rawIncludeRedshirted, [true, 1, '1'], true)) {
                $includeRedshirted = true;
            } elseif (!in_array($rawIncludeRedshirted, [false, 0, '0'], true)) {
                throw new InvalidArgumentException('Choose a valid redshirt filter.');
            }
        }

        $sortOptions = $this->getSortOptions($filterType);
        $defaultSort = $sortOptions[0]['value'];
        $sort = $filters['sort'] ?? $defaultSort;
        if ($sort === '') {
            $sort = $defaultSort;
        }
        $allowedSorts = array_column($sortOptions, 'value');
        if (!is_string($sort) || !in_array($sort, $allowedSorts, true)) {
            throw new InvalidArgumentException('Choose a valid sort order.');
        }

        return [
            'teamSeasonId' => $teamSeasonId,
            'gameDateFrom' => $gameDateFrom,
            'gameDateTo' => $gameDateTo,
            'includeRedshirted' => $includeRedshirted,
            'sort' => $sort,
        ];
    }

    /**
     * Validate one optional HTML date input.
     *
     * @param mixed $value Raw date value.
     * @param string $label Filter label.
     * @return string|null
     */
    private function normalizeDateFilter(mixed $value, string $label): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            throw new InvalidArgumentException($label . ' must use YYYY-MM-DD.');
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $date === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $date->format('Y-m-d') !== $value
        ) {
            throw new InvalidArgumentException($label . ' must be a valid date.');
        }

        return $value;
    }

    /**
     * Apply team-season and optional inclusive date-range filters.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Completeness query.
     * @param string $filterType Completeness record type.
     * @param RecordFilters $filters Validated filters.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function applyFilters(SelectQuery $query, string $filterType, array $filters): SelectQuery
    {
        if ($filters['teamSeasonId'] !== null) {
            $teamSeasonField = match ($filterType) {
                'game' => 'Games.team_season_id',
                'team_season' => 'TeamSeasons.id',
                'roster' => 'TeamSeasonRosters.team_season_id',
                default => throw new LogicException('Unknown data completeness filter type.'),
            };
            $query->where([$teamSeasonField => $filters['teamSeasonId']]);
        }
        if ($filterType === 'roster' && !$filters['includeRedshirted']) {
            $query->where([
                'OR' => [
                    ['TeamSeasonRosters.roster_year IS' => null],
                    ['TeamSeasonRosters.roster_year !=' => 'R'],
                ],
            ]);
        }
        if ($filterType === 'game' && $filters['gameDateFrom'] !== null) {
            $query->where(['Games.game_date >=' => $filters['gameDateFrom']]);
        }
        if ($filterType === 'game' && $filters['gameDateTo'] !== null) {
            $query->where(['Games.game_date <=' => $filters['gameDateTo']]);
        }

        return $query;
    }

    /**
     * Sort filtered records by game date, team season, or roster person.
     *
     * @param \Cake\ORM\Query\SelectQuery $query Completeness query.
     * @param string $filterType Completeness record type.
     * @param string $sort Validated sort key.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function orderQuery(SelectQuery $query, string $filterType, string $sort): SelectQuery
    {
        return match ([$filterType, $sort]) {
            ['game', 'game_date_asc'] => $query->orderByAsc('Games.game_date')->orderByAsc('Games.id'),
            ['game', 'team_season_asc'] => $query
                ->orderByAsc('Games.team_season_id')
                ->orderByAsc('Games.game_date')
                ->orderByAsc('Games.id'),
            ['game', 'team_season_desc'] => $query
                ->orderByDesc('Games.team_season_id')
                ->orderByDesc('Games.game_date')
                ->orderByDesc('Games.id'),
            ['game', 'game_date_desc'] => $query->orderByDesc('Games.game_date')->orderByDesc('Games.id'),
            ['team_season', 'team_season_asc'] => $query
                ->orderByAsc('TeamSeasons.team_id')
                ->orderByAsc('TeamSeasons.season_id')
                ->orderByAsc('TeamSeasons.id'),
            ['team_season', 'team_season_desc'] => $query
                ->orderByDesc('TeamSeasons.team_id')
                ->orderByDesc('TeamSeasons.season_id')
                ->orderByDesc('TeamSeasons.id'),
            ['roster', 'team_season_asc'] => $query
                ->orderByAsc('TeamSeasonRosters.team_season_id')
                ->orderByAsc('TeamSeasonRosters.id'),
            ['roster', 'team_season_desc'] => $query
                ->orderByDesc('TeamSeasonRosters.team_season_id')
                ->orderByDesc('TeamSeasonRosters.id'),
            ['roster', 'person_asc'] => $query
                ->orderByAsc('Persons.last')
                ->orderByAsc('Persons.first')
                ->orderByAsc('TeamSeasonRosters.id'),
            ['roster', 'person_desc'] => $query
                ->orderByDesc('Persons.last')
                ->orderByDesc('Persons.first')
                ->orderByDesc('TeamSeasonRosters.id'),
            default => throw new LogicException('Unknown data completeness sort order.'),
        };
    }

    /**
     * @param mixed $identity Current authenticated identity.
     * @return list<array{
     *     key:string,
     *     label:string,
     *     description:string,
     *     permission_model:string,
     *     record_type:string,
     *     sport_keys:list<string>
     * }>
     */
    private function getCheckDefinitions(mixed $identity): array
    {
        $checks = [
            [
                'key' => 'seasons-without-team-seasons',
                'label' => 'Seasons without team seasons',
                'description' => 'Seasons that are not linked to any team season.',
                'permission_model' => 'Seasons',
                'record_type' => 'season',
                'sport_keys' => [],
            ],
            [
                'key' => 'teams-without-team-seasons',
                'label' => 'Teams without team seasons',
                'description' => 'Teams that are not linked to any team season.',
                'permission_model' => 'Teams',
                'record_type' => 'team',
                'sport_keys' => [],
            ],
            [
                'key' => 'images-without-tags',
                'label' => 'Images without tags',
                'description' => 'Images with no tags assigned.',
                'permission_model' => 'Images',
                'permission_ability' => 'update',
                'record_type' => 'image',
                'sport_keys' => [],
            ],
            [
                'key' => 'team-seasons-without-games',
                'label' => 'Team seasons without games',
                'description' => 'Team seasons that do not have any games linked to them.',
                'permission_model' => 'TeamSeasons',
                'record_type' => 'team_season',
                'sport_keys' => [],
            ],
            [
                'key' => 'team-seasons-without-rosters',
                'label' => 'Team seasons without rosters',
                'description' => 'Team seasons that do not have any roster entries.',
                'permission_model' => 'TeamSeasons',
                'record_type' => 'team_season',
                'sport_keys' => [],
            ],
            [
                'key' => 'past-games-without-final-scores',
                'label' => 'Past games without final scores',
                'description' => 'Games dated before today that are missing either team score.',
                'permission_model' => 'Games',
                'record_type' => 'game',
                'sport_keys' => [],
            ],
        ];

        $teamSeasonTeamSportKeys = $this->getStatsSportKeys(
            'season',
            'team',
            'stat_basket_season_team',
        );
        if ($teamSeasonTeamSportKeys !== []) {
            $checks[] = [
                'key' => 'team-seasons-without-team-totals',
                'label' => 'Team seasons without team totals',
                'description' => 'Team seasons for stats-supported sports with team stats enabled, '
                    . 'but no season team totals.',
                'permission_model' => 'TeamSeasons',
                'record_type' => 'team_season',
                'sport_keys' => $teamSeasonTeamSportKeys,
            ];
        }

        $teamSeasonPlayerSportKeys = $this->getStatsSportKeys(
            'season',
            'player',
            'stat_basket_season_person',
        );
        if ($teamSeasonPlayerSportKeys !== []) {
            $checks[] = [
                'key' => 'rosters-without-player-season-totals',
                'label' => 'Roster entries without player season totals',
                'description' => 'Roster entries for stats-supported sports with player stats enabled, '
                    . 'but no season player totals.',
                'permission_model' => 'TeamSeasonRosters',
                'record_type' => 'roster',
                'sport_keys' => $teamSeasonPlayerSportKeys,
            ];
        }

        $teamSeasonOpponentSportKeys = $this->getStatsSportKeys(
            'season',
            'opponent',
            'stat_basket_season_opponent',
        );
        if ($teamSeasonOpponentSportKeys !== []) {
            $checks[] = [
                'key' => 'team-seasons-without-opponent-totals',
                'label' => 'Team seasons without opponent totals',
                'description' => 'Team seasons for stats-supported sports with opponent stats enabled, '
                    . 'but no season opponent totals.',
                'permission_model' => 'TeamSeasons',
                'record_type' => 'team_season',
                'sport_keys' => $teamSeasonOpponentSportKeys,
            ];
        }

        $gameTeamSportKeys = $this->getStatsSportKeys(
            'game',
            'team',
            'stat_basket_game_box',
            'box',
        );
        if ($gameTeamSportKeys !== []) {
            $checks[] = [
                'key' => 'past-games-without-team-game-totals',
                'label' => 'Past games without team game totals',
                'description' => 'Games dated before today with no final team box-score totals.',
                'permission_model' => 'Games',
                'record_type' => 'game',
                'sport_keys' => $gameTeamSportKeys,
            ];
        }

        $gameOpponentBoxSportKeys = $this->getStatsSportKeys(
            'game',
            'opponent',
            'stat_basket_game_box',
            'box',
        );
        if ($gameOpponentBoxSportKeys !== []) {
            $checks[] = [
                'key' => 'past-games-without-opponent-totals',
                'label' => 'Past games without opponent totals',
                'description' => 'Games dated before today with no final opponent box-score totals.',
                'permission_model' => 'Games',
                'record_type' => 'game',
                'sport_keys' => $gameOpponentBoxSportKeys,
            ];
        }

        $gameOpponentSportKeys = $this->getStatsSportKeys(
            'game',
            'opponent',
            'stat_basket_game_opponent',
        );
        if ($gameOpponentSportKeys !== []) {
            $checks[] = [
                'key' => 'past-games-without-opponent-individual-stats',
                'label' => 'Past games without opponent individual stats',
                'description' => 'Games dated before today with no opponent individual stat rows.',
                'permission_model' => 'Games',
                'record_type' => 'game',
                'sport_keys' => $gameOpponentSportKeys,
            ];
        }

        $gamePlayerSportKeys = $this->getStatsSportKeys(
            'game',
            'player',
            'stat_basket_game_person',
        );
        if ($gamePlayerSportKeys !== []) {
            $checks[] = [
                'key' => 'past-games-without-player-game-stats',
                'label' => 'Past games without player game stats',
                'description' => 'Games dated before today with no rostered-player game stat rows.',
                'permission_model' => 'Games',
                'record_type' => 'game',
                'sport_keys' => $gamePlayerSportKeys,
            ];
        }

        return array_values(array_filter(
            $checks,
            fn(array $check): bool => $this->rbacPermissionService->can(
                $identity,
                $check['permission_model'],
                $check['permission_ability'] ?? 'read',
            ),
        ));
    }

    /**
     * Find sport keys whose current stat configuration and backend support enable a check.
     *
     * @param string $context Stats context.
     * @param string $entityType Stats entity type.
     * @param string $tableName Required physical stats table.
     * @param string|null $tableType Stats-table entity type when it differs from stat fields.
     * @return list<string>
     */
    private function getStatsSportKeys(
        string $context,
        string $entityType,
        string $tableName,
        ?string $tableType = null,
    ): array {
        $sportKeys = [];
        foreach ($this->sportConfigService->getAvailableSports() as $sportKey => $displayName) {
            $sportId = $this->sportConfigService->getIdByKey($sportKey);
            if ($sportId === null || !$this->statsService->hasSportSupport($sportId)) {
                continue;
            }
            if ($this->sportConfigService->getStatFields($sportId, $entityType) === []) {
                continue;
            }

            $statTables = $this->sportConfigService->getAllStatTables($sportId);
            if (($statTables[$context][$tableType ?? $entityType] ?? null) !== $tableName) {
                continue;
            }

            $sportKeys[] = $sportKey;
        }

        return $sportKeys;
    }

    /**
     * Build the database query for a completeness check.
     *
     * @param CheckDefinition $definition Check definition.
     * @param list<int>|null $allowedTeamIds Null means unrestricted.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function buildQuery(array $definition, ?array $allowedTeamIds): SelectQuery
    {
        $sportKeys = $definition['sport_keys'];

        return match ($definition['key']) {
            'seasons-without-team-seasons' => $this->table('Seasons')
                ->find()
                ->notMatching('TeamSeasons'),
            'images-without-tags' => $this->table('Images')
                ->find()
                ->notMatching('ImageTags'),
            'teams-without-team-seasons' => $this->restrictToTeamIds(
                $this->table('Teams')->find()->notMatching('TeamSeasons'),
                'Teams.id',
                $allowedTeamIds,
            ),
            'team-seasons-without-games' => $this->restrictToTeamIds(
                $this->table('TeamSeasons')
                    ->find()
                    ->contain(['Teams', 'Seasons'])
                    ->notMatching('Games'),
                'TeamSeasons.team_id',
                $allowedTeamIds,
            ),
            'team-seasons-without-rosters' => $this->restrictToTeamIds(
                $this->table('TeamSeasons')
                    ->find()
                    ->contain(['Teams', 'Seasons'])
                    ->notMatching('TeamSeasonRosters'),
                'TeamSeasons.team_id',
                $allowedTeamIds,
            ),
            'team-seasons-without-team-totals' => $this->restrictToTeamIds(
                $this->table('TeamSeasons')
                    ->find()
                    ->contain(['Teams', 'Seasons'])
                        ->innerJoinWith('Teams', fn(SelectQuery $query): SelectQuery => $query->where([
                        'Teams.sport_key IN' => $sportKeys,
                    ]))
                    ->notMatching('StatBasketSeasonTeam'),
                'TeamSeasons.team_id',
                $allowedTeamIds,
            ),
            'team-seasons-without-opponent-totals' => $this->restrictToTeamIds(
                $this->table('TeamSeasons')
                    ->find()
                    ->contain(['Teams', 'Seasons'])
                    ->innerJoinWith('Teams', fn(SelectQuery $query): SelectQuery => $query->where([
                        'Teams.sport_key IN' => $sportKeys,
                    ]))
                    ->notMatching('StatBasketSeasonOpponent'),
                'TeamSeasons.team_id',
                $allowedTeamIds,
            ),
            'rosters-without-player-season-totals' => $this->table('TeamSeasonRosters')
                ->find()
                ->where([
                    'TeamSeasonRosters.team_season_id IN' => $this->teamSeasonIdsQuery(
                        $sportKeys,
                        $allowedTeamIds,
                    ),
                ])
                ->contain(['Persons', 'TeamSeasons' => ['Teams', 'Seasons']])
                ->notMatching('StatBasketSeasonPerson'),
            'past-games-without-final-scores' => $this->gamesForTeamSeasonsQuery(
                $this->teamSeasonIdsQuery(null, $allowedTeamIds),
            )
                ->where([
                    'Games.game_date <' => Date::today(),
                    'OR' => [
                        'Games.pts_mur IS' => null,
                        'Games.pts_mur' => '',
                        'Games.pts_opp IS' => null,
                        'Games.pts_opp' => '',
                    ],
                ]),
            'past-games-without-team-game-totals' => $this->gamesForTeamSeasonsQuery(
                $this->teamSeasonIdsQuery($sportKeys, $allowedTeamIds),
            )
                ->where(['Games.game_date <' => Date::today()])
                ->notMatching(
                    'StatBasketGameBox',
                    fn(SelectQuery $query): SelectQuery => $query->where([
                        'StatBasketGameBox.opponent_id' => 0,
                        'StatBasketGameBox.period IN' => ['Z', 'F', 'FINAL'],
                    ]),
                ),
            'past-games-without-opponent-totals' => $this->gamesForTeamSeasonsQuery(
                $this->teamSeasonIdsQuery($sportKeys, $allowedTeamIds),
            )
                ->where(['Games.game_date <' => Date::today()])
                ->notMatching(
                    'StatBasketGameBox',
                    fn(SelectQuery $query): SelectQuery => $query->where([
                        'StatBasketGameBox.opponent_id >' => 0,
                        'StatBasketGameBox.period IN' => ['Z', 'F', 'FINAL'],
                    ]),
                ),
            'past-games-without-opponent-individual-stats' => $this->gamesForTeamSeasonsQuery(
                $this->teamSeasonIdsQuery($sportKeys, $allowedTeamIds),
            )
                ->where(['Games.game_date <' => Date::today()])
                ->notMatching('StatBasketGameOpponent'),
            'past-games-without-player-game-stats' => $this->gamesForTeamSeasonsQuery(
                $this->teamSeasonIdsQuery($sportKeys, $allowedTeamIds),
            )
                ->where(['Games.game_date <' => Date::today()])
                ->notMatching('StatBasketGamePerson'),
            default => throw new LogicException('Unknown data completeness check.'),
        };
    }

    /**
     * @param list<string>|null $sportKeys Null means all sports.
     * @param list<int>|null $allowedTeamIds Null means unrestricted.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function teamSeasonIdsQuery(?array $sportKeys, ?array $allowedTeamIds): SelectQuery
    {
        $query = $this->table('TeamSeasons')->find()->select(['TeamSeasons.id']);
        if ($sportKeys !== null) {
            $query->innerJoinWith('Teams', fn(SelectQuery $teamsQuery): SelectQuery => $teamsQuery->where([
                'Teams.sport_key IN' => $sportKeys,
            ]));
        }

        return $this->restrictToTeamIds($query, 'TeamSeasons.team_id', $allowedTeamIds);
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery $query Query to scope.
     * @param string $teamIdField Team identifier field.
     * @param list<int>|null $allowedTeamIds Null means unrestricted.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function restrictToTeamIds(
        SelectQuery $query,
        string $teamIdField,
        ?array $allowedTeamIds,
    ): SelectQuery {
        if ($allowedTeamIds === null) {
            return $query;
        }
        if ($allowedTeamIds === []) {
            return $query->where(['1 = 0']);
        }

        return $query->where([$teamIdField . ' IN' => $allowedTeamIds]);
    }

    /**
     * @param \Cake\ORM\Query\SelectQuery $teamSeasonIdsQuery Team-season ID query.
     * @return \Cake\ORM\Query\SelectQuery
     */
    private function gamesForTeamSeasonsQuery(SelectQuery $teamSeasonIdsQuery): SelectQuery
    {
        return $this->table('Games')
            ->find()
            ->where(['Games.team_season_id IN' => $teamSeasonIdsQuery])
            ->contain(['TeamSeason' => ['Teams', 'Seasons']]);
    }

    /**
     * Format an incomplete record for the detail view.
     *
     * @param string $recordType Record type.
     * @param \Cake\Datasource\EntityInterface $record Record entity.
     * @return array{
     *     id:int,label:string,context:string,controller:string,action:string,
     *     gameDate:string|null,teamSeasonId:int|null
     * }
     */
    private function formatRecord(string $recordType, EntityInterface $record): array
    {
        $id = (int)$record->get('id');
        $label = '';
        $context = '';
        $controller = '';
        $action = 'view';
        $gameDate = null;
        $teamSeasonId = null;

        switch ($recordType) {
            case 'season':
                $label = 'Season ' . $this->stringField($record, 'start')
                    . '-' . $this->stringField($record, 'end');
                $context = 'Season #' . $id;
                $controller = 'Seasons';
                break;
            case 'team':
                $label = $this->stringField($record, 'team_name');
                $context = 'Team #' . $id;
                $controller = 'Teams';
                break;
            case 'image':
                $label = $this->stringField($record, 'original_name');
                if ($label === '') {
                    $label = $this->stringField($record, 'filename');
                }
                if ($label === '') {
                    $label = 'Image #' . $id;
                }
                $context = 'Image #' . $id;
                $controller = 'Images';
                $action = 'edit';
                break;
            case 'team_season':
                $label = $this->teamSeasonLabel($record);
                $context = 'Team season #' . $id;
                $controller = 'TeamSeasons';
                $teamSeasonId = $id;
                break;
            case 'roster':
                $person = $record->get('person');
                $label = $person instanceof EntityInterface
                    ? $this->stringField($person, 'full')
                    : '';
                if ($label === '' && $person instanceof EntityInterface) {
                    $label = trim(
                        $this->stringField($person, 'first') . ' '
                        . $this->stringField($person, 'last'),
                    );
                }
                if ($label === '') {
                    $label = 'Roster entry #' . $id;
                }
                $teamSeason = $record->get('team_season');
                $teamSeasonId = (int)$record->get('team_season_id');
                $context = $this->teamSeasonLabel(
                    $teamSeason instanceof EntityInterface ? $teamSeason : null,
                );
                $controller = 'TeamSeasonRosters';
                break;
            case 'game':
                $date = $this->stringField($record, 'game_date');
                $gameDate = $date !== '' ? $date : null;
                $teamSeasonId = (int)$record->get('team_season_id');
                $label = $date !== '' ? 'Game ' . $date : 'Game #' . $id;
                $teamSeason = $record->get('team_season');
                $context = $this->teamSeasonLabel(
                    $teamSeason instanceof EntityInterface ? $teamSeason : null,
                );
                $controller = 'Games';
                break;
            default:
                throw new LogicException('Unknown data completeness record type.');
        }

        return [
            'id' => $id,
            'label' => $label,
            'context' => $context,
            'controller' => $controller,
            'action' => $action,
            'gameDate' => $gameDate,
            'teamSeasonId' => $teamSeasonId,
        ];
    }

    /**
     * @param \Cake\Datasource\EntityInterface|null $teamSeason Team-season entity.
     * @return string
     */
    private function teamSeasonLabel(?EntityInterface $teamSeason): string
    {
        if ($teamSeason === null) {
            return 'Team season';
        }

        $team = $teamSeason->get('team');
        $season = $teamSeason->get('season');
        $teamName = $team instanceof Team
            ? $team->getFullTeamDisplayName()
            : ($team instanceof EntityInterface
                ? $this->stringField($team, 'team_name')
                : '');
        if ($teamName === '') {
            $teamName = 'Team #' . $this->stringField($teamSeason, 'team_id');
        }

        $seasonLabel = '';
        if ($season instanceof EntityInterface) {
            $seasonLabel = $this->stringField($season, 'start')
                . '-' . $this->stringField($season, 'end');
        }

        return $seasonLabel !== '' ? $teamName . ' (' . $seasonLabel . ')' : $teamName;
    }

    /**
     * Read a scalar entity field as trimmed text.
     *
     * @param \Cake\Datasource\EntityInterface $entity Entity.
     * @param string $field Field name.
     * @return string
     */
    private function stringField(EntityInterface $entity, string $field): string
    {
        $value = $entity->get($field);
        if ($value instanceof Date || $value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return is_scalar($value) ? trim((string)$value) : '';
    }

    /**
     * Resolve a table by its CakePHP alias.
     *
     * @param string $alias Table alias.
     * @return \Cake\ORM\Table
     */
    private function table(string $alias): Table
    {
        return $this->tableLocator->get($alias);
    }
}
