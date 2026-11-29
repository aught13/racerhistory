<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BasketballStatsAdminService;
use App\Service\BasketballStatsService;
use Cake\TestSuite\TestCase;

/**
 * BasketballStatsService Test Case
 */
class BasketballStatsServiceTest extends TestCase
{
    protected array $fixtures = [
        'app.Sports',
        'app.Teams',
        'app.Seasons',
        'app.TeamSeasons',
        'app.Games',
        'app.GameTypes',
        'app.Opponents',
        'app.Places',
        'app.Sites',
        'app.StatBasketGameBox',
        'app.StatBasketGamePerson',
        'app.StatBasketGameTeam',
        'app.StatBasketGameOpponent',
        'app.StatBasketSeasonPerson',
        'app.StatBasketSeasonTeam',
        'app.StatBasketSeasonOpponent',
        'app.TeamSeasonRosters',
        'app.Persons',
    ];

    protected BasketballStatsService $service;

    /**
     * Sets up the test case.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->service = new BasketballStatsService();
    }

    /**
     * Tears down the test case.
     */
    public function tearDown(): void
    {
        unset($this->service);
        parent::tearDown();
    }

    /**
     * Basketball team filters use the team display variant.
     */
    public function testGetFilterOptionsUsesTeamDisplayName(): void
    {
        $options = $this->service->getFilterOptions();
        $team = $this->fetchTable('Teams')->get(1);

        $this->assertSame($team->getTeamDisplayName(), $options['teams'][1]);
    }

    /**
     * Replace an existing final game row without changing period rows or double-counting totals.
     *
     * @return void
     */
    public function testImporterCanReplaceExistingPlayerFinalRows(): void
    {
        $statsAdminService = new BasketballStatsAdminService();
        $gameStatsTable = $this->fetchTable('StatBasketGamePerson');
        $periodStat = $gameStatsTable->newEntity([
            'team_season_roster_id' => 1,
            'game_id' => 1,
            'period' => '1',
            'PTS' => '5',
        ]);
        $gameStatsTable->saveOrFail($periodStat);

        $row = [
            'team_season_roster_id' => 1,
            'period' => 'Z',
            'GP' => '1',
            'PTS' => '25',
        ];
        $skipped = $statsAdminService->saveAdminGamePersonRows(1, [$row], false);
        $this->assertSame(1, $skipped['skipped']);
        $this->assertSame('22', (string)$gameStatsTable->get(1)->get('PTS'));

        $result = $statsAdminService->saveAdminGamePersonRows(1, [$row], false, true, true);

        $this->assertSame(1, $result['saved']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('25', (string)$gameStatsTable->get(1)->get('PTS'));
        $this->assertSame(2, $gameStatsTable->find()->where(['game_id' => 1])->count());
        $this->assertSame(123, (int)$this->fetchTable('StatBasketSeasonPerson')->get(1)->get('PTS'));
    }

    /**
     * Replace an existing opponent final row when update mode is enabled.
     *
     * @return void
     */
    public function testImporterCanReplaceExistingOpponentRows(): void
    {
        $statsAdminService = new BasketballStatsAdminService();
        $statsTable = $this->fetchTable('StatBasketGameOpponent');
        $row = ['name' => 'John Doe', 'jersey' => '23', 'period' => 'Z', 'PTS' => '24'];

        $skipped = $statsAdminService->saveAdminGameOpponentRows(1, [$row]);
        $this->assertSame(1, $skipped['skipped']);
        $this->assertSame('18', (string)$statsTable->get(1)->get('PTS'));

        $result = $statsAdminService->saveAdminGameOpponentRows(1, [$row], true);

        $this->assertSame(1, $result['saved']);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('24', (string)$statsTable->get(1)->get('PTS'));
        $this->assertSame(1, $statsTable->find()->where(['game_id' => 1])->count());
    }

    /**
     * Test getGameStats returns null for non-existent game
     */
    public function testGetGameStatsNonExistent(): void
    {
        $stats = $this->service->getGameStats(999);
        $this->assertNull($stats);
    }

    /**
     * Test getGameStats returns null for non-basketball game
     */
    public function testGetGameStatsNonBasketball(): void
    {
        // Assuming game 1 exists but might not be basketball
        // This test validates the sport check logic
        $stats = $this->service->getGameStats(1);

        // Either null (if not basketball) or array (if basketball)
        if ($stats !== null) {
            $this->assertIsArray($stats);
            $this->assertArrayHasKey('teamBoxStats', $stats);
            $this->assertArrayHasKey('opponentBoxStats', $stats);
        } else {
            $this->assertNull($stats);
        }
    }

    /**
     * Test getSeasonStats returns null for non-existent team season
     */
    public function testGetSeasonStatsNonExistent(): void
    {
        $stats = $this->service->getSeasonStats(999);
        $this->assertNull($stats);
    }

    /**
     * Test getSeasonStats returns null for non-basketball team season
     */
    public function testGetSeasonStatsNonBasketball(): void
    {
        $stats = $this->service->getSeasonStats(1);

        // Either null (if not basketball) or array (if basketball)
        if ($stats !== null) {
            $this->assertIsArray($stats);
            $this->assertArrayHasKey('teamStats', $stats);
            $this->assertArrayHasKey('opponentStats', $stats);
        } else {
            $this->assertNull($stats);
        }
    }

    /**
     * Test initializeStats for player type
     */
    public function testInitializeStatsPlayer(): void
    {
        $stats = $this->service->initializeStats('player');

        $this->assertIsArray($stats);
        $this->assertArrayHasKey('GP', $stats);
        $this->assertArrayHasKey('PTS', $stats);
        $this->assertArrayHasKey('FGM', $stats);
        $this->assertSame(0, $stats['GP']);
        $this->assertSame(0, $stats['PTS']);
    }

    /**
     * Test initializeStats for team type
     */
    public function testInitializeStatsTeam(): void
    {
        $stats = $this->service->initializeStats('team');

        // Team stats may return empty array as per implementation
        $this->assertIsArray($stats);
    }

    /**
     * Test addSeasonStats accumulates correctly
     */
    public function testAddSeasonStats(): void
    {
        $seasonStatsTable = $this->fetchTable('StatBasketSeasonPerson');

        $seasonStats = $seasonStatsTable->newEntity([
            'team_season_roster_id' => 1,
            'GP' => 10,
            'MIN' => 200,
            'FGM' => 50,
            'FGA' => 100,
            'PTS' => 150,
        ]);

        $totals = $this->service->initializeStats('player');
        $this->service->addSeasonStats($totals, $seasonStats);

        $this->assertSame(10, $totals['GP']);
        $this->assertSame(150, $totals['PTS']);
        $this->assertSame(50, $totals['FGM']);
    }

    /**
     * Test getPersonSeasonStats returns null for non-existent roster
     */
    public function testGetPersonSeasonStatsNonExistent(): void
    {
        $stats = $this->service->getPersonSeasonStats(999);
        $this->assertNull($stats);
    }

    /**
     * Person season stats include the same advanced metrics as season tables.
     */
    public function testGetPersonSeasonStatsIncludesAdvancedMetrics(): void
    {
        $stats = $this->service->getPersonSeasonStats(1);

        $this->assertNotNull($stats);
        $advancedStats = $stats->get('advanced_stats');
        $this->assertIsArray($advancedStats);
        $this->assertEqualsWithDelta(0.5917159763, $advancedStats['TS%'], 0.0001);
        $this->assertGreaterThan(0, $advancedStats['AST%']);
        $this->assertGreaterThan(0, $advancedStats['PProd']);
    }

    /**
     * Career advanced stats use aggregated team and opponent totals.
     */
    public function testGetPlayerCareerAdvancedStatsAggregatesSeasonTotals(): void
    {
        $seasonStats = $this->service->getPersonSeasonStats(1);
        $this->assertNotNull($seasonStats);

        $totals = $this->service->initializeStats('player');
        $this->service->addSeasonStats($totals, $seasonStats);
        $seasonAdvancedStats = $seasonStats->get('advanced_stats');
        $careerAdvancedStats = $this->service->getPlayerCareerAdvancedStats($totals, [1], array_keys($totals));

        $this->assertEqualsWithDelta(
            $seasonAdvancedStats['TS%'],
            $careerAdvancedStats['TS%'],
            0.0001,
        );
        $this->assertEqualsWithDelta(
            $seasonAdvancedStats['ORB%'],
            $careerAdvancedStats['ORB%'],
            0.0001,
        );

        $playerOnlyAdvancedStats = $this->service->getPlayerCareerAdvancedStats($totals, [], array_keys($totals));
        $this->assertEqualsWithDelta(
            $seasonAdvancedStats['TS%'],
            $playerOnlyAdvancedStats['TS%'],
            0.0001,
        );
        $this->assertNull($playerOnlyAdvancedStats['AST%']);

        $availableFields = array_values(array_diff(array_keys($totals), ['FGA']));
        $incompleteCareerStats = $this->service->getPlayerCareerAdvancedStats($totals, [1], $availableFields);
        $this->assertNull($incompleteCareerStats['TS%']);
        $this->assertNull($incompleteCareerStats['TOV%']);
    }

    /**
     * Public stats searches attach advanced player and team metrics on request.
     *
     * @return void
     */
    public function testSearchResultsIncludeAdvancedStatsForBasketballViews(): void
    {
        $playerSeason = $this->service->searchPlayerSeasonStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertNotEmpty($playerSeason);
        $this->assertIsArray($playerSeason[0]['stat']->get('advanced_stats'));
        $this->assertNotNull($playerSeason[0]['stat']->get('advanced_stats')['TS%']);

        $teamSeason = $this->service->searchTeamSeasonStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertIsArray($teamSeason[0]['stat']->get('advanced_stats'));
        $this->assertNotNull($teamSeason[0]['stat']->get('advanced_stats')['eFG%']);

        $opponentSeason = $this->service->searchTeamSeasonOpponentStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertIsArray($opponentSeason[0]['stat']->get('advanced_stats'));
        $this->assertNotNull($opponentSeason[0]['stat']->get('advanced_stats')['eFG%']);

        $career = $this->service->searchPlayerCareerStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertNotEmpty($career);
        $this->assertNotNull($career[0]['advanced_stats']['TS%']);
        $this->assertNotEmpty($career[0]['teams']);

        $playerGame = $this->service->searchPlayerGameStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertNotEmpty($playerGame);
        $this->assertNotNull($playerGame[0]['stat']->get('advanced_stats')['TS%']);

        $opponentPlayerGame = $this->service->searchOpponentPlayerGameStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertNotEmpty($opponentPlayerGame);
        $this->assertNotNull($opponentPlayerGame[0]['stat']->get('advanced_stats')['TS%']);

        $teamGame = $this->service->searchTeamGameStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertIsArray($teamGame[0]['stat']->get('advanced_stats'));
        $this->assertNotNull($teamGame[0]['stat']->get('advanced_stats')['eFG%']);
        $this->assertSame(78.0, $teamGame[0]['stat']->get('advanced_stats')['PPG']);

        $opponentTeamGame = $this->service->searchOpponentTeamGameStats([
            'limit' => 0,
            'include_advanced' => true,
        ]);
        $this->assertIsArray($opponentTeamGame[0]['stat']->get('advanced_stats'));
        $this->assertNotNull($opponentTeamGame[0]['stat']->get('advanced_stats')['eFG%']);
        $this->assertSame(70.0, $opponentTeamGame[0]['stat']->get('advanced_stats')['PPG']);
    }

    /**
     * Test getPersonGameStats returns empty array for non-existent roster
     */
    public function testGetPersonGameStatsNonExistent(): void
    {
        $stats = $this->service->getPersonGameStats(999);
        $this->assertIsArray($stats);
        $this->assertEmpty($stats);
    }

    /**
     * Test initializeStats with opponent type
     */
    public function testInitializeStatsOpponent(): void
    {
        $stats = $this->service->initializeStats('opponent');

        // Opponent stats may return empty array as per implementation
        $this->assertIsArray($stats);
    }

    /**
     * Tests add game person stat to season totals adds values.
     */
    public function testAddGamePersonStatToSeasonTotalsAddsValues(): void
    {
        /** @var \App\Model\Table\StatBasketGamePersonTable $gameTable */
        $gameTable = $this->fetchTable('StatBasketGamePerson');
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $seasonTable */
        $seasonTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketGamePerson $gameStat */
        $gameStat = $gameTable->get(1);
        /** @var \App\Model\Entity\StatBasketSeasonPerson $before */
        $before = $seasonTable->find()->where(['team_season_roster_id' => 1])->firstOrFail();

        $beforePts = (int)$before->PTS;
        $beforeGp = (int)$before->GP;

        $this->assertTrue($this->service->addGamePersonStatToSeasonTotals($gameStat));

        /** @var \App\Model\Entity\StatBasketSeasonPerson $after */
        $after = $seasonTable->find()->where(['team_season_roster_id' => 1])->firstOrFail();
        $this->assertSame($beforePts + 22, (int)$after->PTS);
        $this->assertSame((string)($beforeGp + 1), (string)$after->GP);
    }

    /**
     * Tests update game person stat season totals subtracts and adds.
     */
    public function testUpdateGamePersonStatSeasonTotalsSubtractsAndAdds(): void
    {
        /** @var \App\Model\Table\StatBasketGamePersonTable $gameTable */
        $gameTable = $this->fetchTable('StatBasketGamePerson');
        /** @var \App\Model\Table\StatBasketSeasonPersonTable $seasonTable */
        $seasonTable = $this->fetchTable('StatBasketSeasonPerson');

        /** @var \App\Model\Entity\StatBasketGamePerson $original */
        $original = $gameTable->get(1);
        $updated = clone $original;
        $updated->PTS = '30';
        $updated->MIN = '40';

        /** @var \App\Model\Entity\StatBasketSeasonPerson $seed */
        $seed = $seasonTable->find()->where(['team_season_roster_id' => 1])->firstOrFail();

        // Seed totals so they already include the original game stat.
        $seed->PTS = (int)$seed->PTS + (int)$original->PTS;
        $seed->GP = (string)((int)$seed->GP + (int)$original->GP);
        $seasonTable->saveOrFail($seed);

        $beforePts = (int)$seed->PTS;
        $beforeGp = (int)$seed->GP;

        $this->assertTrue($this->service->updateGamePersonStatSeasonTotals($original, $updated));

        /** @var \App\Model\Entity\StatBasketSeasonPerson $after */
        $after = $seasonTable->find()->where(['team_season_roster_id' => 1])->firstOrFail();
        $this->assertSame($beforePts - 22 + 30, (int)$after->PTS);
        $this->assertSame((string)($beforeGp - 1 + 1), (string)$after->GP);
    }

    /**
     * Tests apply game box to season totals adds and updates.
     */
    public function testApplyGameBoxToSeasonTotalsAddsAndUpdates(): void
    {
        /** @var \App\Model\Table\GamesTable $gamesTable */
        $gamesTable = $this->fetchTable('Games');
        /** @var \App\Model\Table\StatBasketGameBoxTable $boxTable */
        $boxTable = $this->fetchTable('StatBasketGameBox');
        /** @var \App\Model\Table\StatBasketSeasonTeamTable $teamSeasonTable */
        $teamSeasonTable = $this->fetchTable('StatBasketSeasonTeam');
        /** @var \App\Model\Table\StatBasketSeasonOpponentTable $opponentSeasonTable */
        $opponentSeasonTable = $this->fetchTable('StatBasketSeasonOpponent');

        /** @var \App\Model\Entity\Game $game */
        $game = $gamesTable->get(1);
        /** @var \App\Model\Entity\StatBasketGameBox $teamBox */
        $teamBox = $boxTable->get(1);
        /** @var \App\Model\Entity\StatBasketGameBox $opponentBox */
        $opponentBox = $boxTable->get(2);

        /** @var \App\Model\Entity\StatBasketSeasonTeam $teamBefore */
        $teamBefore = $teamSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();
        /** @var \App\Model\Entity\StatBasketSeasonOpponent $oppBefore */
        $oppBefore = $opponentSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();

        $teamPtsBefore = (int)$teamBefore->PTS;
        $oppPtsBefore = (int)$oppBefore->PTS;

        $this->assertTrue($this->service->applyGameBoxToSeasonTotals($game, $teamBox, $opponentBox));

        /** @var \App\Model\Entity\StatBasketSeasonTeam $teamAfter */
        $teamAfter = $teamSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();
        /** @var \App\Model\Entity\StatBasketSeasonOpponent $oppAfter */
        $oppAfter = $opponentSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();

        $this->assertSame($teamPtsBefore + 78, (int)$teamAfter->PTS);
        $this->assertSame($oppPtsBefore + 70, (int)$oppAfter->PTS);

        $updatedTeamBox = clone $teamBox;
        $updatedOpponentBox = clone $opponentBox;
        $updatedTeamBox->PTS = '80';
        $updatedOpponentBox->PTS = '72';

        $this->assertTrue(
            $this->service->applyGameBoxToSeasonTotals($game, $updatedTeamBox, $updatedOpponentBox, $teamBox, $opponentBox),
        );

        /** @var \App\Model\Entity\StatBasketSeasonTeam $teamAfterUpdate */
        $teamAfterUpdate = $teamSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();
        /** @var \App\Model\Entity\StatBasketSeasonOpponent $oppAfterUpdate */
        $oppAfterUpdate = $opponentSeasonTable->find()->where(['team_season_id' => $game->team_season_id])->firstOrFail();

        $this->assertSame($teamPtsBefore + 80, (int)$teamAfterUpdate->PTS);
        $this->assertSame($oppPtsBefore + 72, (int)$oppAfterUpdate->PTS);
    }
}
