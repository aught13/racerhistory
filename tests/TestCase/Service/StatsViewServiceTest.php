<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\Opponent;
use App\Model\Entity\Team;
use App\Service\StatsService;
use App\Service\StatsViewService;
use Cake\Http\ServerRequest;
use Cake\I18n\Date;
use Cake\Routing\Router;
use Cake\TestSuite\TestCase;

class StatsViewServiceTest extends TestCase
{
    /**
     * Configure routing for URL assertions.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        Router::reload();
        $routesConfig = require CONFIG . 'routes.php';
        $routesConfig(Router::createRouteBuilder('/'));
        Router::setRequest(new ServerRequest());
    }

    /**
     * Reset routing after the test.
     *
     * @return void
     */
    protected function tearDown(): void
    {
        Router::reload();
        parent::tearDown();
    }

    /**
     * Ensure player season formatting returns table cells for a person row.
     *
     * @return void
     */
    public function testFormatPlayerSeasonRowsProducesCells(): void
    {
        $stub = new class extends StatsService {
            /**
             * Create a test stub without service dependencies.
             */
            public function __construct()
            {
            }

            /**
             * Return fixed player season stat cells.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The player season stat record.
             * @return array<int,mixed>
             */
            public function getPlayerSeasonStatCells(int $sportId, object $stat): array
            {
                return [10, 20, 30];
            }

            /**
             * Return fixed team season stat cells.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The team season stat record.
             * @return array<int,mixed>
             */
            public function getTeamSeasonStatCells(int $sportId, object $stat): array
            {
                return [40, 50];
            }
        };

        $viewService = new StatsViewService($stub);

        $person = (object)['id' => 5, 'display' => 'Jane Player', 'label' => 'J. Player'];
        $teamSeason = (object)['team' => (object)['team_name' => 'Lakers'], 'season' => (object)['start' => '2020', 'end' => '2021']];
        $team = new Team([
            'team_name' => 'Basketball',
            'team_nickname' => 'Racers',
            'gender' => Team::GENDER_MALE,
        ]);

        $rows = $viewService->playerSeasonRows([
            ['stat' => (object)['PTS' => 10], 'person' => $person, 'teamSeason' => $teamSeason],
            [
                'stat' => (object)['PTS' => 11],
                'person' => $person,
                'teamSeason' => (object)[
                    'team' => $team,
                    'season' => (object)['start' => '2021', 'end' => '2022'],
                ],
            ],
        ], 1);

        $this->assertIsArray($rows);
        $this->assertNotEmpty($rows[0]);
        $this->assertStringContainsString('Jane Player', (string)$rows[0][0]);
        $this->assertSame('Lakers', $rows[0][1]);
        $this->assertSame(h($team->getTeamDisplayName()), $rows[1][1]);

        $teamSeasonRows = $viewService->teamSeasonRows([
            [
                'stat' => (object)[],
                'teamSeason' => (object)[
                    'id' => 3,
                    'team' => $team,
                    'season' => (object)['start' => '2021', 'end' => '2022'],
                ],
            ],
        ], 1);

        $this->assertSame(h($team->getTeamDisplayName()), $teamSeasonRows[0][0]);
    }

    /**
     * Ensure team game row formatting handles opponent text variations.
     *
     * @return void
     */
    public function testFormatTeamGameRowsHandlesOpponentTextVariants(): void
    {
        $statsService = new class extends StatsService {
            /**
             * Create a test stub without service dependencies.
             */
            public function __construct()
            {
            }

            /**
             * Return fixed team game stat cells.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The team game stat record.
             * @return array<int,mixed>
             */
            public function getTeamGameStatCells(int $sportId, object $stat): array
            {
                return [1, 2, 3];
            }

            /**
             * Return fixed player game stat cells.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The player game stat record.
             * @return array<int,mixed>
             */
            public function getPlayerGameStatCells(int $sportId, object $stat): array
            {
                return [];
            }

            /**
             * Return a fixed opponent player name.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The opponent player game stat record.
             * @return string
             */
            public function getOpponentPlayerName(int $sportId, object $stat): string
            {
                return 'Opponent Player';
            }

            /**
             * Return fixed opponent player game stat cells.
             *
             * @param int $sportId The sport ID.
             * @param object $stat The opponent player game stat record.
             * @return array<int,mixed>
             */
            public function getOpponentPlayerGameStatCells(int $sportId, object $stat): array
            {
                return [];
            }
        };

        $viewService = new StatsViewService($statsService);

        $game = (object)[
            'id' => 10,
            'game_date' => new Date('2025-01-01'),
            'team_season' => (object)[
                'team' => (object)['abbr' => 'ABC', 'team_name' => 'Test Team'],
                'id' => 2,
            ],
            'opponent' => new Opponent([
                'opponent_name' => 'Opponent University',
                'opponent_short' => 'Opponent U',
                'opponent_mascot' => 'Rivals',
            ]),
        ];

        $rowsTeam = $viewService->teamGameRows([['stat' => (object)[], 'game' => $game]], 1, 'team-game');
        $this->assertIsArray($rowsTeam);
        $this->assertSame('Test Team', $rowsTeam[0][0]);
        $this->assertStringContainsString('ABC Vs Opponent U Rivals', $rowsTeam[0][1]);
        $formattedDate = '<time class="rh-game-date" datetime="2025-01-01">1/1/2025</time>';
        $this->assertSame($formattedDate, $rowsTeam[0][2]);

        $rowsOpp = $viewService->teamGameRows([['stat' => (object)[], 'game' => $game]], 1, 'opponent-team-game');
        $this->assertIsArray($rowsOpp);
        $this->assertSame('Test Team', $rowsOpp[0][0]);
        $this->assertStringContainsString('Opponent U Rivals Vs ABC', $rowsOpp[0][1]);
        $this->assertSame($formattedDate, $rowsOpp[0][2]);

        $playerRows = $viewService->playerGameRows(
            [['stat' => (object)[], 'game' => $game]],
            1,
            'totals',
            false,
        );
        $this->assertSame($formattedDate, $playerRows[0][2]);

        $opponentPlayerRows = $viewService->opponentPlayerGameRows(
            [['stat' => (object)[], 'game' => $game]],
            1,
            'totals',
            false,
        );
        $this->assertSame($formattedDate, $opponentPlayerRows[0][2]);

        $gameWithoutDate = clone $game;
        $gameWithoutDate->game_date = null;
        $rowsWithoutDate = $viewService->teamGameRows(
            [['stat' => (object)[], 'game' => $gameWithoutDate]],
            1,
            'team-game',
        );
        $this->assertSame('-', $rowsWithoutDate[0][2]);
    }

    /**
     * Per-game and advanced views preserve scope-aware identity columns and rates.
     *
     * @return void
     */
    public function testPlayerSeasonRowsBuildPerGameAndAdvancedViews(): void
    {
        $statsService = new class extends StatsService {
            /**
             * Create a test stub without service dependencies.
             */
            public function __construct()
            {
            }

            /**
             * @param int $sportId Sport ID.
             * @param object $stat Player season stat.
             * @return array<int,int>
             */
            public function getPlayerSeasonStatCells(int $sportId, object $stat): array
            {
                return [10, 8, 250, 45, 90, 12, 30, 18, 24, 15, 35, 50, 22, 10, 5, 12, 18, 120];
            }
        };
        $viewService = new StatsViewService($statsService);
        $stat = (object)[
            'GP' => 10,
            'GS' => 8,
            'MIN' => 250,
            'advanced_stats' => [
                'PPG' => 12,
                '2PM' => 33,
                '2PA' => 60,
                'FG%' => 0.5,
                'eFG%' => 0.555,
            ],
        ];
        $results = [[
            'stat' => $stat,
            'person' => (object)['id' => 5, 'display' => 'Jane Player'],
            'teamSeason' => (object)[
                'team' => (object)['team_name' => "Women's Basketball"],
                'season' => (object)['start' => '2025', 'end' => '2026'],
            ],
        ]];

        $perGameRows = $viewService->playerSeasonRows($results, 1, 'per_game', false);
        self::assertSame('Jane Player', strip_tags((string)$perGameRows[0][0]));
        self::assertSame('2025-2026', $perGameRows[0][1]);
        self::assertSame([10, 0.8, 25.0, 4.5, 9.0], array_slice($perGameRows[0], 2, 5));

        $advancedRows = $viewService->playerSeasonRows($results, 1, 'advanced', false);
        self::assertSame([10.0, 8.0, 250.0, 12.0], array_slice($advancedRows[0], 2, 4));
        self::assertSame(55.5, $advancedRows[0][14]);
    }
}
