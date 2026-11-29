<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballStatsService;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;

class BaseballSoftballStatsServiceTest extends TestCase
{
    protected array $fixtures = [
        'app.Games',
        'app.TeamSeasons',
        'app.Teams',
        'app.Seasons',
        'app.Sports',
        'app.Opponents',
        'app.StatBaseballGameTeam',
        'app.StatBaseballGameOpponent',
        'app.StatBaseballSeasonTeam',
        'app.StatBaseballSeasonOpponent',
    ];

    private BaseballSoftballStatsService $service;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new BaseballSoftballStatsService();
    }

    /**
     * Non-baseball contexts and missing records are not handled by this service.
     *
     * @return void
     */
    public function testUnsupportedSportAndMissingRecordsReturnNull(): void
    {
        $this->assertNull($this->service->getGameStats(1));
        $this->assertNull($this->service->getSeasonStats(1));
        $this->assertNull($this->service->getGameStats(999));
        $this->assertNull($this->service->getSeasonStats(999));
    }

    /**
     * Softball rates use seven regulation innings and hide absent columns.
     *
     * @return void
     */
    public function testSoftballRatesUseSevenInningsAndSeasonColumnsHideMissingFields(): void
    {
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 4);
        $team->set('sport_key', 'softball');
        $teamsTable->saveOrFail($team);

        $gameTeamTable = TableRegistry::getTableLocator()->get('StatBaseballGameTeam');
        $gameTeamStats = $gameTeamTable->newEmptyEntity();
        $gameTeamStats->set([
            'game_id' => 1,
            'season_totals_applied' => false,
            'GP' => 1,
            'AB' => 10,
            'R' => 3,
            'H' => 4,
            'B2' => 1,
            'B3' => 0,
            'HR' => 0,
            'BB' => 2,
            'HBP' => 0,
            'SF' => 0,
            'PO' => 4,
            'A' => 3,
            'E' => 1,
            'SB' => 1,
            'CS' => 0,
            'IP_OUTS' => 7,
            'ER' => 1,
            'P_H' => 4,
            'P_AB' => 10,
        ]);
        $gameTeamTable->saveOrFail($gameTeamStats);
        $gameOpponentTable = TableRegistry::getTableLocator()->get('StatBaseballGameOpponent');
        $gameOpponentStats = $gameOpponentTable->newEmptyEntity();
        $gameOpponentStats->set([
            'game_id' => 1,
            'season_totals_applied' => false,
            'GP' => 1,
            'R' => 2,
        ]);
        $gameOpponentTable->saveOrFail($gameOpponentStats);
        $seasonTeamTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam');
        $seasonTeamTable->saveOrFail($seasonTeamTable->newEntity([
            'team_season_id' => 1,
            'GP' => 10,
            'AB' => 100,
            'H' => 30,
            'B2' => 5,
            'B3' => 1,
            'HR' => 2,
            'IP_OUTS' => 210,
            'ER' => 10,
        ]));
        $seasonOpponentTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonOpponent');
        $seasonOpponentTable->saveOrFail($seasonOpponentTable->newEntity([
            'team_season_id' => 1,
            'GP' => 10,
            'AB' => 100,
        ]));

        $gameStats = $this->service->getGameStats(1);
        $this->assertNotNull($gameStats);
        $this->assertSame('2.1', $gameStats['teamStats']->get('IP'));
        $this->assertSame('3.00', $gameStats['teamStats']->get('ERA'));
        $this->assertSame('0.400', $gameStats['teamStats']->get('AVG'));
        $this->assertSame(8.0, $gameStats['teamStats']->get('C'));

        $seasonStats = $this->service->getSeasonStats(1);
        $this->assertNotNull($seasonStats);
        $this->assertSame('70.0', $seasonStats['teamStats']->get('IP'));
        $columns = $this->service->getSeasonStatColumns(
            [],
            $seasonStats['teamStats'],
            $seasonStats['opponentStats'],
        );
        $this->assertArrayHasKey('AVG', $columns);
        $this->assertArrayHasKey('ERA', $columns);
        $this->assertArrayNotHasKey('SBA_PCT', $columns);
    }
}
