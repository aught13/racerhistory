<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BaseballSoftballStatsAdminService;
use App\Service\BaseballSoftballStatsService;
use ArrayObject;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\TestCase;

class BaseballSoftballStatsAdminServiceTest extends TestCase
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

    private BaseballSoftballStatsAdminService $service;

    private ArrayObject $identity;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $teamsTable = TableRegistry::getTableLocator()->get('Teams');
        $team = $teamsTable->get(1);
        $team->set('sport_id', 3);
        $team->set('sport_key', 'baseball');
        $teamsTable->saveOrFail($team);

        $this->identity = new ArrayObject(['is_superuser' => true]);
        $this->service = new BaseballSoftballStatsAdminService();
    }

    /**
     * Editing an applied game updates cumulative totals idempotently.
     *
     * @return void
     */
    public function testGameTotalsUpdateSeasonRollupWithoutDoubleCounting(): void
    {
        $firstSave = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '30', 'R' => '5', 'H' => '9', 'IP' => '7.0', 'ER' => '1'],
            'opponent' => ['AB' => '23', 'R' => '2', 'H' => '2', 'IP' => '7.0', 'ER' => '2'],
            'apply_to_season_totals' => '1',
        ], $this->identity);

        $this->assertTrue($firstSave['success'], implode(' ', $firstSave['errors']));
        $this->assertTrue($firstSave['teamStats']->get('season_totals_applied'));
        $seasonTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam');
        $season = $seasonTable->find()->where(['team_season_id' => 1])->first();
        $this->assertSame(1, (int)$season->get('GP'));
        $this->assertSame(30, (int)$season->get('AB'));
        $this->assertSame(21, (int)$season->get('IP_OUTS'));

        $publicStats = (new BaseballSoftballStatsService())->getGameStats(1);
        $this->assertSame('7.0', $publicStats['teamStats']->get('IP'));
        $this->assertSame('1.29', $publicStats['teamStats']->get('ERA'));

        $updated = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '31', 'R' => '6', 'H' => '10', 'IP' => '7.1', 'ER' => '1'],
            'opponent' => ['AB' => '24', 'R' => '3', 'H' => '3', 'IP' => '7.1', 'ER' => '2'],
            'apply_to_season_totals' => '1',
        ], $this->identity);
        $this->assertTrue($updated['success'], implode(' ', $updated['errors']));

        $season = $seasonTable->find()->where(['team_season_id' => 1])->first();
        $this->assertSame(1, (int)$season->get('GP'));
        $this->assertSame(31, (int)$season->get('AB'));
        $this->assertSame(22, (int)$season->get('IP_OUTS'));

        $reapplied = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '31', 'R' => '6', 'H' => '10', 'IP' => '7.1', 'ER' => '1'],
            'opponent' => ['AB' => '24', 'R' => '3', 'H' => '3', 'IP' => '7.1', 'ER' => '2'],
            'apply_to_season_totals' => '1',
        ], $this->identity);
        $this->assertTrue($reapplied['success'], implode(' ', $reapplied['errors']));
        $this->assertSame(31, (int)$seasonTable->find()->where(['team_season_id' => 1])->first()->get('AB'));

        $removed = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '31', 'R' => '6', 'H' => '10', 'IP' => '7.1', 'ER' => '1'],
            'opponent' => ['AB' => '24', 'R' => '3', 'H' => '3', 'IP' => '7.1', 'ER' => '2'],
            'apply_to_season_totals' => '0',
        ], $this->identity);
        $this->assertTrue($removed['success'], implode(' ', $removed['errors']));
        $season = $seasonTable->find()->where(['team_season_id' => 1])->first();
        $this->assertSame(0, (int)$season->get('GP'));
        $this->assertSame(0, (int)$season->get('AB'));
        $this->assertFalse($removed['teamStats']->get('season_totals_applied'));
    }

    /**
     * Manual season totals accept games-played and innings fields.
     *
     * @return void
     */
    public function testSeasonTotalsCanBeEnteredManuallyWithInningsNotation(): void
    {
        $result = $this->service->saveAdminSeasonTotals(1, [
            'team' => ['GP' => '60', 'GS' => '60', 'AB' => '1973', 'IP' => '504.1'],
            'opponent' => ['GP' => '60', 'GS' => '60', 'AB' => '1946', 'IP' => '502.1'],
        ], $this->identity);

        $this->assertTrue($result['success'], implode(' ', $result['errors']));
        $season = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam')
            ->find()->where(['team_season_id' => 1])->first();
        $this->assertSame(60, (int)$season->get('GP'));
        $this->assertNull($season->get('PO'));
        $this->assertSame(1513, (int)$season->get('IP_OUTS'));
    }

    /**
     * Removing a contribution is blocked when the aggregate is too small.
     *
     * @return void
     */
    public function testAppliedTotalsCannotBeRemovedWhenAggregateIsTooSmall(): void
    {
        $saved = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '10'],
            'opponent' => ['AB' => '8'],
            'apply_to_season_totals' => '1',
        ], $this->identity);
        $this->assertTrue($saved['success']);

        $seasonTable = TableRegistry::getTableLocator()->get('StatBaseballSeasonTeam');
        $seasonTable->updateAll(['AB' => 3], ['team_season_id' => 1]);
        $result = $this->service->saveAdminGameTotals(1, [
            'team' => ['AB' => '10'],
            'opponent' => ['AB' => '8'],
            'apply_to_season_totals' => '0',
        ], $this->identity);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('do not contain this game contribution', implode(' ', $result['errors']));
        $this->assertSame(3, (int)$seasonTable->find()->where(['team_season_id' => 1])->first()->get('AB'));
        $gameTable = TableRegistry::getTableLocator()->get('StatBaseballGameTeam');
        $gameStats = $gameTable->find()->where(['game_id' => 1])->first();
        $this->assertTrue((bool)$gameStats->get('season_totals_applied'));
    }

    /**
     * Invalid counts and innings values are rejected before persistence.
     *
     * @return void
     */
    public function testInvalidTotalsAreRejectedBeforeSaving(): void
    {
        $result = $this->service->saveAdminGameTotals(1, [
            'team' => ['IP' => '3.3'],
            'opponent' => ['AB' => '-1'],
        ], $this->identity);

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('innings pitched', strtolower(implode(' ', $result['errors'])));
        $gameTable = TableRegistry::getTableLocator()->get('StatBaseballGameTeam');
        $this->assertNull($gameTable->find()->where(['game_id' => 1])->first());
    }
}
