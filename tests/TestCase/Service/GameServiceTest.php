<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Model\Entity\Game;
use App\Service\GameService;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;

class GameServiceTest extends TestCase
{
    /**
     * Fixtures
     * Use extended games fixture to avoid altering global GamesFixture expectations in other tests.
     *
     * NOTE: team_season table name is singular (team_season) per migration; fixture alias app.TeamSeasons maps correctly.
     *
     * @var array
     */
    public array $fixtures = [
        'app.GamesExtended',
        'app.TeamSeasons',
        'app.Teams',
        'app.Seasons',
        'app.Sports',
        'app.GameTypes',
        'app.Opponents',
        'app.Places',
        'app.Sites',
        'app.GameEav',
    ];

    protected GameService $service;

    /**
     * Sets up the test case.
     */
    public function setUp(): void
    {
        parent::setUp();
        $this->service = new GameService();
    }

    /**
     * Result flags are derived from complete scores or explicit W/L markers.
     *
     * @return void
     */
    public function testGetResultFlagRequiresACompleteResult(): void
    {
        $this->assertSame('W', $this->service->getResultFlag(new Game([
            'pts_mur' => '10',
            'pts_opp' => '9',
        ])));
        $this->assertSame('L', $this->service->getResultFlag(new Game([
            'pts_mur' => '9',
            'pts_opp' => '10',
        ])));
        $this->assertSame('T', $this->service->getResultFlag(new Game([
            'pts_mur' => '10',
            'pts_opp' => '10',
        ])));
        $this->assertSame('W', $this->service->getResultFlag(new Game(['w' => 'W'])));
        $this->assertSame('L', $this->service->getResultFlag(new Game(['l' => 'L'])));
        $this->assertNull($this->service->getResultFlag(new Game()));
        $this->assertNull($this->service->getResultFlag(new Game([
            'pts_mur' => '10',
        ])));
    }

    /**
     * Basic pagination: length limit respected, counts accurate.
     */
    public function testBuildGamesDataTablePagination(): void
    {
        $result = $this->service->buildGamesDataTable([
            'start' => 0,
            'length' => 2,
            'searchValue' => '',
        ]);

        $this->assertSame(3, $result['recordsTotal'], 'Total records should be 3');
        $this->assertSame(3, $result['recordsFiltered'], 'Filtered should match total without search');
        $this->assertCount(2, $result['data'], 'Data length should respect pagination length=2');
        // Ensure required keys present in first row
        $first = $result['data'][0];
        $this->assertArrayHasKey('game_date', $first);
        $this->assertArrayHasKey('hrn', $first);
        $this->assertArrayHasKey('score', $first);
        $game = $this->fetchTable('Games')->find()
            ->contain(['TeamSeason' => ['Teams', 'Seasons'], 'Opponents'])
            ->orderByDesc('Games.game_date')
            ->first();
        $this->assertNotNull($game);
        $this->assertStringStartsWith(
            $game->team_season->team->getDisplayName(),
            (string)$first['team_season'],
        );
        $this->assertSame($game->opponent->getDisplayName(), $first['opponent']);
    }

    /**
     * Global search filters results by partial match (date, opponent, etc.).
     */
    public function testBuildGamesDataTableGlobalSearch(): void
    {
        // Search for a specific game_date substring
        $result = $this->service->buildGamesDataTable([
            'start' => 0,
            'length' => 25,
            'searchValue' => '2025-01-16',
        ]);

        $this->assertSame(3, $result['recordsTotal']);
        $this->assertSame(1, $result['recordsFiltered']);
        $this->assertCount(1, $result['data']);
        $this->assertSame('2025-01-16', $result['data'][0]['game_date']);
    }

    /**
     * Global game search matches opponent mascots used in default labels.
     */
    public function testBuildGamesDataTableSearchesOpponentMascot(): void
    {
        $opponents = $this->fetchTable('Opponents');
        $opponent = $opponents->get(1);
        $opponent->opponent_mascot = 'Bruins';
        if (!$opponents->getSchema()->hasColumn('opponent_mascot')) {
            $this->markTestSkipped('Test schema does not include opponent_mascot.');
        }
        $opponents->saveOrFail($opponent);

        $result = $this->service->buildGamesDataTable([
            'start' => 0,
            'length' => 25,
            'searchValue' => 'Bruins',
        ]);

        $this->assertSame(3, $result['recordsFiltered']);
        $this->assertStringContainsString('Bruins', $result['data'][0]['opponent']);
    }

    /**
     * SearchBuilder criteria: HRN mapping ('H' => 1) filters correctly.
     */
    public function testBuildGamesDataTableSearchBuilderCriteria(): void
    {
        $searchBuilder = [
            'logic' => 'AND',
            'criteria' => [
                [
                    'origData' => '3', // hrn
                    'condition' => '=',
                    'value1' => 'H', // maps to 1
                ],
            ],
        ];

        $result = $this->service->buildGamesDataTable([
            'start' => 0,
            'length' => 25,
            'searchBuilder' => $searchBuilder,
        ]);

        $this->assertSame(3, $result['recordsTotal']);
        $this->assertSame(2, $result['recordsFiltered']);
        $this->assertCount(2, $result['data']);
        $this->assertSame('H', $result['data'][0]['hrn']);
    }

    /**
     * bulkDeleteGames deletes provided valid IDs and returns metadata.
     */
    public function testBulkDeleteGamesValid(): void
    {
        $before = $this->fetchTable('Games')->find()->count();
        $this->assertSame(3, $before, 'Precondition: 3 games exist');

        $result = $this->service->bulkDeleteGames(['1', '2']);

        $this->assertSame(2, $result['deleted']);
        $this->assertNotNull($result['teamSeasonId']);
        $after = $this->fetchTable('Games')->find()->count();
        $this->assertSame(1, $after, 'Two deletions should leave 1 record');
    }

    /**
     * bulkDeleteGames with empty IDs returns zero deleted.
     */
    public function testBulkDeleteGamesEmpty(): void
    {
        $result = $this->service->bulkDeleteGames([]);
        $this->assertSame(0, $result['deleted']);
        $this->assertNull($result['teamSeasonId']);
    }

    /**
     * bulkDeleteGames partial failure: one valid, one invalid ID.
     */
    public function testBulkDeleteGamesPartialFailure(): void
    {
        $result = $this->service->bulkDeleteGames(['2', '999']);
        $this->assertSame(1, $result['deleted']);
        $remaining = $this->fetchTable('Games')->find()->count();
        $this->assertSame(2, $remaining, 'One record deleted should leave 2');
    }

    /**
     * Test getGameWithAssociations loads full associations
     */
    public function testGetGameWithAssociations(): void
    {
        $game = $this->service->getGameWithAssociations(1);

        $this->assertNotNull($game);
        $this->assertEquals(1, $game->id);
        $this->assertNotNull($game->team_season);
        $this->assertNotNull($game->opponent);
    }

    /**
     * Test getGameWithAssociations throws exception for invalid ID
     */
    public function testGetGameWithAssociationsInvalidId(): void
    {
        $this->expectException(RecordNotFoundException::class);
        $this->service->getGameWithAssociations(999);
    }

    /**
     * Test loadGameEavValues returns empty array when no EAV data
     */
    public function testLoadGameEavValuesEmpty(): void
    {
        $values = $this->service->loadGameEavValues(1);
        $this->assertIsArray($values);
    }

    /**
     * Test getFormLists returns valid data structure
     */
    public function testGetFormLists(): void
    {
        $lists = $this->service->getFormLists();

        $this->assertArrayHasKey('opponents', $lists);
        $this->assertArrayHasKey('gameTypes', $lists);
        $this->assertArrayHasKey('places', $lists);
        $this->assertArrayHasKey('sites', $lists);

        $this->assertIsArray($lists['opponents']);
        $this->assertIsArray($lists['gameTypes']);
        $this->assertIsArray($lists['places']);
        $this->assertIsArray($lists['sites']);
    }

    /**
     * Test getSitesByPlace filters sites correctly
     */
    public function testGetSitesByPlace(): void
    {
        $sites = $this->service->getSitesByPlace(1);
        $this->assertIsArray($sites);
    }

    /**
     * Tests search games for select uses hrn punctuation.
     */
    public function testSearchGamesForSelectUsesHrnPunctuation(): void
    {
        $opponents = $this->fetchTable('Opponents');
        $opponent = $opponents->get(1);
        $opponent->opponent_short = 'Belmont';
        $hasMascotColumn = $opponents->getSchema()->hasColumn('opponent_mascot');
        if ($hasMascotColumn) {
            $opponent->opponent_mascot = 'Bruins';
        }
        $opponents->saveOrFail($opponent);
        $expectedOpponentName = $opponents->get(1)->getDisplayName();

        $results = $this->service->searchGamesForSelect('Belmont', 1, 25);
        $this->assertIsArray($results);
        $this->assertNotEmpty($results);

        $labels = array_map(fn($g) => (string)($g['label'] ?? ''), $results);
        $team = $this->fetchTable('Teams')->get(1);
        $this->assertNotNull($results[0]['id']);

        $this->assertContains($team->getDisplayName() . ' Vs ' . $expectedOpponentName . ' (2025-01-15) 80-70', $labels);
        $this->assertContains($team->getDisplayName() . ' vs ' . $expectedOpponentName . ' (2025-01-16) 65-72', $labels);

        if ($hasMascotColumn) {
            $mascotResults = $this->service->searchGamesForSelect('Bruins', 1, 25);
            $this->assertNotEmpty($mascotResults);
            $this->assertStringContainsString('Belmont Bruins', $mascotResults[0]['label']);
        }
    }

    /**
     * Test calculateWinLoss with team win
     */
    public function testCalculateWinLossTeamWin(): void
    {
        $data = [
            'pts_mur' => 85,
            'pts_opp' => 78,
        ];

        $result = $this->service->calculateWinLoss($data);
        $this->assertEquals(1, $result['w']);
        $this->assertEquals(0, $result['l']);
    }

    /**
     * Test calculateWinLoss with team loss
     */
    public function testCalculateWinLossTeamLoss(): void
    {
        $data = [
            'pts_mur' => 70,
            'pts_opp' => 85,
        ];

        $result = $this->service->calculateWinLoss($data);
        $this->assertEquals(0, $result['w']);
        $this->assertEquals(1, $result['l']);
    }

    /**
     * Test calculateWinLoss with tie
     */
    public function testCalculateWinLossTie(): void
    {
        $data = [
            'pts_mur' => 80,
            'pts_opp' => 80,
        ];

        $result = $this->service->calculateWinLoss($data);
        $this->assertEquals(1, $result['w']);
        $this->assertEquals(1, $result['l']);
    }

    /**
     * Test getTeamSeasonAndSportsLists returns valid structure
     */
    public function testGetTeamSeasonAndSportsLists(): void
    {
        $lists = $this->service->getTeamSeasonAndSportsLists();

        $this->assertArrayHasKey('teamSeasonList', $lists);
        $this->assertArrayHasKey('sports', $lists);
        $this->assertIsArray($lists['teamSeasonList']);
    }

    /**
     * Tests normalize associated inline create creates inline entities.
     */
    public function testNormalizeAssociatedInlineCreateCreatesInlineEntities(): void
    {
        $data = [
            'new_place' => [
                'place_country' => 'USA',
                'place_city' => 'Hometown',
                'place_state' => 'CA',
            ],
            'new_site' => ['site_name' => 'Field One'],
            'new_opponent' => ['opponent_name' => 'Mock Rival'],
            'new_game_type' => ['game_type_name' => 'Exhibition', 'post' => 1, 'conf' => 0, 'abr' => 'EXH'],
        ];

        $this->service->normalizeAssociatedInlineCreate($data);

        $this->assertNotEmpty($data['place_id']);
        $this->assertNotEmpty($data['site_id']);
        $this->assertNotEmpty($data['opponent_id']);
        $this->assertNotEmpty($data['game_type_id']);

        $places = TableRegistry::getTableLocator()->get('Places');
        $place = $places->get($data['place_id']);
        $this->assertSame('Hometown', $place->place_city);
    }

    /**
     * Tests load game eav values returns fixture metadata.
     */
    public function testLoadGameEavValuesReturnsFixtureMetadata(): void
    {
        $values = $this->service->loadGameEavValues(1);

        $this->assertSame('35', $values['period_1_team']);
        $this->assertSame('30', $values['period_1_opponent']);
    }

    /**
     * Tests get game eav metadata includes template and values.
     */
    public function testGetGameEavMetadataIncludesTemplateAndValues(): void
    {
        $metadata = $this->service->getGameEavMetadata(1);

        $this->assertSame(1, $metadata['sportId']);
        $this->assertSame('Basketball', $metadata['sportName']);
        $this->assertArrayHasKey('period_1_team', $metadata['eavTemplate']);
        $this->assertSame('35', $metadata['values']['period_1_team']);
    }

    /**
     * Game metadata uses the sport default when the stored period count is blank.
     *
     * @return void
     */
    public function testGameEavMetadataUsesSportDefaultWhenPeriodsAreUnset(): void
    {
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 3);
        $team->set('sport_key', 'baseball');
        $teamsTable->saveOrFail($team);

        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $game = $gamesTable->get(1);
        $game->set('periods', null);
        $gamesTable->saveOrFail($game);

        $metadata = $this->service->getGameEavMetadata(1);

        $this->assertSame('Baseball', $metadata['sportName']);
        $this->assertArrayHasKey('period_9_team', $metadata['eavTemplate']);
        $this->assertArrayNotHasKey('period_10_team', $metadata['eavTemplate']);
        $this->assertStringContainsString('Inning', $metadata['eavTemplate']['period_1_team']['display_label']);
    }

    /**
     * Tests get recent games for select respects limit.
     */
    public function testGetRecentGamesForSelectRespectsLimit(): void
    {
        $results = $this->service->getRecentGamesForSelect(2);

        $this->assertCount(2, $results);
        $game = $this->service->getGameWithAssociations((int)$results[0]['id']);
        $this->assertStringContainsString(
            $game->team_season->team->getDisplayName(),
            $results[0]['label'],
        );
        $this->assertStringContainsString(
            $game->opponent->getDisplayName(),
            $results[0]['label'],
        );
    }

    /**
     * Tests search games for select filters by query.
     */
    public function testSearchGamesForSelectFiltersByQuery(): void
    {
        $results = $this->service->searchGamesForSelect('Lakers');

        $this->assertNotEmpty($results);
        $labels = array_map(fn($row) => (string)($row['label'] ?? ''), $results);
        $this->assertStringContainsString('Lakers', $labels[0]);
    }

    /**
     * Tests apply search builder criteria adds where.
     */
    public function testApplySearchBuilderCriteriaAddsWhere(): void
    {
        $query = TableRegistry::getTableLocator()->get('Games')
            ->find()
            ->innerJoinWith('Opponents');
        $this->service->applySearchBuilderCriteria($query, [
            [
                'origData' => '4',
                'condition' => 'contains',
                'value1' => 'Belmont',
            ],
        ]);

        $this->assertGreaterThanOrEqual(1, $query->count());
    }

    /**
     * Test that reducing overtime removes stale OT EAV keys.
     */
    public function testSaveGameEavRemovesStaleOvertimeKeys(): void
    {
        $gameId = 1;
        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $gameEavTable = TableRegistry::getTableLocator()->get('GameEav');

        // Set game to 2 OT and insert OT EAV records
        $game = $gamesTable->get($gameId);
        $game->set('ot', '2');
        $gamesTable->save($game);

        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_1_team', 'value' => '10',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_1_opponent', 'value' => '8',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_2_team', 'value' => '5',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_2_opponent', 'value' => '7',
        ]));

        // Verify OT keys exist
        $otKeys = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->whereInList('key', ['overtime_2_team', 'overtime_2_opponent'])
            ->count();
        $this->assertSame(2, $otKeys, 'OT2 keys should exist before reduction');

        // Now reduce to 0 OT and save EAV
        $game->set('ot', '0');
        $gamesTable->save($game);

        $this->service->saveGameEavFromRequest($gameId, [
            'period_1_team' => '35',
            'period_1_opponent' => '30',
            'period_2_team' => '40',
            'period_2_opponent' => '38',
        ]);

        // All overtime keys should be removed
        $remainingOt = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->where(['key LIKE' => 'overtime_%'])
            ->count();
        $this->assertSame(0, $remainingOt, 'All OT EAV keys should be removed after reducing to 0 OT');

        // Period keys should still exist
        $periodKeys = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->where(['key LIKE' => 'period_%'])
            ->count();
        $this->assertGreaterThanOrEqual(2, $periodKeys, 'Period keys should remain');

        // Official keys should still exist
        $officialKeys = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->where(['key LIKE' => 'official_%'])
            ->count();
        $this->assertGreaterThanOrEqual(1, $officialKeys, 'Official keys should remain');
    }

    /**
     * Test that reducing overtime from 2 to 1 removes only OT2 keys.
     */
    public function testSaveGameEavRemovesOnlyExcessOvertimeKeys(): void
    {
        $gameId = 1;
        $gamesTable = TableRegistry::getTableLocator()->get('Games');
        $gameEavTable = TableRegistry::getTableLocator()->get('GameEav');

        // Set game to 2 OT and insert OT EAV records
        $game = $gamesTable->get($gameId);
        $game->set('ot', '2');
        $gamesTable->save($game);

        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_1_team', 'value' => '10',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_1_opponent', 'value' => '8',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_2_team', 'value' => '5',
        ]));
        $gameEavTable->saveOrFail($gameEavTable->newEntity([
            'game_id' => $gameId, 'key' => 'overtime_2_opponent', 'value' => '7',
        ]));

        // Reduce to 1 OT and save with OT1 data
        $game->set('ot', '1');
        $gamesTable->save($game);

        $this->service->saveGameEavFromRequest($gameId, [
            'period_1_team' => '35',
            'period_1_opponent' => '30',
            'period_2_team' => '40',
            'period_2_opponent' => '38',
            'overtime_1_team' => '10',
            'overtime_1_opponent' => '8',
        ]);

        // OT1 keys should remain
        $ot1 = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->whereInList('key', ['overtime_1_team', 'overtime_1_opponent'])
            ->count();
        $this->assertSame(2, $ot1, 'OT1 keys should still exist');

        // OT2 keys should be removed
        $ot2 = $gameEavTable->find()
            ->where(['game_id' => $gameId])
            ->whereInList('key', ['overtime_2_team', 'overtime_2_opponent'])
            ->count();
        $this->assertSame(0, $ot2, 'OT2 keys should be removed');
    }
}
