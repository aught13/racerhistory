<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\AdminDataScopeService;
use App\Service\DataCompletenessAdminService;
use App\Service\RbacPermissionService;
use App\Service\SportConfigService;
use App\Service\StatsService;
use Cake\ORM\Locator\TableLocator;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use stdClass;

class DataCompletenessAdminServiceTest extends TestCase
{
    /**
     * @var array<string>
     */
    protected array $fixtures = [
        'app.Seasons',
        'app.Teams',
        'app.TeamSeasons',
        'app.TeamSeasonRosters',
        'app.Persons',
        'app.Games',
        'app.StatBasketSeasonTeam',
        'app.StatBasketSeasonPerson',
        'app.StatBasketSeasonOpponent',
        'app.StatBasketGameBox',
        'app.StatBasketGamePerson',
        'app.StatBasketGameOpponent',
        'app.Images',
        'app.ImageTags',
        'app.ImagesImageTags',
    ];

    private DataCompletenessAdminService $service;

    private SportConfigService $sportConfigService;

    private AdminDataScopeService $adminDataScopeService;

    private RbacPermissionService $rbacPermissionService;

    /**
     * Configure the report service with fixture-backed tables and focused policy mocks.
     *
     * @return void
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->configureService();
    }

    /**
     * Verify the dashboard summary identifies missing related records and enabled stats.
     *
     * @return void
     */
    public function testSummaryCountsMissingRecordsAndConfiguredStats(): void
    {
        $summary = $this->service->getSummary(new stdClass());
        $counts = array_column($summary['checks'], 'count', 'key');

        $this->assertSame(13, count($summary['checks']));
        $this->assertSame(20, $summary['total']);
        $this->assertSame(1, $counts['seasons-without-team-seasons']);
        $this->assertSame(2, $counts['teams-without-team-seasons']);
        $this->assertSame(1, $counts['team-seasons-without-games']);
        $this->assertSame(1, $counts['team-seasons-without-rosters']);
        $this->assertSame(1, $counts['team-seasons-without-team-totals']);
        $this->assertSame(1, $counts['team-seasons-without-opponent-totals']);
        $this->assertSame(0, $counts['rosters-without-player-season-totals']);
        $this->assertSame(0, $counts['past-games-without-final-scores']);
        $this->assertSame(3, $counts['past-games-without-team-game-totals']);
        $this->assertSame(3, $counts['past-games-without-player-game-stats']);
        $this->assertSame(3, $counts['past-games-without-opponent-totals']);
        $this->assertSame(3, $counts['past-games-without-opponent-individual-stats']);
        $this->assertSame(1, $counts['images-without-tags']);
    }

    /**
     * Verify every check type returns a useful row and direct admin-record link.
     *
     * @return void
     */
    public function testCheckDataFormatsRecordsForEachEntityType(): void
    {
        $this->saveRosterEntry(2);
        $this->makeGameMissingFinalScore(2);

        $expectedControllers = [
            'seasons-without-team-seasons' => 'Seasons',
            'teams-without-team-seasons' => 'Teams',
            'team-seasons-without-games' => 'TeamSeasons',
            'team-seasons-without-rosters' => 'TeamSeasons',
            'team-seasons-without-team-totals' => 'TeamSeasons',
            'team-seasons-without-opponent-totals' => 'TeamSeasons',
            'rosters-without-player-season-totals' => 'TeamSeasonRosters',
            'past-games-without-final-scores' => 'Games',
            'past-games-without-team-game-totals' => 'Games',
            'past-games-without-player-game-stats' => 'Games',
            'past-games-without-opponent-totals' => 'Games',
            'past-games-without-opponent-individual-stats' => 'Games',
        ];

        foreach ($expectedControllers as $checkKey => $controller) {
            $data = $this->service->getCheckData($checkKey, 1, new stdClass());

            $this->assertNotNull($data, $checkKey);
            $this->assertNotEmpty($data['records'], $checkKey);
            $this->assertSame($controller, $data['records'][0]['controller'], $checkKey);
            $this->assertSame('view', $data['records'][0]['action'], $checkKey);
            $this->assertNotSame('', $data['records'][0]['label'], $checkKey);
        }

        $rosterData = $this->service->getCheckData(
            'rosters-without-player-season-totals',
            1,
            new stdClass(),
        );
        $this->assertSame('Jane Smith', $rosterData['records'][0]['label']);
        $this->assertStringContainsString('Lakers', $rosterData['records'][0]['context']);
    }

    /**
     * Verify untagged images are linked directly to their admin tagging editor.
     *
     * @return void
     */
    public function testImagesWithoutTags(): void
    {
        $data = $this->service->getCheckData('images-without-tags', 1, new stdClass());

        $this->assertNotNull($data);
        $this->assertSame(1, $data['total']);
        $this->assertSame(2, $data['records'][0]['id']);
        $this->assertSame('blogger-owned.png', $data['records'][0]['label']);
        $this->assertSame('Images', $data['records'][0]['controller']);
        $this->assertSame('edit', $data['records'][0]['action']);
    }

    /**
     * Verify scores and game-stat checks exclude today's and future scheduled games.
     *
     * @return void
     */
    public function testPastGameChecksExcludeTodayAndFutureGames(): void
    {
        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $tomorrow = (new DateTimeImmutable('tomorrow'))->format('Y-m-d');

        $gamesTable->updateQuery()
            ->set(['pts_mur' => null, 'pts_opp' => ''])
            ->where(['id' => 2])
            ->execute();
        $gamesTable->updateQuery()
            ->set(['game_date' => $today, 'pts_mur' => null, 'pts_opp' => null])
            ->where(['id' => 3])
            ->execute();
        $gamesTable->updateQuery()
            ->set(['game_date' => $tomorrow, 'pts_mur' => null, 'pts_opp' => null])
            ->where(['id' => 4])
            ->execute();

        $gameBoxTable = TableRegistry::getTableLocator()->get('StatBasketGameBox');
        $gameBoxTable->updateQuery()
            ->set(['period' => 'FINAL'])
            ->where([
                'game_id' => 1,
                'opponent_id' => 0,
                'period' => 'Z',
            ])
            ->execute();
        $gameBoxTable->saveManyOrFail([
            $gameBoxTable->newEntity([
                'game_id' => 2,
                'opponent_id' => 0,
                'period' => '1',
                'PTS' => '30',
            ]),
            $gameBoxTable->newEntity([
                'game_id' => 2,
                'opponent_id' => 1,
                'period' => 'Z',
                'PTS' => '60',
            ]),
        ]);

        $scoreData = $this->service->getCheckData(
            'past-games-without-final-scores',
            1,
            new stdClass(),
        );
        $teamStatsData = $this->service->getCheckData(
            'past-games-without-team-game-totals',
            1,
            new stdClass(),
        );
        $playerStatsData = $this->service->getCheckData(
            'past-games-without-player-game-stats',
            1,
            new stdClass(),
        );
        $opponentTotalsData = $this->service->getCheckData(
            'past-games-without-opponent-totals',
            1,
            new stdClass(),
        );
        $opponentIndividualData = $this->service->getCheckData(
            'past-games-without-opponent-individual-stats',
            1,
            new stdClass(),
        );

        $this->assertSame(1, $scoreData['total']);
        $this->assertSame(1, $teamStatsData['total']);
        $this->assertSame(1, $playerStatsData['total']);
        $this->assertSame(0, $opponentTotalsData['total']);
        $this->assertSame(1, $opponentIndividualData['total']);
        $this->assertSame('Game 2025-01-16', $scoreData['records'][0]['label']);
        $this->assertSame('Game 2025-01-16', $teamStatsData['records'][0]['label']);
        $this->assertSame('Game 2025-01-16', $playerStatsData['records'][0]['label']);
    }

    /**
     * Verify game checks filter by team season/date and sort in either order.
     *
     * @return void
     */
    public function testGameFiltersAndSortsByDateAndTeamSeason(): void
    {
        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $gamesTable->updateQuery()
            ->set(['pts_mur' => null])
            ->where(['id' => 2])
            ->execute();
        $gamesTable->updateQuery()
            ->set(['pts_opp' => ''])
            ->where(['id' => 3])
            ->execute();
        $gamesTable->updateQuery()
            ->set(['team_season_id' => 2, 'pts_mur' => null])
            ->where(['id' => 4])
            ->execute();

        $dateFiltered = $this->service->getCheckData(
            'past-games-without-final-scores',
            1,
            new stdClass(),
            [
                'game_date_from' => '2025-01-16',
                'game_date_to' => '2025-01-17',
                'sort' => 'game_date_asc',
            ],
        );
        $teamSeasonFiltered = $this->service->getCheckData(
            'past-games-without-final-scores',
            1,
            new stdClass(),
            ['team_season_id' => '2', 'sort' => 'team_season_asc'],
        );
        $teamTotalsFiltered = $this->service->getCheckData(
            'past-games-without-team-game-totals',
            1,
            new stdClass(),
            [
                'team_season_id' => '2',
                'game_date_from' => '2025-01-20',
                'game_date_to' => '2025-01-20',
            ],
        );
        $playerStatsFiltered = $this->service->getCheckData(
            'past-games-without-player-game-stats',
            1,
            new stdClass(),
            ['team_season_id' => '2'],
        );
        $teamSeasonSorted = $this->service->getCheckData(
            'past-games-without-final-scores',
            1,
            new stdClass(),
            ['sort' => 'team_season_asc'],
        );
        $teamSeasonOptions = array_column($teamSeasonSorted['teamSeasonOptions'], 'id');
        $teamSeasonLabels = implode(' ', array_column($teamSeasonSorted['teamSeasonOptions'], 'label'));

        $this->assertSame(2, $dateFiltered['total']);
        $this->assertSame(['2025-01-16', '2025-01-17'], array_column($dateFiltered['records'], 'gameDate'));
        $this->assertSame(1, $teamSeasonFiltered['total']);
        $this->assertSame([2], array_column($teamSeasonFiltered['records'], 'teamSeasonId'));
        $this->assertSame(1, $teamTotalsFiltered['total']);
        $this->assertSame(1, $playerStatsFiltered['total']);
        $this->assertSame([2], array_column($teamTotalsFiltered['records'], 'teamSeasonId'));
        $this->assertSame([2], array_column($playerStatsFiltered['records'], 'teamSeasonId'));
        $this->assertSame([1, 1, 2], array_column($teamSeasonSorted['records'], 'teamSeasonId'));
        $this->assertContains(1, $teamSeasonOptions);
        $this->assertContains(2, $teamSeasonOptions);
        $this->assertStringContainsString('Lakers', $teamSeasonLabels);
        $this->assertStringContainsString('[#1]', $teamSeasonLabels);
    }

    /**
     * Verify season and roster completeness checks filter and sort by team season.
     *
     * @return void
     */
    public function testSeasonAndRosterChecksFilterByTeamSeason(): void
    {
        $this->saveRosterEntry(2);

        $withoutRosters = $this->service->getCheckData(
            'team-seasons-without-rosters',
            1,
            new stdClass(),
            ['team_season_id' => '2', 'sort' => 'team_season_desc'],
        );
        $withoutTeamTotals = $this->service->getCheckData(
            'team-seasons-without-team-totals',
            1,
            new stdClass(),
            ['team_season_id' => '2'],
        );
        $withoutOpponentTotals = $this->service->getCheckData(
            'team-seasons-without-opponent-totals',
            1,
            new stdClass(),
            ['team_season_id' => '2'],
        );
        $withoutPlayerTotals = $this->service->getCheckData(
            'rosters-without-player-season-totals',
            1,
            new stdClass(),
            ['team_season_id' => '1', 'sort' => 'person_asc'],
        );

        $this->assertSame(1, $withoutRosters['total']);
        $this->assertSame([2], array_column($withoutRosters['records'], 'id'));
        $this->assertSame(1, $withoutTeamTotals['total']);
        $this->assertSame([2], array_column($withoutTeamTotals['records'], 'id'));
        $this->assertSame(1, $withoutOpponentTotals['total']);
        $this->assertSame([2], array_column($withoutOpponentTotals['records'], 'id'));
        $this->assertSame(1, $withoutPlayerTotals['total']);
        $this->assertSame('Jane Smith', $withoutPlayerTotals['records'][0]['label']);
        $this->assertSame(1, $withoutPlayerTotals['records'][0]['teamSeasonId']);
        $this->assertStringContainsString('2023-2024', $withoutPlayerTotals['records'][0]['context']);
    }

    /**
     * Verify redshirts are excluded from missing player totals unless explicitly included.
     *
     * @return void
     */
    public function testRosterWithoutTotalsCanIncludeRedshirtedPlayers(): void
    {
        $rostersTable = TableRegistry::getTableLocator()->get('TeamSeasonRosters');
        $rostersTable->updateQuery()
            ->set(['roster_year' => null])
            ->where(['id' => 1])
            ->execute();
        $seasonStatsTable = TableRegistry::getTableLocator()->get('StatBasketSeasonPerson');
        $seasonStatsTable->deleteQuery()->where(['team_season_roster_id' => 1])->execute();
        $this->saveRosterEntry(2, 'R', 2);

        $excluded = $this->service->getCheckData(
            'rosters-without-player-season-totals',
            1,
            new stdClass(),
        );
        $included = $this->service->getCheckData(
            'rosters-without-player-season-totals',
            1,
            new stdClass(),
            ['include_redshirted' => '1'],
        );
        $redshirtOnlyExcluded = $this->service->getCheckData(
            'rosters-without-player-season-totals',
            1,
            new stdClass(),
            ['team_season_id' => '2'],
        );

        $this->assertSame(1, $excluded['total']);
        $this->assertSame('John Doe', $excluded['records'][0]['label']);
        $this->assertSame(2, $included['total']);
        $this->assertSame(['John Doe', 'Jane Smith'], array_column($included['records'], 'label'));
        $this->assertSame(0, $redshirtOnlyExcluded['total']);
    }

    /**
     * Verify malformed game filter values are rejected instead of ignored.
     *
     * @return void
     */
    public function testInvalidGameFiltersAreRejected(): void
    {
        $invalidFilters = [
            ['team_season_id' => 'not-a-number'],
            ['game_date_from' => '2025-02-30'],
            ['game_date_from' => '2025-02-01', 'game_date_to' => '2025-01-31'],
            ['sort' => 'unsafe-column'],
        ];

        foreach ($invalidFilters as $filters) {
            try {
                $this->service->getCheckData(
                    'past-games-without-final-scores',
                    1,
                    new stdClass(),
                    $filters,
                );
                self::fail('Expected invalid game filter data to be rejected.');
            } catch (InvalidArgumentException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }

        try {
            $this->service->getCheckData(
                'rosters-without-player-season-totals',
                1,
                new stdClass(),
                ['include_redshirted' => 'yes'],
            );
            self::fail('Expected invalid redshirt filter data to be rejected.');
        } catch (InvalidArgumentException $exception) {
            $this->assertNotSame('', $exception->getMessage());
        }
    }

    /**
     * Verify stat checks disappear when the sport has no tracked stat fields.
     *
     * @return void
     */
    public function testStatsChecksRequireTrackedFields(): void
    {
        $this->configureService(trackStats: false);

        $summary = $this->service->getSummary(new stdClass());
        $checkKeys = array_column($summary['checks'], 'key');

        $this->assertCount(6, $checkKeys);
        $this->assertNotContains('team-seasons-without-team-totals', $checkKeys);
        $this->assertNotContains('rosters-without-player-season-totals', $checkKeys);
        $this->assertNotContains('past-games-without-team-game-totals', $checkKeys);
        $this->assertNotContains('past-games-without-player-game-stats', $checkKeys);
        $this->assertNotContains('team-seasons-without-opponent-totals', $checkKeys);
        $this->assertNotContains('past-games-without-opponent-totals', $checkKeys);
        $this->assertNotContains('past-games-without-opponent-individual-stats', $checkKeys);
        $this->assertContains('images-without-tags', $checkKeys);
    }

    /**
     * Verify detail rows respect role-level team scope and deny-all scopes.
     *
     * @return void
     */
    public function testDetailRowsRespectTeamScope(): void
    {
        $this->configureService(allowedTeamIds: [1]);

        $teamSeasonData = $this->service->getCheckData(
            'team-seasons-without-games',
            1,
            new stdClass(),
        );
        $teamData = $this->service->getCheckData(
            'teams-without-team-seasons',
            1,
            new stdClass(),
        );

        $this->assertSame([2], array_column($teamSeasonData['records'], 'id'));
        $this->assertSame([], $teamData['records']);

        $this->configureService(allowedTeamIds: []);
        $emptyScopeSummary = $this->service->getSummary(new stdClass());
        $emptyScopeCounts = array_column($emptyScopeSummary['checks'], 'count', 'key');

        $this->assertSame(0, $emptyScopeCounts['team-seasons-without-games']);
        $this->assertSame(0, $emptyScopeCounts['teams-without-team-seasons']);
    }

    /**
     * Verify read permissions hide checks and prevent direct retrieval.
     *
     * @return void
     */
    public function testCheckDataRequiresModelReadPermission(): void
    {
        $this->configureService(canRead: false);

        $summary = $this->service->getSummary(new stdClass());

        $this->assertSame([], $summary['checks']);
        $this->assertSame(0, $summary['total']);
        $this->assertNull($this->service->getCheckData(
            'seasons-without-team-seasons',
            1,
            new stdClass(),
        ));
        $this->assertNull($this->service->getCheckData('unknown-check', 1, new stdClass()));
    }

    /**
     * Verify result pages are capped and out-of-range pages clamp to the last page.
     *
     * @return void
     */
    public function testCheckDataPaginatesAndClampsPageNumber(): void
    {
        $seasonsTable = TableRegistry::getTableLocator()->get('Seasons');
        $seasons = [];
        for ($year = 2100; $year < 2151; $year++) {
            $seasons[] = $seasonsTable->newEntity([
                'start' => $year,
                'end' => $year + 1,
            ]);
        }
        $seasonsTable->saveManyOrFail($seasons);

        $firstPage = $this->service->getCheckData(
            'seasons-without-team-seasons',
            1,
            new stdClass(),
        );
        $lastPage = $this->service->getCheckData(
            'seasons-without-team-seasons',
            99,
            new stdClass(),
        );

        $this->assertSame(52, $firstPage['total']);
        $this->assertSame(2, $firstPage['pageCount']);
        $this->assertSame(50, count($firstPage['records']));
        $this->assertTrue($firstPage['hasNext']);
        $this->assertSame(2, $lastPage['page']);
        $this->assertSame(2, count($lastPage['records']));
        $this->assertFalse($lastPage['hasNext']);
    }

    /**
     * Prepare the service with optional stats, team-scope, and permission behavior.
     *
     * @param bool $trackStats Whether the supported sport has tracked fields.
     * @param list<int>|null $allowedTeamIds Team-scope result.
     * @param bool $canRead Whether the identity has model read permission.
     * @return void
     */
    private function configureService(
        bool $trackStats = true,
        ?array $allowedTeamIds = null,
        bool $canRead = true,
    ): void {
        $this->sportConfigService = $this->createMock(SportConfigService::class);
        $this->sportConfigService->method('getAvailableSports')
            ->willReturn(['basketball' => 'Basketball', 'baseball' => 'Baseball']);
        $this->sportConfigService->method('getIdByKey')
            ->willReturnMap([
                ['basketball', 1],
                ['baseball', 3],
            ]);
        $basketballTables = [
            'game' => [
                'team' => 'stat_basket_game_team',
                'opponent' => 'stat_basket_game_opponent',
                'player' => 'stat_basket_game_person',
                'box' => 'stat_basket_game_box',
            ],
            'season' => [
                'team' => 'stat_basket_season_team',
                'opponent' => 'stat_basket_season_opponent',
                'player' => 'stat_basket_season_person',
            ],
        ];
        $this->sportConfigService->method('getAllStatTables')
            ->willReturnMap([
                [1, $basketballTables],
                [3, []],
            ]);
        $this->sportConfigService->method('getStatFields')
            ->willReturnCallback(static function (int $sportId, string $entityType) use ($trackStats): array {
                return $sportId === 1
                    && $trackStats
                    && in_array($entityType, ['team', 'player', 'opponent'], true)
                    ? ['PTS']
                    : [];
            });

        $statsService = $this->createMock(StatsService::class);
        $statsService->method('hasSportSupport')
            ->willReturnCallback(static fn(int $sportId): bool => $sportId === 1);

        $this->adminDataScopeService = $this->createMock(AdminDataScopeService::class);
        $this->adminDataScopeService->method('getAllowedTeamIds')->willReturn($allowedTeamIds);

        $this->rbacPermissionService = $this->createMock(RbacPermissionService::class);
        $this->rbacPermissionService->method('can')->willReturn($canRead);

        $tableLocator = TableRegistry::getTableLocator();
        if (!$tableLocator instanceof TableLocator) {
            throw new RuntimeException('The test table locator is not configured.');
        }

        $this->service = new DataCompletenessAdminService(
            $tableLocator,
            $this->sportConfigService,
            $statsService,
            $this->adminDataScopeService,
            $this->rbacPermissionService,
        );
    }

    /**
     * Add a roster row without season totals.
     *
     * @param int $personId Person identifier.
     * @param string $rosterYear Roster year marker.
     * @param int $teamSeasonId Team-season identifier.
     * @return void
     */
    private function saveRosterEntry(int $personId, string $rosterYear = '2025', int $teamSeasonId = 1): void
    {
        $rostersTable = TableRegistry::getTableLocator()->get('TeamSeasonRosters');
        $roster = $rostersTable->newEntity([
            'team_season_id' => $teamSeasonId,
            'person_id' => $personId,
            'roster_year' => $rosterYear,
        ]);
        $rostersTable->saveOrFail($roster);
    }

    /**
     * Mark an existing past game as missing its final score.
     *
     * @param int $gameId Game identifier.
     * @return void
     */
    private function makeGameMissingFinalScore(int $gameId): void
    {
        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $gamesTable->updateQuery()
            ->set(['pts_mur' => null, 'pts_opp' => null])
            ->where(['id' => $gameId])
            ->execute();
    }
}
